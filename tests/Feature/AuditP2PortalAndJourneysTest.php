<?php

namespace Tests\Feature;

use App\Models\Program;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\EmailNotificationService;
use App\Support\RbaPeriod;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuditP2PortalAndJourneysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_rba27_rba29_new_child_auto_selected_and_onboarding_has_no_prefilled_dob(): void
    {
        $wali = User::create([
            'name' => 'Wali Baru',
            'email' => 'walibaru.aud@example.com',
            'no_hp' => '081234567801',
            'password' => bcrypt('password123'),
            'role' => 'wali',
            'email_verified_at' => now(),
            'terms_version' => 'v2.0',
            'terms_accepted_at' => now(),
        ]);

        // RBA-29: onboarding form does NOT prefill 2016-05-10.
        $this->actingAs($wali)->get(route('wali.daftar'))
            ->assertOk()
            ->assertDontSee('2016-05-10')
            ->assertSee('-- Pilih Jenjang Anak --');

        // RBA-27: adding child A then child B auto-selects child B on redirect.
        $this->actingAs($wali)->post(route('wali.profil.child.store'), [
            'nama_siswa' => 'Anak Pertama',
            'tanggal_lahir' => '2015-03-10',
            'jenjang' => 'SD',
            'tanggal_gajian_ortu' => '1',
        ])->assertRedirect();

        $this->actingAs($wali)->post(route('wali.profil.child.store'), [
            'nama_siswa' => 'Anak Kedua Baru',
            'tanggal_lahir' => '2013-07-12',
            'jenjang' => 'SMP',
            'tanggal_gajian_ortu' => '5',
        ])->assertRedirect();

        $childB = Student::where('nama_siswa', 'Anak Kedua Baru')->firstOrFail();
        $this->actingAs($wali)->get(route('wali.daftar'))
            ->assertOk()
            ->assertSee('Mengajukan untuk:')
            ->assertSee('Anak Kedua Baru (SMP)');
        $this->assertSame($childB->id, session('wali_selected_student_id'));
    }

    public function test_rba30_rba31_phone_validation_privacy_modal_and_saved_class_banner(): void
    {
        // RBA-30: punctuation-only phone rejected; +62 normalized cleanly.
        $this->post(route('register.post'), [
            'name' => 'Wali Simbol',
            'email' => 'simbol@example.com',
            'no_hp' => '--------',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'accept_terms' => '1',
        ])->assertSessionHasErrors('no_hp');

        $this->assertSame('081234567890', RbaPeriod::normalizePhone('+62 812-3456-7890'));
        $this->assertFalse(RbaPeriod::isValidPhone('--------'));
        $this->assertFalse(RbaPeriod::isValidPhone('0812abc5678'));

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Kebijakan Privasi RBA');

        // RBA-31: selecting a specific class shows class + period on login & register screens.
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();
        $cls = StudyClass::where('program_id', $progReg->id)->firstOrFail();
        $this->get(route('program.select', [
            'program' => $progReg->id,
            'study_class_id' => $cls->id,
            'periode' => '2027-05',
        ]))->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee($cls->nama_kelas)
            ->assertSee('Mei 2027');

        $this->get(route('register'))
            ->assertOk()
            ->assertSee($cls->nama_kelas)
            ->assertSee('Mei 2027');
    }

    public function test_rba32_rba35_rba36_rba39_rba40_controls_metrics_commands_and_demo_isolation(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();

        // RBA-32: Pemilik update routes are wired inside rendered Blade pages.
        $this->actingAs($pemilik)->get(route('pemilik.programs.index'))
            ->assertOk()
            ->assertSee('Simpan Perubahan');
        $this->actingAs($pemilik)->get(route('pemilik.classes.index'))
            ->assertOk()
            ->assertSee('Simpan Kelas');
        $this->actingAs($pemilik)->get(route('pemilik.students.index'))
            ->assertOk()
            ->assertSee('Simpan Data');

        // RBA-35: Dashboard distinguishes student profiles vs students enrolled in active classes.
        $this->actingAs($pemilik)->get(route('pemilik.dashboard'))
            ->assertOk()
            ->assertSee('Profil Siswa Aktif')
            ->assertSee('di kelas aktif');

        // RBA-36: Scheduler commands run cleanly.
        $this->artisan('rba:send-h5-reminders')->assertSuccessful();
        $this->artisan('rba:reconcile-reservations')->assertSuccessful();

        // RBA-39: Beranda separates Jam Belajar and Layanan WA & renders current year.
        $this->get(route('beranda'))
            ->assertOk()
            ->assertSee('Jam Belajar')
            ->assertSee('Layanan WA')
            ->assertSee((string) now()->year)
            ->assertDontSee('—');

        // RBA-40: demo_mode=true shows demo autofill hints; disabling demo_mode hides them & seeder keeps disabled program disabled.
        $this->post(route('logout'));
        config(['app.demo_mode' => true]);
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Info Akun Uji Demo')
            ->assertSee('value="wali1@rba.com"', false)
            ->assertSee('value="password123"', false);

        config(['app.demo_mode' => false]);
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Info Akun Uji Demo')
            ->assertDontSee('value="password123"', false);

        $bimba = Program::where('jenis_program', 'Bimba')->firstOrFail();
        $bimba->update(['status_aktif' => false]);
        $this->seed(DatabaseSeeder::class);
        $this->assertFalse($bimba->fresh()->status_aktif);
    }

    public function test_estimate_endpoint_returns_server_pricing_and_promo_feedback(): void
    {
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();

        $res = $this->actingAs($wali1)->postJson(route('wali.daftar.estimate'), [
            'program_id' => $progReg->id,
            'paket_bulan' => 3,
            'promo_code' => 'TIDAKADA',
        ]);
        $res->assertOk()
            ->assertJson([
                'harga_dasar' => 1200000,
                'diskon_paket' => 60000,
                'total_akhir' => 1140000,
                'promo_status' => 'invalid',
            ]);
    }

    public function test_smtp_timeout_is_bounded_and_brevo_http_api_delivers_and_handles_failure(): void
    {
        $this->assertSame(8, config('mail.mailers.smtp.timeout'));

        config([
            'services.brevo.api_key' => 'xkeysib-test-key',
            'mail.from.address' => 'admin@gmail.com',
            'mail.from.name' => 'Rumah Belajar Anakku',
        ]);

        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::sequence()
                ->push(['messageId' => '<ok@brevo>'], 201)
                ->push(['message' => 'server error'], 500),
        ]);

        $service = app(EmailNotificationService::class);
        $okLog = $service->send(
            eventKey: 'test_brevo_ok',
            recipientEmail: 'rekan@gmail.com',
            subject: 'Tes Brevo Berhasil',
            bodySummary: 'Isi pesan uji melalui Brevo HTTPS API.'
        );
        $this->assertSame('sent', $okLog->status);

        $failLog = $service->send(
            eventKey: 'test_brevo_fail',
            recipientEmail: 'rekan@gmail.com',
            subject: 'Tes Brevo Gagal',
            bodySummary: 'Isi pesan uji gagal.'
        );
        $this->assertSame('failed', $failLog->status);
        $this->assertStringContainsString('500', (string) $failLog->error_message);
    }

    public function test_google_apps_script_mail_delivers_and_handles_error(): void
    {
        config([
            'services.google_script_mail.url' => 'https://script.google.com/macros/s/TEST/exec',
            'services.google_script_mail.secret' => 'rba-secret-123',
            'mail.from.name' => 'Rumah Belajar Anakku',
        ]);

        Http::fake([
            'https://script.google.com/macros/s/TEST/exec' => Http::sequence()
                ->push(['ok' => true], 200)
                ->push(['ok' => false, 'error' => 'Invalid secret'], 200),
        ]);

        $service = app(EmailNotificationService::class);
        $okLog = $service->send(
            eventKey: 'test_gas_ok',
            recipientEmail: 'rekan@gmail.com',
            subject: 'Tes Google Script Berhasil',
            bodySummary: 'Email uji melalui Google Apps Script.'
        );
        $this->assertSame('sent', $okLog->status);

        $failLog = $service->send(
            eventKey: 'test_gas_fail',
            recipientEmail: 'rekan@gmail.com',
            subject: 'Tes Google Script Gagal',
            bodySummary: 'Email uji gagal.'
        );
        $this->assertSame('failed', $failLog->status);
        $this->assertStringContainsString('Invalid secret', (string) $failLog->error_message);
    }
}
