<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\Program;
use App\Models\SessionRequest;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\EnrollmentEligibilityService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuditP1ClassesAndLearningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_rba14_rba15_empty_class_blocked_and_private_reguler_quota_caps(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $zidan = Student::where('nama_siswa', 'Zidan Al-Fatih')->firstOrFail();
        $progPrivate = Program::where('jenis_program', 'Private')->firstOrFail();
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();
        $progBimba = Program::where('jenis_program', 'Bimba')->firstOrFail();

        // Private 1-on-1 cannot have quota > 1.
        $this->actingAs($pemilik)->post(route('pemilik.classes.store'), [
            'program_id' => $progPrivate->id,
            'nama_kelas' => 'Privat Salah Kuota',
            'jenjang' => 'SMP',
            'nama_tentor' => 'Bu Linda',
            'jadwal_sesi' => 'Sore Sesi 1 (16.30-18.00)',
            'hari' => 'Senin',
            'kuota_maks' => 8,
            'status_terbit' => 'draf',
        ])->assertSessionHasErrors('kuota_maks');

        // Reguler cannot have quota > 5.
        $this->actingAs($pemilik)->post(route('pemilik.classes.store'), [
            'program_id' => $progReg->id,
            'nama_kelas' => 'Reguler Salah Kuota',
            'jenjang' => 'SMP',
            'nama_tentor' => 'Pak Hendra',
            'jadwal_sesi' => 'Sore Sesi 1 (16.30-18.00)',
            'hari' => 'Senin',
            'kuota_maks' => 6,
            'status_terbit' => 'draf',
        ])->assertSessionHasErrors('kuota_maks');

        // Fixed-schedule class cannot be published as dibuka without upcoming sessions.
        $this->actingAs($pemilik)->post(route('pemilik.classes.store'), [
            'program_id' => $progBimba->id,
            'nama_kelas' => 'Bimba Kosong',
            'jenjang' => 'Bimba',
            'nama_tentor' => 'Bu Zul',
            'jadwal_sesi' => 'Pagi (09.30-12.00)',
            'hari' => 'Selasa',
            'kuota_maks' => 5,
            'status_terbit' => 'dibuka',
        ])->assertSessionHasErrors('status_terbit');

        // Submitting enrollment for an empty class directly must be blocked.
        $emptyCls = StudyClass::create([
            'program_id' => $progBimba->id,
            'nama_kelas' => 'Bimba Tanpa Tanggal',
            'jenjang' => 'Bimba',
            'periode_bulan' => '2027-07',
            'moda' => 'tatap_muka',
            'ruang' => 'Ruang biMBA',
            'nama_tentor' => 'Bu Zul',
            'jadwal_sesi' => 'Pagi (09.30-12.00)',
            'jam_mulai' => '09:30',
            'jam_selesai' => '12:00',
            'hari' => 'Selasa',
            'kuota_maks' => 5,
            'sisa_kuota' => 5,
            'status_terbit' => 'dibuka',
        ]);

        $this->actingAs($wali1)->post(route('wali.daftar.store'), [
            'student_id' => $zidan->id,
            'program_id' => $progBimba->id,
            'study_class_id' => $emptyCls->id,
            'periode_bulan' => '2027-07',
        ])->assertSessionHas('error');
    }

    public function test_rba17_home_visit_requires_accepted_offer_before_approval_and_bills_visits(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $zidan = Student::where('nama_siswa', 'Zidan Al-Fatih')->firstOrFail();
        $hvProg = Program::where('jenis_program', 'Home Visit')->firstOrFail();
        $hvCls = StudyClass::where('program_id', $hvProg->id)->firstOrFail();

        $this->actingAs($wali1)->post(route('wali.daftar.store'), [
            'student_id' => $zidan->id,
            'program_id' => $hvProg->id,
            'alamat' => 'Sawangan Permai Blok A1',
            'jumlah_kunjungan' => 4,
            'periode_bulan' => '2027-07',
        ])->assertSessionHas('success');

        $enr = Enrollment::where('student_id', $zidan->id)->where('program_id', $hvProg->id)->firstOrFail();

        // Direct approval without accepted offer MUST be rejected!
        $this->actingAs($pemilik)->post(route('pemilik.enrollments.approve', $enr), [
            'study_class_id' => $hvCls->id,
        ])->assertSessionHas('error');
        $this->assertSame('menunggu_persetujuan', $enr->fresh()->status);

        // Offer 4 visits @ Rp 150.000 -> Wali accepts -> Approve bills Rp 600.000!
        $this->actingAs($pemilik)->post(route('pemilik.enrollments.alternative', $enr), [
            'offered_study_class_id' => $hvCls->id,
            'offered_tarif' => 150000,
            'jumlah_kunjungan' => 4,
            'offered_periode_bulan' => '2027-07',
            'offered_note' => 'Jarak 3 km, tarif Rp 150.000 x 4 kunjungan.',
        ])->assertSessionHas('success');

        $this->actingAs($wali1)->post(route('wali.pengajuan.respond', $enr), [
            'keputusan' => 'terima',
        ])->assertSessionHas('success');

        $this->actingAs($pemilik)->post(route('pemilik.enrollments.approve', $enr), [
            'study_class_id' => $hvCls->id,
        ])->assertSessionHas('success');

        $bill = Billing::where('enrollment_id', $enr->id)->firstOrFail();
        $this->assertSame(600000, (int) $bill->total_bayar);
    }

    public function test_rba18_rba19_rba20_program_validation_scheduled_stop_and_safe_delete(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $zidan = Student::where('nama_siswa', 'Zidan Al-Fatih')->firstOrFail();

        // RBA-18: reversed tarif_min/tarif_max rejected.
        $this->actingAs($pemilik)->post(route('pemilik.programs.store'), [
            'nama_program' => 'Home Visit Salah Rentang',
            'jenis_program' => 'Home Visit',
            'tarif' => 150000,
            'tarif_min' => 200000,
            'tarif_max' => 120000,
            'satuan_tarif' => 'per_pertemuan',
        ])->assertSessionHasErrors('tarif_max');

        // RBA-19: future stop date keeps student active today.
        $futureDate = now()->addDays(20)->toDateString();
        $this->actingAs($pemilik)->post(route('pemilik.students.stop', $zidan), [
            'berhenti_at' => $futureDate,
            'alasan_berhenti' => 'Akan pindah bulan depan',
        ])->assertSessionHas('success');
        $this->assertTrue($zidan->fresh()->status_aktif);
        $this->assertSame($futureDate, $zidan->fresh()->berhenti_at?->toDateString());

        // RBA-20: deleting last pemilik or user with linked records is blocked cleanly (no 500).
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $this->actingAs($pemilik)->delete(route('pemilik.users.destroy', $wali1))->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $wali1->id]);
    }

    public function test_rba21_rba22_rba24_rba25_rba33_online_overlap_honor_owed_cancel_and_pagination(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $eligibility = app(EnrollmentEligibilityService::class);

        // RBA-21: two different online classes with different tutors MAY run simultaneously.
        $this->assertNull($eligibility->hasRoomOrTentorConflict(
            now()->addDays(4)->toDateString(),
            '19:00',
            '20:00',
            'Tentor Berbeda Baru',
            'Online (Google Meet)',
            null,
            'online'
        ));

        // RBA-24 & RBA-25: tentor_tiba marks honor_terutang without deducting cash; paying creates linked expense; cancelling resets honor_terutang.
        $cls = StudyClass::where('nama_kelas', 'Privat Intensif Sore (1-on-1)')->firstOrFail();
        $rafi = Student::where('nama_siswa', 'Muhammad Rafi Akbar')->firstOrFail();
        $session = ClassSession::where('study_class_id', $cls->id)->firstOrFail();

        $req = SessionRequest::create([
            'class_session_id' => $session->id,
            'student_id' => $rafi->id,
            'requested_by' => $rafi->user_id,
            'jenis' => 'ganti_jadwal_privat',
            'alasan' => 'Mendadak sakit',
            'status' => 'menunggu',
        ]);

        $expCountBefore = Expense::count();
        $this->actingAs($pemilik)->post(route('pemilik.session-requests.decide', $req), [
            'keputusan' => 'tentor_tiba',
            'catatan_pemilik' => 'Tentor sudah sampai lokasi.',
        ])->assertSessionHas('success');

        $session->refresh();
        $this->assertTrue($session->honor_terutang);
        $this->assertFalse($session->honor_dibayar);
        $this->assertSame($expCountBefore, Expense::count());

        $this->actingAs($pemilik)->post(route('pemilik.sessions.pay-honor', $session))
            ->assertSessionHas('success');
        $session->refresh();
        $this->assertTrue($session->honor_dibayar);
        $this->assertFalse($session->honor_terutang);
        $this->assertNotNull($session->honor_expense_id);

        $expense = Expense::findOrFail($session->honor_expense_id);
        $this->actingAs($pemilik)->post(route('pemilik.expenses.cancel', $expense), [
            'cancel_reason' => 'Revisi pencatatan',
        ])->assertSessionHas('success');
        $session->refresh();
        $this->assertFalse($session->honor_dibayar);
        $this->assertTrue($session->honor_terutang);

        // RBA-33: with 45 past sessions + upcoming sessions, default agenda shows upcoming sessions properly.
        for ($i = 1; $i <= 45; $i++) {
            ClassSession::create([
                'study_class_id' => $cls->id,
                'tanggal' => now()->subDays($i)->toDateString(),
                'jam_mulai' => '08:00',
                'jam_selesai' => '09:00',
                'mata_pelajaran' => 'Riwayat Lama ' . $i,
                'nama_tentor' => 'Tentor Arsip',
                'ruang_atau_moda' => 'Ruang Arsip',
                'status' => 'selesai',
            ]);
        }

        $res = $this->actingAs($pemilik)->get(route('pemilik.classes.index'));
        $res->assertOk();
        $res->assertDontSee('Riwayat Lama 45');
        $res->assertSee($cls->nama_kelas);
    }
}
