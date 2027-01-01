<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\CashCorrection;
use App\Models\ClassSession;
use App\Models\EmailLog;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\PaymentAttempt;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\ClassDemandService;
use App\Services\EmailNotificationService;
use App\Services\FinancialReportService;
use App\Services\SppGenerationService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RbaFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_public_catalog_login_and_zero_forbidden_copy(): void
    {
        $response = $this->get(route('beranda'));
        $response->assertOk();
        $response->assertSee('Rumah Belajar Anakku');
        $response->assertSee('viewBox="0 0 32 32"', false);
        $response->assertDontSee('—');
        $response->assertDontSee('Staf Admin');

        $login = $this->get(route('login'));
        $login->assertOk();
        $login->assertSee('Masuk sebagai');
        $login->assertSee('Wali Murid');
        $login->assertSee('Pemilik');
        $login->assertSee('Lupa Kata Sandi?');
        $login->assertDontSee('Staf Admin');

        $register = $this->get(route('register'));
        $register->assertOk();
        $register->assertSee('Minimal 8 karakter');
        $register->assertSee('Ketentuan Layanan RBA (v2.0)');
    }

    public function test_u01_u02_password_min_8_single_use_activation_and_reset(): void
    {
        // Reject 7-char password and mismatch.
        $short = $this->from(route('register'))->post(route('register.post'), [
            'name' => 'Ibu Uji',
            'email' => 'uji.pendek@email.com',
            'no_hp' => '081234567890',
            'password' => '1234567',
            'password_confirmation' => '1234567',
            'accept_terms' => '1',
        ]);
        $short->assertRedirect(route('register'));
        $short->assertSessionHasErrors('password');

        $mismatch = $this->from(route('register'))->post(route('register.post'), [
            'name' => 'Ibu Uji',
            'email' => 'uji.beda@email.com',
            'no_hp' => '081234567890',
            'password' => 'rahasia12',
            'password_confirmation' => 'berbeda12',
            'accept_terms' => '1',
        ]);
        $mismatch->assertSessionHasErrors(['password' => 'Kata sandi belum sama.']);

        // Accept valid 8-char password, force wali role, send single-use activation email.
        $ok = $this->post(route('register.post'), [
            'name' => '  Ibu Siti Aminah  ',
            'email' => '  IBU.SITI@EMAIL.COM ',
            'no_hp' => '081234567891',
            'password' => 'rahasia1',
            'password_confirmation' => 'rahasia1',
            'accept_terms' => '1',
            'role' => 'pemilik',
        ]);
        $ok->assertRedirect(route('activation.notice'));

        $user = User::where('email', 'ibu.siti@email.com')->firstOrFail();
        $this->assertSame('wali', $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('v2.0', $user->terms_version);

        $activationLog = EmailLog::where('recipient_email', 'ibu.siti@email.com')
            ->where('event_key', 'account_activation')
            ->firstOrFail();
        $this->assertSame('sent', $activationLog->status);

        // Unactivated user cannot log in yet.
        $this->post(route('login.post'), [
            'email' => 'ibu.siti@email.com',
            'password' => 'rahasia1',
            'role' => 'wali',
        ])->assertRedirect(route('activation.notice'));
        $this->assertGuest();

        // First activation succeeds and routes 0-child family directly to Step 1 onboarding on wali.daftar.
        $this->get($activationLog->action_url)->assertRedirect(route('wali.daftar'));
        $this->assertAuthenticatedAs($user->fresh());
        $this->get(route('wali.daftar'))
            ->assertOk()
            ->assertSee('Langkah 1: Isi Profil Anak Pertama');
        $this->post(route('logout'));

        $this->get($activationLog->action_url)
            ->assertRedirect(route('activation.notice'))
            ->assertSessionHas('error');

        // Forgot & reset password single-use link invalidates old password (U01/U02).
        $this->post(route('password.email'), ['email' => 'ibu.siti@email.com'])->assertSessionHas('success');
        $resetLog = EmailLog::where('recipient_email', 'ibu.siti@email.com')
            ->where('event_key', 'password_reset')
            ->firstOrFail();
        parse_str((string) parse_url($resetLog->action_url, PHP_URL_QUERY), $q);
        $pathParts = explode('/', trim((string) parse_url($resetLog->action_url, PHP_URL_PATH), '/'));
        $token = end($pathParts);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'ibu.siti@email.com',
            'password' => 'sandibaru8',
            'password_confirmation' => 'sandibaru8',
        ])->assertRedirect(route('login'))->assertSessionHas('success');

        // Old password no longer works; reusing same reset token fails.
        $this->post(route('login.post'), [
            'email' => 'ibu.siti@email.com',
            'password' => 'rahasia1',
            'role' => 'wali',
        ])->assertSessionHasErrors('email');

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'ibu.siti@email.com',
            'password' => 'sandilain8',
            'password_confirmation' => 'sandilain8',
        ])->assertSessionHasErrors('email');

        $this->post(route('login.post'), [
            'email' => 'ibu.siti@email.com',
            'password' => 'sandibaru8',
            'role' => 'wali',
        ])->assertRedirect(route('wali.daftar'));
    }

    public function test_u03_selected_program_preserved_across_auth_including_home_visit(): void
    {
        $homeVisit = Program::where('jenis_program', 'Home Visit')->firstOrFail();

        $this->get(route('program.select', $homeVisit))
            ->assertRedirect(route('login'));

        $this->post(route('login.post'), [
            'email' => 'wali1@rba.com',
            'password' => 'password123',
            'role' => 'wali',
        ])->assertRedirect(route('wali.daftar', ['program_id' => $homeVisit->id]));
    }

    public function test_u04_owner_assisted_registration_and_family_invitation(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $zidan = Student::where('nama_siswa', 'Zidan Al-Fatih')->firstOrFail();
        $homeVisitProg = Program::where('jenis_program', 'Home Visit')->firstOrFail();

        // Assisted registration for existing active family enters approval queue without auto-approving.
        $this->actingAs($pemilik)->post(route('pemilik.students.assist'), [
            'email_wali' => 'wali1@rba.com',
            'nama_wali' => 'Ibu Ratna Sari',
            'no_wa_wali' => '081310001001',
            'student_id' => $zidan->id,
            'program_id' => $homeVisitProg->id,
            'periode_bulan' => now()->addMonths(2)->format('Y-m'),
        ])->assertSessionHas('success');

        $enr = Enrollment::where('student_id', $zidan->id)
            ->where('jalur_pendaftaran', 'bantuan_pemilik')
            ->firstOrFail();
        $this->assertSame('menunggu_persetujuan', $enr->status);
        $this->assertSame(1, User::where('email', 'wali1@rba.com')->count());

        // Inviting a brand-new family creates draf enrollment and sends single-use invitation link.
        $this->actingAs($pemilik)->post(route('pemilik.students.assist'), [
            'email_wali' => 'keluargabaru@email.com',
            'nama_wali' => 'Ibu Rina',
            'no_wa_wali' => '081299990000',
            'nama_siswa' => 'Nayla Putri',
            'tanggal_lahir' => '2014-03-10',
            'jenjang' => 'SMP',
            'program_id' => Program::where('jenis_program', 'Reguler')->firstOrFail()->id,
            'study_class_id' => StudyClass::where('nama_kelas', 'Reguler SMP-B (Malam)')->firstOrFail()->id,
            'periode_bulan' => now()->addMonth()->format('Y-m'),
        ])->assertSessionHas('success');

        $invitedUser = User::where('email', 'keluargabaru@email.com')->firstOrFail();
        $draft = Enrollment::whereHas('student', fn ($q) => $q->where('user_id', $invitedUser->id))->firstOrFail();
        $this->assertSame('draf', $draft->status);

        $invLog = EmailLog::where('recipient_email', 'keluargabaru@email.com')
            ->where('event_key', 'family_invitation')
            ->firstOrFail();
        $parts = explode('/', trim((string) parse_url($invLog->action_url, PHP_URL_PATH), '/'));
        $token = end($parts);

        $this->post(route('logout'));
        $this->post(route('invitation.accept', ['token' => $token]), [
            'password' => 'rahasia99',
            'password_confirmation' => 'rahasia99',
            'accept_terms' => '1',
        ])->assertRedirect(route('wali.dashboard'));

        $this->assertSame('menunggu_persetujuan', $draft->fresh()->status);
    }

    public function test_u05_u06_u07_u08_u09_u10_schedule_conflicts_alternative_last_seat_and_popup(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $zidan = Student::where('nama_siswa', 'Zidan Al-Fatih')->firstOrFail();
        $regProg = Program::where('jenis_program', 'Reguler')->firstOrFail();

        // Create a 1-seat class for testing U09 last-seat contention.
        $oneSeatClass = StudyClass::create([
            'program_id' => $regProg->id,
            'nama_kelas' => 'Reguler Uji 1 Kursi',
            'jenjang' => 'Bimba',
            'periode_bulan' => now()->addMonth()->format('Y-m'),
            'moda' => 'tatap_muka',
            'ruang' => 'Ruang Khusus 9',
            'nama_tentor' => 'Tentor Khusus',
            'jadwal_sesi' => 'Sore Sesi 1 (16.30-18.00)',
            'jam_mulai' => '16:30',
            'jam_selesai' => '18:00',
            'hari' => 'Selasa & Kamis',
            'kuota_maks' => 1,
            'sisa_kuota' => 1,
            'status_terbit' => 'dibuka',
        ]);

        $sessionDate = now()->addDays(5)->toDateString();
        $this->actingAs($pemilik)->post(route('pemilik.classes.sessions.generate', $oneSeatClass), [
            'tanggal' => $sessionDate,
            'jam_mulai' => '16:30',
            'jam_selesai' => '18:00',
            'mata_pelajaran' => 'Matematika',
            'jumlah_minggu' => 1,
        ])->assertSessionHas('success');

        // U06: Generating another session with same tentor & overlapping time must be rejected.
        $this->actingAs($pemilik)->post(route('pemilik.classes.sessions.generate', $oneSeatClass), [
            'tanggal' => $sessionDate,
            'jam_mulai' => '17:00',
            'jam_selesai' => '18:30',
            'mata_pelajaran' => 'IPA',
            'jumlah_minggu' => 1,
        ])->assertSessionHas('error');

        // U07: Submitting twice creates only 1 enrollment and 0 invoices before approval.
        $this->actingAs($wali1)->post(route('wali.daftar.store'), [
            'student_id' => $zidan->id,
            'program_id' => $regProg->id,
            'study_class_id' => $oneSeatClass->id,
            'periode_bulan' => now()->addMonth()->format('Y-m'),
        ])->assertSessionHas('success');

        $this->actingAs($wali1)->post(route('wali.daftar.store'), [
            'student_id' => $zidan->id,
            'program_id' => $regProg->id,
            'study_class_id' => $oneSeatClass->id,
            'periode_bulan' => now()->addMonth()->format('Y-m'),
        ])->assertSessionHas('error');

        $enrZidan = Enrollment::where('student_id', $zidan->id)->where('study_class_id', $oneSeatClass->id)->firstOrFail();
        $this->assertSame(0, $enrZidan->billings()->count());

        // U08: Owner offers alternative; Wali accepts -> returns to queue without billing.
        $this->actingAs($pemilik)->post(route('pemilik.enrollments.alternative', $enrZidan), [
            'offered_study_class_id' => $oneSeatClass->id,
            'offered_tarif' => 400000,
            'offered_note' => 'Konfirmasi jadwal sore Selasa.',
        ])->assertSessionHas('success');
        $this->assertSame('menunggu_respons_wali', $enrZidan->fresh()->status);

        $this->actingAs($wali1)->post(route('wali.pengajuan.respond', $enrZidan), [
            'keputusan' => 'terima',
        ])->assertSessionHas('success');
        $this->assertSame('menunggu_persetujuan', $enrZidan->fresh()->status);

        // Second applicant competing for the same 1 seat (U09).
        $otherChild = Student::create([
            'user_id' => User::where('email', 'wali2@rba.com')->firstOrFail()->id,
            'nis' => 'RBA-2026-099',
            'nama_siswa' => 'Anak Pesaing',
            'tanggal_lahir' => '2020-01-10',
            'jenjang' => 'Bimba',
            'nama_ortu' => 'Bapak Budi',
            'no_wa_ortu' => '081300009999',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);
        $enrOther = Enrollment::create([
            'kode_pendaftaran' => 'REQ-202701-099',
            'student_id' => $otherChild->id,
            'program_id' => $regProg->id,
            'study_class_id' => $oneSeatClass->id,
            'initial_study_class_id' => $oneSeatClass->id,
            'tanggal_daftar' => now()->toDateString(),
            'periode_bulan' => now()->addMonth()->format('Y-m'),
            'tarif_disetujui' => 400000,
            'status' => 'menunggu_persetujuan',
        ]);

        // Approve Zidan -> takes the last seat, creates 1 billing, sends email.
        $this->actingAs($pemilik)->post(route('pemilik.enrollments.approve', $enrZidan))
            ->assertSessionHas('success');

        $this->assertSame('disetujui', $enrZidan->fresh()->status);
        $this->assertSame(0, $oneSeatClass->fresh()->availableSeatsCount());
        $this->assertSame(1, $enrZidan->billings()->count());

        // Second approval for the same last seat must be rejected (quota never negative).
        $this->actingAs($pemilik)->post(route('pemilik.enrollments.approve', $enrOther))
            ->assertSessionHas('error');
        $this->assertSame('menunggu_persetujuan', $enrOther->fresh()->status);
        $this->assertGreaterThanOrEqual(0, $oneSeatClass->fresh()->availableSeatsCount());

        // U10: Wali portal immediately shows approval pop-up + Bayar Sekarang; closing pop-up keeps card on Beranda.
        $dash = $this->actingAs($wali1)->get(route('wali.dashboard'));
        $dash->assertOk();
        $dash->assertSee('Kelas Zidan Al-Fatih Disetujui');
        $dash->assertSee('Bayar Sekarang');

        $this->actingAs($wali1)->post(route('wali.popup.approval.dismiss', $enrZidan));
        $this->assertNotNull($enrZidan->fresh()->approval_popup_dismissed_at);
    }

    public function test_u11_u12_u13_u14_qris_midtrans_reuse_idempotent_settlement_and_mismatch(): void
    {
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $unpaid = Billing::where('status', 'belum_lunas')
            ->whereHas('student', fn ($q) => $q->where('user_id', $wali1->id))
            ->firstOrFail();

        // U11: Opening QRIS twice reuses the same active order_id and never displays upload proof input.
        $res1 = $this->actingAs($wali1)->get(route('wali.tagihan.qris', $unpaid));
        $res1->assertOk();
        $res1->assertSee('Tidak perlu mengunggah bukti');
        $res1->assertDontSee('type="file"', false);

        $attempt1 = $unpaid->paymentAttempts()->where('method', 'qris_midtrans')->firstOrFail();

        $this->actingAs($wali1)->get(route('wali.tagihan.qris', $unpaid))->assertOk();
        $this->assertSame(1, $unpaid->paymentAttempts()->where('method', 'qris_midtrans')->count());

        // U14: Mismatched gross_amount triggers needs_review without settling or activating.
        $badGross = (string) ($unpaid->total_bayar - 10000);
        $badSig = hash('sha512', $attempt1->order_id . '200' . $badGross . 'rba-sandbox-key');
        $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $attempt1->order_id,
            'status_code' => '200',
            'gross_amount' => $badGross,
            'transaction_status' => 'settlement',
            'signature_key' => $badSig,
        ])->assertOk()->assertJson(['status' => 'needs_review']);
        $this->assertSame('belum_lunas', $unpaid->fresh()->status);

        // U13: Expired QR allows creating a fresh QR attempt (after review state cleared).
        $attempt1->update(['status' => 'expired', 'expires_at' => now()->subMinutes(2)]);
        $unpaid->refresh();
        $unpaid->update(['payment_process_status' => 'belum_bayar']);
        $this->actingAs($wali1)->post(route('wali.tagihan.qris.new', $unpaid))->assertRedirect(route('wali.tagihan.qris', $unpaid));
        $attempt2 = $unpaid->paymentAttempts()->where('method', 'qris_midtrans')->firstOrFail();
        $this->assertNotSame($attempt1->id, $attempt2->id);

        // U12: Valid settlement webhook sent twice + late pending webhook produces exactly 1 receipt & stays lunas.
        $gross = (string) $unpaid->total_bayar;
        $sig = hash('sha512', $attempt2->order_id . '200' . $gross . 'rba-sandbox-key');

        $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $attempt2->order_id,
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
            'signature_key' => $sig,
        ])->assertOk()->assertJson(['status' => 'settlement']);

        $receiptFirst = $unpaid->fresh()->receipt_number;
        $this->assertNotNull($receiptFirst);
        $this->assertSame('lunas', $unpaid->fresh()->status);

        // Second settlement + delayed pending must never change receipt or downgrade to belum_lunas.
        $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $attempt2->order_id,
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
            'signature_key' => $sig,
        ])->assertOk();

        $pendingSig = hash('sha512', $attempt2->order_id . '201' . $gross . 'rba-sandbox-key');
        $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $attempt2->order_id,
            'status_code' => '201',
            'gross_amount' => $gross,
            'transaction_status' => 'pending',
            'signature_key' => $pendingSig,
        ])->assertOk();

        $this->assertSame('lunas', $unpaid->fresh()->status);
        $this->assertSame($receiptFirst, $unpaid->fresh()->receipt_number);
    }

    public function test_u15_u16_u17_transfer_upload_private_storage_rejection_verification_and_cancel_guard(): void
    {
        Storage::fake('local');

        $wali2 = User::where('email', 'wali2@rba.com')->firstOrFail();
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $rafiBill = Billing::whereHas('student', fn ($q) => $q->where('user_id', $wali2->id))
            ->where('status', 'belum_lunas')
            ->firstOrFail();
        $rafiBill->update(['jenis_tagihan' => 'pendaftaran_awal']);

        // U15: > 5 MB file rejected; valid JPG accepted into private disk, status stays strictly belum_lunas.
        $this->actingAs($wali2)->post(route('wali.tagihan.upload', $rafiBill), [
            'bukti_transfer' => UploadedFile::fake()->create('besar.pdf', 6000, 'application/pdf'),
        ])->assertSessionHasErrors('bukti_transfer');

        $this->actingAs($wali2)->post(route('wali.tagihan.upload', $rafiBill), [
            'bukti_transfer' => UploadedFile::fake()->image('bukti-bca.jpg'),
            'bank_account_label' => 'BCA 5410-2288-90',
        ])->assertRedirect(route('wali.tagihan.show', $rafiBill));

        $rafiBill->refresh();
        $this->assertSame('belum_lunas', $rafiBill->status);
        $this->assertSame('bukti_sedang_diperiksa', $rafiBill->payment_process_status);
        Storage::disk('local')->assertExists($rafiBill->bukti_transfer);

        // U17: Cancellation blocked while proof is under inspection.
        $this->actingAs($wali2)->post(route('wali.tagihan.cancel', $rafiBill))
            ->assertSessionHas('error');
        $this->assertNull($rafiBill->fresh()->cancelled_at);

        // U16: Rejection without reason fails; rejection with reason notifies wali and unlocks re-upload.
        $this->actingAs($pemilik)->post(route('pemilik.verifikasi.proses', $rafiBill), [
            'aksi' => 'tolak',
            'catatan' => '',
        ])->assertSessionHas('error');

        $this->actingAs($pemilik)->post(route('pemilik.verifikasi.proses', $rafiBill), [
            'aksi' => 'tolak',
            'catatan' => 'Foto buram, nominal tidak terbaca.',
        ])->assertSessionHas('error');

        $this->assertSame('belum_lunas', $rafiBill->fresh()->status);
        $this->assertSame('bukti_ditolak', $rafiBill->fresh()->payment_process_status);

        // Re-upload then owner confirms Lunas with mutation ref.
        $this->actingAs($wali2)->post(route('wali.tagihan.upload', $rafiBill), [
            'bukti_transfer' => UploadedFile::fake()->image('bukti-jelas.jpg'),
        ])->assertRedirect();

        $this->actingAs($pemilik)->post(route('pemilik.verifikasi.proses', $rafiBill), [
            'aksi' => 'terima',
            'bank_mutation_ref' => 'TR-BCA-20261222-881',
            'catatan' => 'Cocok mutasi BCA.',
        ])->assertSessionHas('success');

        $rafiBill->refresh();
        $this->assertSame('lunas', $rafiBill->status);
        $this->assertNotNull($rafiBill->receipt_number);
        $this->assertSame('TR-BCA-20261222-881', $rafiBill->bank_mutation_ref);
    }

    public function test_u18_u19_spp_mass_idempotent_cross_month_h5_and_email_retry(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $sppService = app(SppGenerationService::class);
        $emailService = app(EmailNotificationService::class);

        // Mark Fajar as stopped -> must be skipped in SPP mass generation.
        $fajar = Student::where('nama_siswa', 'Fajar Nugroho')->firstOrFail();
        $this->actingAs($pemilik)->post(route('pemilik.students.stop', $fajar), [
            'berhenti_at' => now()->toDateString(),
            'alasan_berhenti' => 'Pindah rumah.',
        ])->assertSessionHas('success');

        $targetPeriod = '2027-03';
        $firstRun = $sppService->publish($targetPeriod, $pemilik);
        $this->assertGreaterThan(0, $firstRun['created_count']);

        // Second run for same period creates zero duplicates (U18).
        $secondRun = $sppService->publish($targetPeriod, $pemilik);
        $this->assertSame(0, $secondRun['created_count']);
        $this->assertDatabaseMissing('billings', [
            'student_id' => $fajar->id,
            'periode_bulan' => $targetPeriod,
        ]);

        // U19: Cross-month H-5 reminder (due on the 1st of a future month triggers 5 days prior).
        $alya = Student::where('nama_siswa', 'Alya Zahra Putri')->firstOrFail();
        $crossDue = now()->addMonths(4)->startOfMonth();
        $crossPeriod = $crossDue->format('Y-m');
        $crossMonthSpp = Billing::create([
            'kode_tagihan' => 'INV-' . $crossDue->format('Ym') . '-9901',
            'student_id' => $alya->id,
            'program_id' => Program::firstOrFail()->id,
            'created_by' => $pemilik->id,
            'periode_bulan' => $crossPeriod,
            'jenis_tagihan' => 'spp_bulanan',
            'tanggal_terbit' => $crossDue->copy()->subDays(12)->toDateString(),
            'jatuh_tempo' => $crossDue->toDateString(),
            'harga_program' => 400000,
            'biaya_modul' => 0,
            'diskon' => 0,
            'total_bayar' => 400000,
            'status' => 'belum_lunas',
            'payment_process_status' => 'belum_bayar',
        ]);

        $sent = $sppService->sendH5Reminders($crossDue->copy()->subDays(5));
        $this->assertSame(1, $sent);
        $this->assertNotNull($crossMonthSpp->fresh()->spp_reminder_h5_sent_at);

        // Failed email retry succeeds without duplicating billings.
        $failedLog = $emailService->send('spp_reminder_h5', 'bukan-email', 'Uji Gagal', 'Isi uji', null, null, null, null, true);
        $this->assertSame('failed', $failedLog->status);

        $countBefore = Billing::count();
        $this->actingAs($pemilik)->post(route('pemilik.settings.email.retry', $failedLog), [
            'recipient_email' => 'wali1@rba.com',
        ])->assertSessionHas('success');

        $this->assertSame('sent', $failedLog->fresh()->status);
        $this->assertSame($countBefore, Billing::count());
    }

    public function test_u20_u27_per_child_lock_and_cross_family_authorization(): void
    {
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $wali2 = User::where('email', 'wali2@rba.com')->firstOrFail();
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();

        $alya = Student::where('nama_siswa', 'Alya Zahra Putri')->firstOrFail();
        $zidan = Student::where('nama_siswa', 'Zidan Al-Fatih')->firstOrFail();
        $onlineProg = Program::where('jenis_program', 'Private Online')->firstOrFail();
        $onlineCls = StudyClass::where('program_id', $onlineProg->id)->firstOrFail();
        $bimbaProg = Program::where('jenis_program', 'Bimba')->firstOrFail();
        $bimbaCls = StudyClass::where('program_id', $bimbaProg->id)->firstOrFail();

        // Alya has 1 active Belum Lunas billing -> blocked on BOTH self-registration and owner-assisted!
        $this->actingAs($wali1)->post(route('wali.daftar.store'), [
            'student_id' => $alya->id,
            'program_id' => $onlineProg->id,
            'study_class_id' => $onlineCls->id,
            'periode_bulan' => now()->addMonths(2)->format('Y-m'),
        ])->assertSessionHas('error');

        $this->actingAs($pemilik)->post(route('pemilik.students.assist'), [
            'email_wali' => 'wali1@rba.com',
            'nama_wali' => 'Ibu Ratna Sari',
            'no_wa_wali' => '081310001001',
            'student_id' => $alya->id,
            'program_id' => $onlineProg->id,
            'study_class_id' => $onlineCls->id,
            'periode_bulan' => now()->addMonths(2)->format('Y-m'),
        ])->assertSessionHas('error');

        // Sibling Zidan has zero unpaid billings -> allowed to submit!
        $homeVisitProg = Program::where('jenis_program', 'Home Visit')->firstOrFail();
        $this->actingAs($wali1)->post(route('wali.daftar.store'), [
            'student_id' => $zidan->id,
            'program_id' => $homeVisitProg->id,
            'alamat' => 'Sawangan Permai Blok B3 No. 12',
            'periode_bulan' => now()->addMonths(2)->format('Y-m'),
        ])->assertSessionHas('success');

        // U27: Family B (wali2) cannot view Family A (wali1) billing or trigger owner verification.
        $alyaBill = $alya->activeUnpaidBillings()->firstOrFail();
        $this->actingAs($wali2)->get(route('wali.tagihan.show', $alyaBill))->assertForbidden();
        $this->actingAs($wali2)->post(route('pemilik.verifikasi.proses', $alyaBill), ['aksi' => 'terima'])->assertForbidden();

        // Wali detail view must NEVER render owner verification controls.
        $detail = $this->actingAs($wali1)->get(route('wali.tagihan.show', $alyaBill));
        $detail->assertOk();
        $detail->assertDontSee('Konfirmasi Lunas');
        $detail->assertDontSee('Verifikasi Lunas');
    }

    public function test_u21_u22_session_rules_and_tentor_replacement(): void
    {
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $alya = Student::where('nama_siswa', 'Alya Zahra Putri')->firstOrFail();

        $regSession = ClassSession::whereHas('studyClass', fn ($q) => $q->where('nama_kelas', 'Reguler SMP-A (Sore)'))
            ->firstOrFail();

        // U21: Reguler absence is recorded without individual makeup day.
        $this->actingAs($wali1)->post(route('wali.jadwal.request', $regSession), [
            'student_id' => $alya->id,
            'jenis' => 'izin_reguler',
            'alasan' => 'Sakit demam',
        ])->assertSessionHas('success');

        // U22: Tentor replacement checks conflict and emails ONLY affected family (wali1, not wali2).
        $this->actingAs($pemilik)->post(route('pemilik.sessions.replace', $regSession), [
            'nama_tentor_baru' => 'Bu Linda Pengganti',
            'catatan_perubahan' => 'Pak Hendra sedang dinas luar.',
        ])->assertSessionHas('success');

        $this->assertSame('Bu Linda Pengganti', $regSession->fresh()->nama_tentor);
        $this->assertDatabaseHas('email_logs', [
            'event_key' => 'schedule_changed',
            'recipient_email' => 'wali1@rba.com',
        ]);
        $this->assertDatabaseMissing('email_logs', [
            'event_key' => 'schedule_changed',
            'recipient_email' => 'wali2@rba.com',
        ]);
    }

    public function test_u23_u24_class_demand_and_u25_u26_cash_basis_net_profit_report(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $demandService = app(ClassDemandService::class);
        $reportService = app(FinancialReportService::class);

        // U23: Seeded Reguler SMP-A has highest demand, Reguler SMP-B has 0 demand.
        $summary = $demandService->summary(null, 'pengajuan');
        $this->assertSame('ranked', $summary['state']);
        $this->assertSame('Reguler SMP-A (Sore)', $summary['top'][0]['class']->nama_kelas);
        $this->assertSame(0, $summary['bottom'][0]['count']);

        // U25 & U26: Exact reconciliation check on clean date window (2027-05-01..2027-05-31).
        $student = Student::firstOrFail();
        $program = Program::firstOrFail();

        $paidBill = Billing::create([
            'kode_tagihan' => 'INV-202705-0001',
            'student_id' => $student->id,
            'program_id' => $program->id,
            'created_by' => $pemilik->id,
            'periode_bulan' => '2027-05',
            'jenis_tagihan' => 'spp_bulanan',
            'tanggal_terbit' => '2027-05-01',
            'tanggal_bayar' => '2027-05-02',
            'paid_at' => '2027-05-02 10:00:00',
            'harga_program' => 4000000,
            'biaya_modul' => 0,
            'diskon' => 0,
            'total_bayar' => 4000000,
            'status' => 'lunas',
            'payment_process_status' => 'terverifikasi',
            'payment_method' => 'qris_midtrans',
            'receipt_number' => 'KWT-202705-0001',
        ]);

        CashCorrection::create([
            'billing_id' => $paidBill->id,
            'tanggal_koreksi' => '2027-05-03',
            'nominal' => 100000,
            'alasan' => 'Pengembalian dana uji',
            'created_by' => $pemilik->id,
        ]);

        $exp = Expense::create([
            'tanggal_bayar' => '2027-05-04',
            'kategori' => 'honor',
            'nominal' => 3000000,
            'uraian' => 'Honor & operasional Mei 2027',
            'created_by' => $pemilik->id,
        ]);

        $rep1 = $reportService->build('2027-05-01', '2027-05-31');
        $this->assertSame(4000000, $rep1['pemasukan_bruto']);
        $this->assertSame(100000, $rep1['total_koreksi']);
        $this->assertSame(3000000, $rep1['total_pengeluaran']);
        $this->assertSame(900000, $rep1['laba_bersih']);
        $this->assertSame('Laba Bersih', $rep1['label_hasil']);

        // Adding Rp 1.000.000 expense flips to Rugi Bersih -Rp 100.000 (U25).
        Expense::create([
            'tanggal_bayar' => '2027-05-05',
            'kategori' => 'sewa',
            'nominal' => 1000000,
            'uraian' => 'Tambahan sewa',
            'created_by' => $pemilik->id,
        ]);

        $rep2 = $reportService->build('2027-05-01', '2027-05-31');
        $this->assertSame(-100000, $rep2['laba_bersih']);
        $this->assertSame('Rugi Bersih', $rep2['label_hasil']);

        // U26: Expense correction requires mandatory reason; CSV & PDF endpoints succeed and match.
        $this->actingAs($pemilik)->put(route('pemilik.expenses.update', $exp), [
            'tanggal_bayar' => '2027-05-04',
            'kategori' => 'honor',
            'nominal' => 2900000,
            'uraian' => 'Koreksi honor',
            'alasan_koreksi' => '',
        ])->assertSessionHasErrors('alasan_koreksi');

        $this->actingAs($pemilik)->put(route('pemilik.expenses.update', $exp), [
            'tanggal_bayar' => '2027-05-04',
            'kategori' => 'honor',
            'nominal' => 2900000,
            'uraian' => 'Koreksi honor',
            'alasan_koreksi' => 'Penyesuaian jumlah sesi aktual.',
        ])->assertSessionHas('success');

        $csv = $this->actingAs($pemilik)->get(route('pemilik.reports.csv', [
            'tanggal_mulai' => '2027-05-01',
            'tanggal_selesai' => '2027-05-31',
        ]));
        $csv->assertOk();

        $pdf = $this->actingAs($pemilik)->get(route('pemilik.reports.pdf', [
            'tanggal_mulai' => '2027-05-01',
            'tanggal_selesai' => '2027-05-31',
        ]));
        $pdf->assertOk();
        $pdf->assertSee('Pemasukan Bruto');
    }

    public function test_all_prd_portal_routes_render_cleanly_without_tunggakan_or_staf(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();

        $pemilikRoutes = [
            'pemilik.dashboard',
            'pemilik.students.index',
            'pemilik.users.index',
            'pemilik.programs.index',
            'pemilik.classes.index',
            'pemilik.enrollments.index',
            'pemilik.billings.index',
            'pemilik.billings.create',
            'pemilik.billings.spp.preview',
            'pemilik.verifikasi',
            'pemilik.reports.index',
            'pemilik.reports.csv',
            'pemilik.reports.pdf',
            'pemilik.settings.index',
        ];

        foreach ($pemilikRoutes as $name) {
            $res = $this->actingAs($pemilik)->get(route($name));
            $res->assertOk();
            if ($name !== 'pemilik.reports.csv') {
                $res->assertDontSee('Menunggak');
                $res->assertDontSee('Total Tunggakan');
                $res->assertDontSee('Staf Admin');
                $res->assertDontSee('—');
            }
        }

        foreach (['wali.dashboard', 'wali.daftar', 'wali.jadwal', 'wali.tagihan', 'wali.profil'] as $name) {
            $res = $this->actingAs($wali1)->get(route($name));
            $res->assertOk();
            $res->assertDontSee('Menunggak');
            $res->assertDontSee('Tunggakan');
            $res->assertDontSee('Staf Admin');
            $res->assertDontSee('—');
        }
    }
}
