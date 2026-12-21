<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RbaFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_public_pages_and_whatsapp_logo_render_cleanly(): void
    {
        $response = $this->get(route('beranda'));
        $response->assertOk();
        $response->assertSee('Rumah Belajar Anakku');
        $response->assertSee('viewBox="0 0 32 32"', false);
        $response->assertSee('https://wa.me/6281234567890?text=', false);

        $loginResponse = $this->get(route('login'));
        $loginResponse->assertOk();
        $loginResponse->assertSee('Masuk sebagai');
        $loginResponse->assertSee('Wali Murid');
        $loginResponse->assertSee('Pemilik');
        $loginResponse->assertDontSee('Staf Admin');
    }

    public function test_login_succeeds_for_matching_role_and_normalizes_email(): void
    {
        $response = $this->post(route('login.post'), [
            'email' => '  WALI1@RBA.COM  ',
            'password' => 'password123',
            'role' => 'wali',
        ]);

        $response->assertRedirect(route('wali.dashboard'));
        $this->assertAuthenticated();
        $this->post(route('logout'))->assertRedirect(route('beranda'));
        $this->assertGuest();

        $pemilikRes = $this->post(route('login.post'), [
            'email' => 'pemilik@rba.com',
            'password' => 'password123',
            'role' => 'pemilik',
        ]);

        $pemilikRes->assertRedirect(route('pemilik.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_login_rejects_role_mismatch_and_wrong_password(): void
    {
        $mismatch = $this->from(route('login'))->post(route('login.post'), [
            'email' => 'wali1@rba.com',
            'password' => 'password123',
            'role' => 'pemilik',
        ]);

        $mismatch->assertRedirect(route('login'));
        $mismatch->assertSessionHasErrors('email');
        $this->assertGuest();

        $wrongPass = $this->from(route('login'))->post(route('login.post'), [
            'email' => 'wali1@rba.com',
            'password' => 'salah',
            'role' => 'wali',
        ]);

        $wrongPass->assertRedirect(route('login'));
        $wrongPass->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_role_middleware_enforces_two_roles_strictly(): void
    {
        $wali = User::where('email', 'wali1@rba.com')->firstOrFail();
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();

        $this->actingAs($wali)->get(route('pemilik.dashboard'))->assertForbidden();
        $this->actingAs($pemilik)->get(route('wali.dashboard'))->assertForbidden();
    }

    public function test_all_portal_pages_render_without_errors(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $pemilikRoutes = [
            'pemilik.dashboard',
            'pemilik.students.index',
            'pemilik.programs.index',
            'pemilik.classes.index',
            'pemilik.enrollments.index',
            'pemilik.billings.index',
            'pemilik.billings.create',
            'pemilik.verifikasi',
            'pemilik.reports.index',
            'pemilik.reports.csv',
            'pemilik.reports.pdf',
            'pemilik.users.index',
        ];

        foreach ($pemilikRoutes as $name) {
            $this->actingAs($pemilik)->get(route($name))->assertOk();
        }

        $wali = User::where('email', 'wali1@rba.com')->firstOrFail();
        foreach (['wali.dashboard', 'wali.daftar', 'wali.tagihan'] as $name) {
            $this->actingAs($wali)->get(route($name))->assertOk();
        }
    }

    public function test_study_class_destroy_deletes_empty_class_and_protects_assigned_class(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $program = Program::firstOrFail();

        $emptyClass = StudyClass::create([
            'program_id' => $program->id,
            'nama_kelas' => 'Kelas Uji Kosong',
            'nama_tentor' => 'Tentor Uji',
            'jadwal_sesi' => 'Fleksibel',
            'hari' => 'Sabtu',
            'kuota_maks' => 5,
            'sisa_kuota' => 5,
        ]);

        $this->actingAs($pemilik)
            ->delete(route('pemilik.classes.destroy', $emptyClass))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('study_classes', ['id' => $emptyClass->id]);

        $usedClass = StudyClass::whereHas('enrollments')->firstOrFail();
        $this->actingAs($pemilik)
            ->delete(route('pemilik.classes.destroy', $usedClass))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('study_classes', ['id' => $usedClass->id]);
    }

    public function test_student_delete_restores_class_quota_and_avoids_nis_collision(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $class = StudyClass::where('sisa_kuota', '>', 0)->firstOrFail();
        $quotaBefore = $class->sisa_kuota;

        $student = Student::create([
            'nis' => 'RBA-' . date('Y') . '-006',
            'nama_siswa' => 'Siswa Sementara',
            'jenjang' => 'SD',
            'nama_ortu' => 'Ortu Uji',
            'no_wa_ortu' => '081200009999',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);

        Enrollment::create([
            'kode_pendaftaran' => 'REG-202612-099',
            'student_id' => $student->id,
            'program_id' => $class->program_id,
            'study_class_id' => $class->id,
            'tanggal_daftar' => now()->toDateString(),
            'status' => 'aktif',
        ]);
        $class->decrement('sisa_kuota');

        $this->actingAs($pemilik)
            ->delete(route('pemilik.students.destroy', $student))
            ->assertSessionHas('success');

        $this->assertSame($quotaBefore, $class->fresh()->sisa_kuota);

        // Creating a new student after deleting one earlier must not collide with existing NIS.
        $this->actingAs($pemilik)->post(route('pemilik.students.store'), [
            'nama_siswa' => 'Siswa Baru Unik',
            'jenjang' => 'SMP',
            'nama_ortu' => 'Ortu Baru',
            'no_wa_ortu' => '081200008888',
            'tanggal_gajian_ortu' => '25',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('students', ['nama_siswa' => 'Siswa Baru Unik']);
    }

    public function test_enrollment_assign_enforces_program_match_and_full_same_class(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $enrollment = Enrollment::whereNotNull('study_class_id')->firstOrFail();
        $assignedClass = $enrollment->studyClass;
        $otherProgramClass = StudyClass::where('program_id', '!=', $enrollment->program_id)->firstOrFail();

        $this->actingAs($pemilik)
            ->post(route('pemilik.enrollments.assign', $enrollment), ['study_class_id' => $otherProgramClass->id])
            ->assertSessionHas('error');

        $assignedClass->update(['sisa_kuota' => 0]);
        $this->actingAs($pemilik)
            ->post(route('pemilik.enrollments.assign', $enrollment), ['study_class_id' => $assignedClass->id])
            ->assertSessionHas('success');
    }

    public function test_user_creation_auth_works_and_creator_deletion_is_guarded(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();

        $this->actingAs($pemilik)->post(route('pemilik.users.store'), [
            'name' => 'Wali Baru',
            'email' => 'walibaru@rba.com',
            'password' => 'rahasia123',
            'role' => 'wali',
        ])->assertSessionHas('success');

        $this->post(route('logout'));

        $this->post(route('login.post'), [
            'email' => 'walibaru@rba.com',
            'password' => 'rahasia123',
            'role' => 'wali',
        ])->assertRedirect(route('wali.dashboard'));

        $this->post(route('logout'));

        $secondPemilik = User::create([
            'name' => 'Pemilik Kedua',
            'email' => 'pemilik2@rba.com',
            'password' => 'password123',
            'role' => 'pemilik',
        ]);

        // Deleting the original pemilik who created billings must be rejected cleanly instead of throwing FK 500.
        $this->actingAs($secondPemilik)
            ->delete(route('pemilik.users.destroy', $pemilik))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $pemilik->id]);
    }

    public function test_payment_upload_verification_and_report_totals_stay_consistent(): void
    {
        Storage::fake('public');

        $wali = User::where('email', 'wali1@rba.com')->firstOrFail();
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();

        $lunasBilling = Billing::where('status', 'lunas')->firstOrFail();
        $unpaidBilling = Billing::where('status', 'belum_lunas')
            ->whereHas('student', fn ($q) => $q->where('user_id', $wali->id))
            ->firstOrFail();

        $this->actingAs($wali)->post(route('wali.tagihan.upload', $lunasBilling), [
            'bukti_transfer' => UploadedFile::fake()->image('lunas.jpg'),
        ])->assertSessionHas('error');

        $this->actingAs($wali)->post(route('wali.tagihan.upload', $unpaidBilling), [
            'bukti_transfer' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHas('success');

        $unpaidBilling->refresh();
        $this->assertSame('menunggu_verifikasi', $unpaidBilling->status);
        Storage::disk('public')->assertExists($unpaidBilling->bukti_transfer);

        $report = $this->actingAs($pemilik)->get(route('pemilik.reports.index'));
        $report->assertOk();
        $this->assertSame(
            $report->viewData('totalSemua'),
            $report->viewData('totalLunas') + $report->viewData('totalBelumLunas')
        );

        $this->actingAs($pemilik)->post(route('pemilik.verifikasi.proses', $unpaidBilling), [
            'aksi' => 'terima',
            'catatan' => '   ',
        ])->assertSessionHas('success');

        $unpaidBilling->refresh();
        $this->assertSame('lunas', $unpaidBilling->status);
        $this->assertSame('Pembayaran telah diverifikasi dan diterima oleh pemilik.', $unpaidBilling->catatan);
    }

    public function test_wali_registration_page_renders_and_login_shows_register_link(): void
    {
        $login = $this->get(route('login'));
        $login->assertOk();
        $login->assertSee('Belum punya akun Wali Murid?');
        $login->assertSee(route('register'));

        $register = $this->get(route('register'));
        $register->assertOk();
        $register->assertSee('Khusus Wali Murid');
        $register->assertSee('Daftar sebagai Wali Murid');
    }

    public function test_wali_can_register_and_cannot_escalate_role_to_pemilik(): void
    {
        $response = $this->post(route('register.post'), [
            'name'                  => '  Ibu Siti Aminah  ',
            'email'                 => '  IBU.SITI@EMAIL.COM  ',
            'no_hp'                 => '081234567891',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'role'                  => 'pemilik',
        ]);

        $response->assertRedirect(route('wali.dashboard'));
        $this->assertAuthenticated();

        $user = User::where('email', 'ibu.siti@email.com')->firstOrFail();
        $this->assertSame('Ibu Siti Aminah', $user->name);
        $this->assertSame('wali', $user->role);

        $this->get(route('register'))->assertRedirect(route('wali.dashboard'));

        $this->post(route('logout'))->assertRedirect(route('beranda'));
        $this->post(route('login.post'), [
            'email'    => 'ibu.siti@email.com',
            'password' => 'rahasia123',
            'role'     => 'wali',
        ])->assertRedirect(route('wali.dashboard'));
    }

    public function test_wali_registration_validates_duplicate_email_and_password_confirmation(): void
    {
        $dup = $this->from(route('register'))->post(route('register.post'), [
            'name'                  => 'Duplikat',
            'email'                 => 'wali1@rba.com',
            'no_hp'                 => '081200001111',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);

        $dup->assertRedirect(route('register'));
        $dup->assertSessionHasErrors('email');
        $this->assertGuest();

        $mismatch = $this->from(route('register'))->post(route('register.post'), [
            'name'                  => 'Salah Konfirmasi',
            'email'                 => 'baru@rba.com',
            'no_hp'                 => '081200002222',
            'password'              => 'rahasia123',
            'password_confirmation' => 'berbeda123',
        ]);

        $mismatch->assertRedirect(route('register'));
        $mismatch->assertSessionHasErrors('password');
        $this->assertGuest();
    }
}
