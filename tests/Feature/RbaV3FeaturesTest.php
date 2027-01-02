<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Billing;
use App\Models\Certificate;
use App\Models\ClassMaterial;
use App\Models\ClassSession;
use App\Models\ClassWaitlist;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\Program;
use App\Models\ProgressReport;
use App\Models\PromoCode;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\Testimonial;
use App\Models\TrialRequest;
use App\Models\Tutor;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RbaV3FeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_wali_can_edit_delete_clean_child_and_cannot_delete_child_with_billings(): void
    {
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $alya = Student::where('nama_siswa', 'Alya Zahra Putri')->firstOrFail();

        // Child with existing billing cannot be deleted permanently.
        $this->actingAs($wali1)->delete(route('wali.profil.child.destroy', $alya))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('students', ['id' => $alya->id]);

        // Create a clean child (no billing, no enrollment), edit it, then delete it.
        $clean = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-TEST-901',
            'nama_siswa' => 'Anak Salah Ketik',
            'tanggal_lahir' => '2017-01-01',
            'jenjang' => 'SD',
            'nama_ortu' => $wali1->name,
            'no_wa_ortu' => $wali1->no_hp ?: '081234567890',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);

        $this->actingAs($wali1)->put(route('wali.profil.child.update', $clean), [
            'nama_siswa' => 'Anak Sudah Benar',
            'tanggal_lahir' => '2017-01-01',
            'jenjang' => 'SD',
            'tanggal_gajian_ortu' => '5',
        ])->assertSessionHas('success');
        $this->assertSame('Anak Sudah Benar', $clean->fresh()->nama_siswa);

        $this->actingAs($wali1)->delete(route('wali.profil.child.destroy', $clean))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('students', ['id' => $clean->id]);
    }

    public function test_trial_request_waitlist_and_public_receipt_verification(): void
    {
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $zidan = Student::where('nama_siswa', 'Zidan Al-Fatih')->firstOrFail();
        $fullClass = StudyClass::where('nama_kelas', 'Privat Intensif Sore (1-on-1)')->firstOrFail();
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();

        // Trial class submission from public website.
        $this->post(route('trial.store'), [
            'nama_wali' => 'Ibu Uji Trial',
            'no_wa' => '081299001122',
            'nama_anak' => 'Dafa Pratama',
            'jenjang' => 'SD',
            'program_id' => $progReg->id,
            'jadwal_pilihan' => 'Selasa Sore 16.30',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('trial_requests', ['nama_anak' => 'Dafa Pratama', 'status' => 'menunggu']);

        // Waitlist submission rejects mismatched jenjang (Bimba -> SMA class).
        $this->actingAs($wali1)->post(route('wali.waitlist.store'), [
            'student_id' => $zidan->id,
            'study_class_id' => $fullClass->id,
        ])->assertSessionHas('error');
        $this->assertDatabaseMissing('class_waitlists', ['student_id' => $zidan->id, 'study_class_id' => $fullClass->id]);

        // Waitlist submission succeeds for an eligible SMA student on a full SMA class.
        $smaStudent = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-WLT-001',
            'nama_siswa' => 'Kakak Uji Waitlist',
            'tanggal_lahir' => '2009-04-12',
            'jenjang' => 'SMA',
            'nama_ortu' => $wali1->name,
            'no_wa_ortu' => '081310001001',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);
        $this->actingAs($wali1)->post(route('wali.waitlist.store'), [
            'student_id' => $smaStudent->id,
            'study_class_id' => $fullClass->id,
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('class_waitlists', ['student_id' => $smaStudent->id, 'study_class_id' => $fullClass->id]);

        // Public QR receipt verification shows LUNAS and masks student full name.
        $paid = Billing::where('status', 'lunas')->whereNotNull('receipt_number')->firstOrFail();
        $res = $this->get(route('receipt.verify', $paid->receipt_number));
        $res->assertOk();
        $res->assertSee('LUNAS');
        $res->assertSee($paid->receipt_number);
        $res->assertDontSee($wali1->email);
    }

    public function test_bundle_promo_referral_discounts_and_credit_reward(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $this->assertNotNull($wali1->referral_code);

        // New family registers with wali1 referral code.
        $this->post(route('register.post'), [
            'name' => 'Ibu Baru Ref',
            'email' => 'iburef@email.com',
            'no_hp' => '081288776655',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'referral_code' => $wali1->referral_code,
            'accept_terms' => '1',
        ])->assertRedirect(route('activation.notice'));

        $refUser = User::where('email', 'iburef@email.com')->firstOrFail();
        $this->assertSame($wali1->id, $refUser->referred_by_user_id);
        $this->assertSame(25000, (int) $refUser->referral_credit);

        $refChild = Student::create([
            'user_id' => $refUser->id,
            'nis' => 'RBA-REF-001',
            'nama_siswa' => 'Rafi Ref',
            'tanggal_lahir' => '2016-05-01',
            'jenjang' => 'SD',
            'nama_ortu' => $refUser->name,
            'no_wa_ortu' => $refUser->no_hp,
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);

        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();
        $clsSd = StudyClass::where('nama_kelas', 'Reguler SD-A (Sore)')->firstOrFail();

        // Submit 3-month bundle + RBAHEMAT promo + referral credit.
        $refUser->update(['email_verified_at' => now()]);
        $this->actingAs($refUser)->post(route('wali.daftar.store'), [
            'student_id' => $refChild->id,
            'program_id' => $progReg->id,
            'study_class_id' => $clsSd->id,
            'periode_bulan' => now()->addMonths(2)->format('Y-m'),
            'paket_bulan' => 3,
            'promo_code' => 'RBAHEMAT',
            'use_referral_credit' => '1',
        ])->assertSessionHas('success');

        $enr = Enrollment::where('student_id', $refChild->id)->firstOrFail();
        $this->assertSame(3, (int) $enr->paket_bulan);
        $this->assertGreaterThan(0, (int) $enr->diskon_disetujui);

        // Approve & settle -> referrer (wali1) earns Rp 25.000 credit.
        $beforeCredit = (int) $wali1->fresh()->referral_credit;
        $this->actingAs($pemilik)->post(route('pemilik.enrollments.approve', $enr), [
            'study_class_id' => $clsSd->id,
        ])->assertSessionHas('success');

        $bill = Billing::where('enrollment_id', $enr->id)->firstOrFail();
        $this->actingAs($refUser)->post(route('wali.tagihan.qris.simulate', $bill));
        $this->assertSame($beforeCredit + 25000, (int) $wali1->fresh()->referral_credit);
    }

    public function test_session_cancel_attendance_ics_material_access_and_certificates(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $wali2 = User::where('email', 'wali2@rba.com')->firstOrFail();
        $alya = Student::where('nama_siswa', 'Alya Zahra Putri')->firstOrFail();

        $regClass = StudyClass::where('nama_kelas', 'Reguler SMP-A (Sore)')->firstOrFail();
        $sessions = ClassSession::where('study_class_id', $regClass->id)->orderBy('tanggal')->get();
        $s1 = $sessions[0];
        $s2 = $sessions[1];

        // Close session with attendance and daily material summary.
        $this->actingAs($pemilik)->post(route('pemilik.sessions.close', $s1), [
            'tentor_bertugas' => $s1->nama_tentor,
            'sesi_dihitung' => 1,
            'materi_harian' => 'Latihan Persamaan Kuadrat',
            'attendance' => [$alya->id => 'hadir'],
            'catat_honor' => 1,
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('session_attendances', ['class_session_id' => $s1->id, 'student_id' => $alya->id, 'status_kehadiran' => 'hadir']);

        // Cancel a single session (holiday).
        $this->actingAs($pemilik)->post(route('pemilik.sessions.cancel', $s2), [
            'catatan_perubahan' => 'Libur nasional',
        ])->assertSessionHas('success');
        $this->assertSame('dibatalkan', $s2->fresh()->status);

        // ICS calendar export works for wali1.
        $ics = $this->actingAs($wali1)->get(route('wali.jadwal.ics', ['student_id' => $alya->id]));
        $ics->assertOk();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics->getContent());

        // Paid material access: wali1 allowed, wali2 forbidden.
        $mat = ClassMaterial::where('study_class_id', $regClass->id)->firstOrFail();
        $this->actingAs($wali1)->get(route('materials.download', $mat))->assertRedirect();
        $this->actingAs($wali2)->get(route('materials.download', $mat))->assertForbidden();

        // Certificate issued by owner; viewable by wali1, forbidden to wali2.
        $this->actingAs($pemilik)->post(route('pemilik.students.certificate.store', $alya), [
            'judul_pencapaian' => 'Juara Evaluasi Matematika',
            'periode_label' => 'Desember 2026',
        ])->assertSessionHas('success');
        $cert = Certificate::where('student_id', $alya->id)->latest()->firstOrFail();
        $this->actingAs($wali1)->get(route('wali.certificate.show', $cert))->assertOk()->assertSee('Juara Evaluasi Matematika');
        $this->actingAs($wali2)->get(route('wali.certificate.show', $cert))->assertForbidden();
    }

    public function test_expense_cancel_user_update_student_reactivate_and_new_pages_render(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $zidan = Student::where('nama_siswa', 'Zidan Al-Fatih')->firstOrFail();

        // Cancel expense excludes it from cash report.
        $exp = Expense::create([
            'tanggal_bayar' => now()->toDateString(),
            'kategori' => 'biaya_lain',
            'nominal' => 50000,
            'uraian' => 'Salah catat ganda',
            'created_by' => $pemilik->id,
        ]);
        $this->actingAs($pemilik)->post(route('pemilik.expenses.cancel', $exp), [
            'cancel_reason' => 'Input dobel',
        ])->assertSessionHas('success');
        $this->assertNotNull($exp->fresh()->cancelled_at);

        // Stop & reactivate student.
        $this->actingAs($pemilik)->post(route('pemilik.students.stop', $zidan), [
            'berhenti_at' => now()->toDateString(),
            'alasan_berhenti' => 'Cuti sementara',
        ])->assertSessionHas('success');
        $this->assertFalse($zidan->fresh()->status_aktif);

        $this->actingAs($pemilik)->post(route('pemilik.students.reactivate', $zidan))
            ->assertSessionHas('success');
        $this->assertTrue($zidan->fresh()->status_aktif);

        // Owner updates wali phone.
        $this->actingAs($pemilik)->put(route('pemilik.users.update', $wali1), [
            'name' => $wali1->name,
            'email' => $wali1->email,
            'role' => 'wali',
            'no_hp' => '081399998888',
        ])->assertSessionHas('success');
        $this->assertSame('081399998888', $wali1->fresh()->no_hp);

        // New Pemilik resource page and all key pages render cleanly without em dashes.
        $this->actingAs($pemilik)->get(route('pemilik.resources.index'))->assertOk()->assertDontSee('—');
        $this->actingAs($pemilik)->get(route('pemilik.dashboard'))->assertOk()->assertSee('Tren Keuangan');
        $this->actingAs($pemilik)->get(route('pemilik.settings.index'))->assertOk()->assertSee('Moderasi Ulasan');
        $this->actingAs($wali1)->get(route('wali.dashboard'))->assertOk()->assertSee('Kode Referral');
        $this->get(route('beranda'))->assertOk()->assertSee('Ulasan Wali Murid')->assertDontSee('—');
    }

    public function test_public_schedule_selection_preserved_across_login(): void
    {
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();
        $clsSd = StudyClass::where('nama_kelas', 'Reguler SD-A (Sore)')->firstOrFail();
        $periode = $clsSd->periode_bulan ?: now()->addMonth()->format('Y-m');

        $this->get(route('program.select', [
            'program' => $progReg->id,
            'study_class_id' => $clsSd->id,
            'periode' => $periode,
        ]))->assertRedirect(route('login'));

        $this->post(route('login.post'), [
            'email' => 'wali1@rba.com',
            'password' => 'password123',
            'role' => 'wali',
        ])->assertRedirect(route('wali.daftar', [
            'program_id' => $progReg->id,
            'study_class_id' => $clsSd->id,
            'periode' => $periode,
        ]));
    }

    public function test_database_seeder_is_idempotent_and_preserves_existing_wali_accounts(): void
    {
        // Simulate Railway state where a real wali registered before master data / pemilik existed.
        $atha = User::create([
            'name' => 'Atha',
            'email' => 'atha@example.com',
            'email_verified_at' => now(),
            'password' => bcrypt('password123'),
            'role' => 'wali',
            'no_hp' => '081234560000',
            'terms_version' => 'v2.0',
            'terms_accepted_at' => now(),
        ]);

        $asep = Student::create([
            'user_id' => $atha->id,
            'nis' => 'RBA-ATHA-001',
            'nama_siswa' => 'Asep santoso',
            'tanggal_lahir' => '2013-06-01',
            'jenjang' => 'SMP',
            'nama_ortu' => 'Atha',
            'no_wa_ortu' => '081234560000',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);

        // Remove master data and pemilik account (preserving Atha and Asep).
        Billing::query()->delete();
        Enrollment::query()->delete();
        ClassMaterial::query()->delete();
        ProgressReport::query()->delete();
        Certificate::query()->delete();
        ClassSession::query()->delete();
        StudyClass::query()->delete();
        Program::query()->delete();
        Tutor::query()->delete();
        Announcement::query()->delete();
        Expense::query()->delete();
        \App\Models\CashCorrection::query()->delete();
        User::where('email', 'pemilik@rba.com')->delete();

        // First re-seed restores everything without touching Atha or Asep.
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'atha@example.com']);
        $this->assertDatabaseHas('students', ['id' => $asep->id, 'nama_siswa' => 'Asep santoso']);
        $this->assertSame(5, Program::count());
        $this->assertSame(7, StudyClass::count());

        $this->post(route('login.post'), [
            'email' => 'pemilik@rba.com',
            'password' => 'password123',
            'role' => 'pemilik',
        ])->assertRedirect(route('pemilik.dashboard'));
        $this->post(route('logout'));

        $this->get(route('beranda'))
            ->assertOk()
            ->assertSee('Kelas Reguler (SD / SMP / SMA)')
            ->assertDontSee('id="schedMonth"', false);

        $this->actingAs($atha)->get(route('wali.daftar'))
            ->assertOk()
            ->assertSee('Kelas Reguler (SD / SMP / SMA)')
            ->assertSee('Home Visit (Tentor ke Rumah)')
            ->assertSee('Program biMBA Pagi (Calistung)');

        // Second re-seed must stay cleanly idempotent with zero duplicate master rows.
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(5, Program::count());
        $this->assertSame(7, StudyClass::count());
        $this->assertSame(1, User::where('email', 'pemilik@rba.com')->count());
        $this->assertSame(5, Tutor::count());
    }

    public function test_legacy_paid_billing_without_receipt_number_recovers_cleanly_on_kuitansi_and_verifikasi(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $paid = Billing::whereIn('student_id', Student::where('user_id', $wali1->id)->pluck('id'))
            ->where('status', 'lunas')
            ->firstOrFail();

        // Simulate legacy paid billing created before receipt_number and payment_method existed.
        \Illuminate\Support\Facades\DB::table('billings')->where('id', $paid->id)->update([
            'receipt_number' => null,
            'payment_method' => null,
            'paid_at' => null,
        ]);

        // Verifikasi page renders cleanly without "Lunas ()".
        $this->actingAs($pemilik)->get(route('pemilik.verifikasi'))
            ->assertOk()
            ->assertDontSee('Lunas ()');

        // Kuitansi endpoint auto-generates receipt_number instead of crashing with HTTP 500.
        $res = $this->actingAs($wali1)->get(route('wali.tagihan.receipt', $paid));
        $fresh = $paid->fresh();
        $this->assertNotEmpty($fresh->receipt_number);
        $this->assertStringStartsWith('KWT-', $fresh->receipt_number);
        $res->assertOk()->assertSee($fresh->receipt_number);

        // Backfill migration runs cleanly on a legacy empty class and legacy paid billing.
        $legacyClass = StudyClass::create([
            'program_id' => Program::where('jenis_program', 'Bimba')->firstOrFail()->id,
            'nama_kelas' => 'Bimba Ceria Pagi',
            'jenjang' => 'SMP',
            'moda' => 'tatap_muka',
            'ruang' => null,
            'nama_tentor' => 'Bu Zul',
            'jadwal_sesi' => 'Pagi (09.30-12.00)',
            'jam_mulai' => '16:30',
            'jam_selesai' => '18:00',
            'hari' => 'Senin & Rabu',
            'kuota_maks' => 5,
            'sisa_kuota' => 5,
            'status_terbit' => 'dibuka',
        ]);
        \Illuminate\Support\Facades\DB::table('billings')->where('id', $paid->id)->update([
            'receipt_number' => null,
            'payment_method' => null,
        ]);

        $migration = require database_path('migrations/2026_12_31_000001_backfill_legacy_billings_and_classes.php');
        $migration->up();

        $legacyClass->refresh();
        $this->assertSame('diarsipkan', $legacyClass->status_terbit);
        $this->assertSame('Bimba', $legacyClass->jenjang);
        $this->assertSame('09:30', $legacyClass->jam_mulai);
        $this->assertSame('12:00', $legacyClass->jam_selesai);
        $this->assertNotEmpty($paid->fresh()->receipt_number);
        $this->assertSame('transfer_bank', $paid->fresh()->payment_method);
    }

    public function test_branded_403_approval_banner_spp_popup_and_integration_status(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $wali2 = User::where('email', 'wali2@rba.com')->firstOrFail();

        // Pemilik accessing Wali routes gets branded HTTP 403 role-switch guide (no em dashes).
        foreach (['wali.daftar', 'wali.dashboard'] as $routeName) {
            $this->actingAs($pemilik)->get(route($routeName))
                ->assertForbidden()
                ->assertSee('Halaman Tidak Sesuai Peran Aktif')
                ->assertSee('Keluar & Ganti Akun')
                ->assertDontSee('—');
        }

        // Wali1 with an approved enrollment & unpaid initial billing keeps seeing the persistent approval banner
        // even after a newer cancelled enrollment exists and the approval pop-up is dismissed.
        $zidan = Student::where('nama_siswa', 'Zidan Al-Fatih')->firstOrFail();
        $prog = Program::where('jenis_program', 'Bimba')->firstOrFail();
        $cls = StudyClass::where('program_id', $prog->id)->firstOrFail();

        $approved = Enrollment::create([
            'kode_pendaftaran' => 'REQ-202702-881',
            'student_id' => $zidan->id,
            'program_id' => $prog->id,
            'study_class_id' => $cls->id,
            'initial_study_class_id' => $cls->id,
            'tanggal_daftar' => now()->toDateString(),
            'periode_bulan' => '2027-02',
            'tarif_disetujui' => 300000,
            'status' => 'disetujui',
            'decided_by' => $pemilik->id,
            'decided_at' => now()->subHour(),
            'reserved_until' => now()->addHours(20),
            'approval_popup_dismissed_at' => now()->subMinutes(10),
        ]);

        Billing::create([
            'kode_tagihan' => 'INV-202702-8810',
            'student_id' => $zidan->id,
            'program_id' => $prog->id,
            'enrollment_id' => $approved->id,
            'created_by' => $pemilik->id,
            'periode_bulan' => '2027-02',
            'jenis_tagihan' => 'pendaftaran_awal',
            'tanggal_terbit' => now()->toDateString(),
            'jatuh_tempo' => now()->addDay()->toDateString(),
            'harga_program' => 300000,
            'biaya_modul' => 0,
            'diskon' => 0,
            'total_bayar' => 300000,
            'status' => 'belum_lunas',
            'payment_process_status' => 'belum_bayar',
        ]);

        Enrollment::create([
            'kode_pendaftaran' => 'REQ-202702-882',
            'student_id' => $zidan->id,
            'program_id' => $prog->id,
            'study_class_id' => $cls->id,
            'initial_study_class_id' => $cls->id,
            'tanggal_daftar' => now()->toDateString(),
            'periode_bulan' => '2027-03',
            'tarif_disetujui' => 300000,
            'status' => 'dibatalkan',
            'created_at' => now()->addMinutes(5),
            'updated_at' => now()->addMinutes(5),
        ]);

        $this->actingAs($wali1)->get(route('wali.dashboard', ['student_id' => $zidan->id]))
            ->assertOk()
            ->assertSee('Kelas Disetujui Pemilik')
            ->assertSee('Bayar Sekarang');

        // Wali2 sees monthly SPP pop-up with Indonesian formatted period and can dismiss cleanly without 403.
        $rafiBill = Billing::whereHas('student', fn ($q) => $q->where('user_id', $wali2->id))
            ->where('status', 'belum_lunas')
            ->firstOrFail();
        $rafiBill->update([
            'jenis_tagihan' => 'spp_bulanan',
            'periode_bulan' => '2026-12',
            'spp_popup_dismissed_on' => null,
        ]);

        $this->actingAs($wali2)->get(route('wali.dashboard'))
            ->assertOk()
            ->assertSee('Tagihan SPP Aktif Keluarga')
            ->assertSee('Desember 2026');

        $this->actingAs($wali2)->post(route('wali.popup.spp.dismiss'))
            ->assertRedirect();

        // Pemilik settings shows Mail and Midtrans live status indicators cleanly.
        $this->actingAs($pemilik)->get(route('pemilik.settings.index'))
            ->assertOk()
            ->assertSee('Status Integrasi Email dan Midtrans')
            ->assertSee('Pengiriman Email')
            ->assertSee('Pembayaran QRIS Midtrans')
            ->assertDontSee('—');
    }
}
