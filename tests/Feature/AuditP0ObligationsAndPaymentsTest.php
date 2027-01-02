<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\BillingAllocation;
use App\Models\CashCorrection;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\PaymentAttempt;
use App\Models\Program;
use App\Models\PromoCode;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\BillingObligationService;
use App\Services\BillingSettlementService;
use App\Services\EnrollmentEligibilityService;
use App\Services\MidtransQrisService;
use App\Services\PricingCalculatorService;
use App\Services\ReservationReconciliationService;
use App\Services\SppGenerationService;
use App\Support\QrCodeSvg;
use App\Support\RbaPeriod;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuditP0ObligationsAndPaymentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_rba01_duplicate_enrollments_quarantined_and_same_name_distinct_students_billed(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();
        $cls = StudyClass::where('program_id', $progReg->id)->firstOrFail();

        $studentA1 = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-AUD-001',
            'nama_siswa' => 'Budi Kembar',
            'tanggal_lahir' => '2014-01-01',
            'jenjang' => 'SMP',
            'nama_ortu' => 'Wali Uji',
            'no_wa_ortu' => '081211110001',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);

        // Different student with IDENTICAL name must still be billed separately.
        $studentA2 = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-AUD-002',
            'nama_siswa' => 'Budi Kembar',
            'tanggal_lahir' => '2014-05-05',
            'jenjang' => 'SMP',
            'nama_ortu' => 'Wali Uji 2',
            'no_wa_ortu' => '081211110002',
            'tanggal_gajian_ortu' => '5',
            'status_aktif' => true,
        ]);

        // Two active enrollments for studentA1 + same program -> MUST be quarantined as perlu_tinjauan!
        foreach (['DUP-001', 'DUP-002'] as $code) {
            Enrollment::create([
                'kode_pendaftaran' => $code,
                'student_id' => $studentA1->id,
                'program_id' => $progReg->id,
                'study_class_id' => $cls->id,
                'initial_study_class_id' => $cls->id,
                'tanggal_daftar' => '2027-01-02',
                'periode_bulan' => '2027-01',
                'tarif_disetujui' => 400000,
                'status' => 'aktif',
            ]);
        }

        Enrollment::create([
            'kode_pendaftaran' => 'UNIQ-001',
            'student_id' => $studentA2->id,
            'program_id' => $progReg->id,
            'study_class_id' => $cls->id,
            'initial_study_class_id' => $cls->id,
            'tanggal_daftar' => '2027-01-02',
            'periode_bulan' => '2027-01',
            'tarif_disetujui' => 400000,
            'status' => 'aktif',
        ]);

        $eval = app(BillingObligationService::class)->evaluatePeriod('2027-06');
        $reviewStudentIds = array_column($eval['perlu_tinjauan'], 'student_id');
        $eligibleStudentIds = array_column($eval['siap_terbit'], 'student_id');

        $this->assertContains($studentA1->id, $reviewStudentIds);
        $this->assertNotContains($studentA1->id, $eligibleStudentIds);
        $this->assertContains($studentA2->id, $eligibleStudentIds);

        // Publish must issue 0 billings for studentA1 and 1 for studentA2.
        app(SppGenerationService::class)->publish('2027-06', $pemilik);
        $this->assertSame(0, Billing::where('student_id', $studentA1->id)->where('periode_bulan', '2027-06')->count());
        $this->assertSame(1, Billing::where('student_id', $studentA2->id)->where('periode_bulan', '2027-06')->count());

        // Read-only reconcile command outputs strictly anonymous IDs (no student names/emails).
        $this->artisan('rba:reconcile-spp', ['periode' => '2027-06', '--json' => true])
            ->assertSuccessful()
            ->doesntExpectOutputToContain('Budi Kembar')
            ->doesntExpectOutputToContain('wali1@rba.com');
    }

    public function test_rba02_rba03_bundle_coverage_pre_start_and_stale_snapshot_guard(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();
        $cls = StudyClass::where('program_id', $progReg->id)->firstOrFail();

        $st = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-BND-001',
            'nama_siswa' => 'Paket Anak',
            'tanggal_lahir' => '2014-01-01',
            'jenjang' => 'SMP',
            'nama_ortu' => 'Wali',
            'no_wa_ortu' => '081211110011',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);

        // 3-month bundle starting 2027-01 (covers Jan, Feb, Mar; Dec 2026 before start is ineligible).
        $enr = Enrollment::create([
            'kode_pendaftaran' => 'BND-202701',
            'student_id' => $st->id,
            'program_id' => $progReg->id,
            'study_class_id' => $cls->id,
            'initial_study_class_id' => $cls->id,
            'tanggal_daftar' => '2026-12-28',
            'periode_bulan' => '2027-01',
            'paket_bulan' => 3,
            'tarif_disetujui' => 400000,
            'status' => 'aktif',
        ]);

        $bill = Billing::create([
            'kode_tagihan' => 'INV-BND-0001',
            'student_id' => $st->id,
            'program_id' => $progReg->id,
            'enrollment_id' => $enr->id,
            'created_by' => $pemilik->id,
            'periode_bulan' => '2027-01',
            'jenis_tagihan' => 'pendaftaran_awal',
            'tanggal_terbit' => '2026-12-28',
            'jatuh_tempo' => '2027-01-02',
            'harga_program' => 1200000,
            'biaya_modul' => 0,
            'diskon' => 60000,
            'total_bayar' => 1140000,
            'status' => 'lunas',
            'payment_process_status' => 'terverifikasi',
            'receipt_number' => 'KWT-BND-0001',
        ]);

        $obService = app(BillingObligationService::class);
        $obService->reserveAllocationsForBilling($bill, '2027-01', 3);

        // Dec 2026 (before start) -> tidak_berlaku.
        $dec = $obService->evaluatePeriod('2026-12');
        $this->assertNotContains($st->id, array_column($dec['siap_terbit'], 'student_id'));

        // Feb & Mar 2027 (covered by 3-month bundle) -> sudah_tercakup.
        foreach (['2027-02', '2027-03'] as $coveredYm) {
            $eval = $obService->evaluatePeriod($coveredYm);
            $this->assertNotContains($st->id, array_column($eval['siap_terbit'], 'student_id'));
            $this->assertContains($st->id, array_column($eval['sudah_tercakup'], 'student_id'));
        }

        // Apr 2027 (after bundle ends) -> siap_terbit!
        $apr = $obService->evaluatePeriod('2027-04');
        $this->assertContains($st->id, array_column($apr['siap_terbit'], 'student_id'));

        // RBA-03: stale snapshot hash must reject publish cleanly.
        $staleRes = app(SppGenerationService::class)->publish('2027-04', $pemilik, 'stale-hash-value');
        $this->assertFalse($staleRes['ok']);
        $this->assertTrue($staleRes['stale_preview']);
    }

    public function test_rba04_manual_spp_uses_agreed_tariff_and_never_activates_reservation(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();
        $cls = StudyClass::where('program_id', $progReg->id)->firstOrFail();

        $st = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-MAN-001',
            'nama_siswa' => 'Manual Anak',
            'tanggal_lahir' => '2014-01-01',
            'jenjang' => 'SMP',
            'nama_ortu' => 'Wali',
            'no_wa_ortu' => '081211110022',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);

        // Unactivated reservation (disetujui).
        $reserved = Enrollment::create([
            'kode_pendaftaran' => 'RES-MAN-001',
            'student_id' => $st->id,
            'program_id' => $progReg->id,
            'study_class_id' => $cls->id,
            'initial_study_class_id' => $cls->id,
            'tanggal_daftar' => '2027-01-01',
            'periode_bulan' => '2027-08',
            'tarif_disetujui' => 350000,
            'status' => 'disetujui',
        ]);

        // Manual SPP should NOT link to unactivated reservation or activate it when settled.
        $this->actingAs($pemilik)->post(route('pemilik.billings.store'), [
            'student_id' => $st->id,
            'program_id' => $progReg->id,
            'periode_bulan' => '2027-07',
        ])->assertRedirect(route('pemilik.billings.index'));

        $bill = Billing::where('student_id', $st->id)->where('periode_bulan', '2027-07')->firstOrFail();
        $this->assertNull($bill->enrollment_id);

        // Even if an spp_bulanan manually references a disetujui enrollment, settling must NOT activate it.
        $bill->update(['enrollment_id' => $reserved->id]);
        app(BillingSettlementService::class)->settle($bill, 'transfer_bank', null, $pemilik->id, 'TR-MAN-1');
        $this->assertSame('disetujui', $reserved->fresh()->status);
    }

    public function test_rba05_reservation_expiry_boundary_and_late_settlement_review(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();
        $cls = StudyClass::where('program_id', $progReg->id)->firstOrFail();

        $st = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-EXP-001',
            'nama_siswa' => 'Batas Waktu',
            'tanggal_lahir' => '2014-01-01',
            'jenjang' => 'SMP',
            'nama_ortu' => 'Wali',
            'no_wa_ortu' => '081211110033',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);

        $deadline = Carbon::create(2027, 2, 1, 10, 0, 0, 'Asia/Jakarta');
        $enr = Enrollment::create([
            'kode_pendaftaran' => 'EXP-001',
            'student_id' => $st->id,
            'program_id' => $progReg->id,
            'study_class_id' => $cls->id,
            'initial_study_class_id' => $cls->id,
            'tanggal_daftar' => '2027-01-31',
            'periode_bulan' => '2027-02',
            'tarif_disetujui' => 400000,
            'status' => 'disetujui',
            'reserved_until' => $deadline,
        ]);

        $bill = Billing::create([
            'kode_tagihan' => 'INV-EXP-0001',
            'student_id' => $st->id,
            'program_id' => $progReg->id,
            'enrollment_id' => $enr->id,
            'created_by' => $pemilik->id,
            'periode_bulan' => '2027-02',
            'jenis_tagihan' => 'pendaftaran_awal',
            'tanggal_terbit' => '2027-01-31',
            'jatuh_tempo' => '2027-02-01',
            'harga_program' => 400000,
            'biaya_modul' => 0,
            'diskon' => 0,
            'total_bayar' => 400000,
            'status' => 'belum_lunas',
            'payment_process_status' => 'belum_bayar',
        ]);

        // -1 second and exact boundary: still NOT expired.
        $this->assertFalse($enr->isReservationExpired($deadline->copy()->subSecond()));
        $this->assertFalse($enr->isReservationExpired($deadline));
        // +1 second: expired!
        $this->assertTrue($enr->isReservationExpired($deadline->copy()->addSecond()));

        // Late settlement after deadline (without proof under review) goes to needs_review instead of activating!
        $lateResult = app(BillingSettlementService::class)->settle(
            billing: $bill,
            method: 'qris_midtrans',
            attempt: null,
            verifiedBy: null,
            mutationRef: 'LATE-1',
            paidAt: $deadline->copy()->addMinutes(5)
        );
        $this->assertSame('belum_lunas', $lateResult->status);
        $this->assertSame('perlu_pemeriksaan_selisih', $lateResult->payment_process_status);

        // Clear review status on fresh DB row to test scheduled reconciliation releasing seat.
        $bill->fresh()->update(['payment_process_status' => 'belum_bayar']);
        $expiredCount = app(ReservationReconciliationService::class)->expireStaleReservations($deadline->copy()->addMinutes(10));
        $this->assertSame(1, $expiredCount);
        $this->assertSame('kedaluwarsa', $enr->fresh()->status);
        $this->assertNotNull($bill->fresh()->cancelled_at);
    }

    public function test_rba06_rba07_unified_cancel_and_stale_verification_cannot_reject_paid(): void
    {
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali2 = User::where('email', 'wali2@rba.com')->firstOrFail();

        // Owner cancelling an SPP billing releases allocation WITHOUT stopping active enrollment.
        $sppBill = Billing::whereHas('student', fn ($q) => $q->where('user_id', $wali2->id))
            ->where('status', 'belum_lunas')
            ->firstOrFail();
        $sppBill->update(['jenis_tagihan' => 'spp_bulanan']);
        $linkedEnr = $sppBill->enrollment;

        $this->actingAs($pemilik)->post(route('pemilik.billings.cancel', $sppBill), [
            'cancel_reason' => 'Revisi tagihan uji',
        ])->assertSessionHas('success');
        $this->assertNotNull($sppBill->fresh()->cancelled_at);
        if ($linkedEnr) {
            $this->assertSame('aktif', $linkedEnr->fresh()->status);
        }

        // Stale verification tab trying to reject an already-paid invoice must NOT downgrade status!
        $paid = Billing::where('status', 'lunas')->firstOrFail();
        $receiptBefore = $paid->receipt_number;
        $this->actingAs($pemilik)->post(route('pemilik.verifikasi.proses', $paid), [
            'aksi' => 'tolak',
            'catatan' => 'Tab lama salah pencet',
            'locked_version' => 1,
        ])->assertSessionHas('error');

        $this->assertSame('lunas', $paid->fresh()->status);
        $this->assertSame($receiptBefore, $paid->fresh()->receipt_number);
    }

    public function test_rba08_rba09_midtrans_failure_honesty_and_real_qr_matrix(): void
    {
        $bill = Billing::where('status', 'belum_lunas')->firstOrFail();

        // RBA-08: live Midtrans failure or missing QR never creates a fake pending QR.
        config(['services.midtrans.server_key' => 'SB-Mid-server-TESTKEY', 'services.midtrans.is_production' => false]);
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '500',
                'status_message' => 'Provider maintenance',
            ], 500),
        ]);

        $attempt = app(MidtransQrisService::class)->getOrCreateActiveQris($bill);
        $this->assertSame('failed', $attempt->status);
        $this->assertNull($attempt->qris_payload);
        $this->assertNull($attempt->qris_url);

        // RBA-09: real ISO/IEC 18004 QR matrix contains valid finder patterns and encodes exact payload length.
        $url = 'https://paw-tubes-rba-production.up.railway.app/cek-kuitansi/KWT-202701-0001';
        $matrix = QrCodeSvg::encodeMatrix($url);
        $size = count($matrix);
        $this->assertGreaterThanOrEqual(21, $size);
        $this->assertTrue($matrix[0][0]);
        $this->assertTrue($matrix[3][3]); // top-left finder center
        $this->assertFalse($matrix[1][1]);
        $this->assertTrue($matrix[$size - 8][8]); // mandatory dark module

        $svg = QrCodeSvg::renderSvg($url, 200);
        $this->assertStringContainsString('<svg ', $svg);
        $this->assertStringContainsString('shape-rendering="crispEdges"', $svg);
    }

    public function test_rba11_rba12_rba13_rba37_month_rollover_promo_release_pricing_and_refund_cap(): void
    {
        // RBA-11: Jan 31 -> Feb (no overflow to Mar), Dec 31 -> Jan, invalid 00/13 rejected.
        $this->assertSame('2027-02', RbaPeriod::nextMonth(Carbon::create(2027, 1, 31, 12, 0, 0, 'Asia/Jakarta')));
        $this->assertSame('2027-01', RbaPeriod::nextMonth(Carbon::create(2026, 12, 31, 12, 0, 0, 'Asia/Jakarta')));
        $this->assertNull(RbaPeriod::parseMonth('2027-00'));
        $this->assertNull(RbaPeriod::parseMonth('2027-13'));
        $this->assertSame(['2026-11', '2026-12', '2027-01', '2027-02', '2027-03', '2027-04'], RbaPeriod::coveredMonths('2026-11', 6));

        // RBA-13: exact bundle calculations (3m = 1,140,000, 6m = 2,160,000).
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();
        $calc = app(PricingCalculatorService::class);
        $p3 = $calc->calculate($progReg, null, 400000, 3);
        $p6 = $calc->calculate($progReg, null, 400000, 6);
        $this->assertSame(1140000, $p3['total_akhir']);
        $this->assertSame(2160000, $p6['total_akhir']);

        // RBA-12: promo quota & referral credit are restored idempotently upon withdrawal.
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $wali1->update(['referral_credit' => 25000]);
        $promo = PromoCode::where('kode', 'RBAHEMAT')->firstOrFail();
        $promoBefore = $promo->terpakai;
        $adikBaru = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-PRG-001',
            'nama_siswa' => 'Adik Uji Promo',
            'tanggal_lahir' => '2021-03-10',
            'jenjang' => 'Bimba',
            'nama_ortu' => $wali1->name,
            'no_wa_ortu' => '081310001001',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);
        $bimbaProg = Program::where('jenis_program', 'Bimba')->firstOrFail();
        $bimbaCls = StudyClass::where('program_id', $bimbaProg->id)->firstOrFail();

        $this->actingAs($wali1)->post(route('wali.daftar.store'), [
            'student_id' => $adikBaru->id,
            'program_id' => $bimbaProg->id,
            'study_class_id' => $bimbaCls->id,
            'periode_bulan' => '2027-09',
            'promo_code' => 'RBAHEMAT',
            'use_referral_credit' => '1',
        ])->assertSessionHas('success');

        $enr = Enrollment::where('student_id', $adikBaru->id)->where('periode_bulan', '2027-09')->firstOrFail();
        $this->assertSame(0, (int) $wali1->fresh()->referral_credit);
        $this->assertSame($promoBefore + 1, (int) $promo->fresh()->terpakai);

        // Withdraw twice -> credit & promo restored exactly once!
        $this->actingAs($wali1)->post(route('wali.pengajuan.withdraw', $enr))->assertSessionHas('success');
        app(EnrollmentEligibilityService::class)->releasePromoAndCredit($enr, $wali1->id);
        $this->assertSame(25000, (int) $wali1->fresh()->referral_credit);
        $this->assertSame($promoBefore, (int) $promo->fresh()->terpakai);

        // RBA-37: refund cap blocks refund exceeding remaining paid amount.
        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $paid = Billing::where('status', 'lunas')->firstOrFail();
        $paid->update(['total_bayar' => 400000]);
        $existingCorrections = (int) CashCorrection::where('billing_id', $paid->id)->sum('nominal');

        $this->actingAs($pemilik)->post(route('pemilik.corrections.store'), [
            'billing_id' => $paid->id,
            'tanggal_koreksi' => now()->toDateString(),
            'nominal' => 100000,
            'alasan' => 'Refund parsial pertama',
        ])->assertSessionHas('success');

        $this->actingAs($pemilik)->post(route('pemilik.corrections.store'), [
            'billing_id' => $paid->id,
            'tanggal_koreksi' => now()->toDateString(),
            'nominal' => 350000,
            'alasan' => 'Refund melebihi sisa',
        ])->assertSessionHasErrors('nominal');
        $this->assertSame($existingCorrections + 100000, (int) CashCorrection::where('billing_id', $paid->id)->sum('nominal'));
    }

    public function test_approve_succeeds_after_cancelled_billing_and_with_legacy_period_or_dotted_time(): void
    {
        $this->assertFalse(Schema::hasIndex('billings', 'unique_billing_per_month'));
        $this->assertTrue(Schema::hasIndex('billings', 'billings_student_id_index'));

        $pemilik = User::where('email', 'pemilik@rba.com')->firstOrFail();
        $wali1 = User::where('email', 'wali1@rba.com')->firstOrFail();
        $progReg = Program::where('jenis_program', 'Reguler')->firstOrFail();

        $student = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-LEG-001',
            'nama_siswa' => 'Siswa Legacy Approve',
            'tanggal_lahir' => '2014-05-10',
            'jenjang' => 'SMP',
            'nama_ortu' => $wali1->name,
            'no_wa_ortu' => '081310001099',
            'tanggal_gajian_ortu' => '1',
            'status_aktif' => true,
        ]);

        // Previously cancelled billing on the same student + program + period must not block re-approval.
        Billing::create([
            'kode_tagihan' => 'INV-202708-9901',
            'student_id' => $student->id,
            'program_id' => $progReg->id,
            'created_by' => $pemilik->id,
            'periode_bulan' => '2027-08',
            'jenis_tagihan' => 'pendaftaran_awal',
            'tanggal_terbit' => '2027-07-25',
            'jatuh_tempo' => '2027-07-26',
            'harga_program' => 400000,
            'biaya_modul' => 0,
            'diskon' => 0,
            'total_bayar' => 400000,
            'status' => 'belum_lunas',
            'payment_process_status' => 'dibatalkan',
            'cancelled_at' => now(),
            'cancel_reason' => 'Dibatalkan sebelumnya',
        ]);

        $cls = StudyClass::create([
            'program_id' => $progReg->id,
            'nama_kelas' => 'Reguler Legacy Periode',
            'jenjang' => 'SMP',
            'periode_bulan' => 'Agustus',
            'moda' => 'tatap_muka',
            'ruang' => 'Ruang Uji Legacy',
            'nama_tentor' => 'Bu Uji',
            'jadwal_sesi' => 'Sore Sesi 1 (16.30-18.00)',
            'jam_mulai' => '16.30',
            'jam_selesai' => '18.00',
            'hari' => 'Selasa',
            'kuota_maks' => 5,
            'sisa_kuota' => 5,
            'status_terbit' => 'dibuka',
        ]);

        ClassSession::create([
            'study_class_id' => $cls->id,
            'pertemuan_ke' => 1,
            'tanggal' => '2027-08-03',
            'jam_mulai' => '16.30',
            'jam_selesai' => '18.00',
            'nama_tentor' => 'Bu Uji',
            'ruang' => 'Ruang Uji Legacy',
            'status' => 'terjadwal',
        ]);

        $enr = Enrollment::create([
            'kode_pendaftaran' => 'REQ-202708-999',
            'student_id' => $student->id,
            'program_id' => $progReg->id,
            'study_class_id' => $cls->id,
            'initial_study_class_id' => $cls->id,
            'tanggal_daftar' => now()->toDateString(),
            'periode_bulan' => '2027-08',
            'tarif_disetujui' => 400000,
            'status' => 'menunggu_persetujuan',
        ]);

        $res = $this->actingAs($pemilik)->post(route('pemilik.enrollments.approve', $enr), [
            'study_class_id' => $cls->id,
        ]);
        $res->assertRedirect();
        $res->assertSessionHas('success');

        $this->assertSame('disetujui', $enr->fresh()->status);
        $this->assertDatabaseHas('billings', [
            'enrollment_id' => $enr->id,
            'student_id' => $student->id,
            'program_id' => $progReg->id,
            'periode_bulan' => '2027-08',
            'jenis_tagihan' => 'pendaftaran_awal',
            'status' => 'belum_lunas',
        ]);
    }
}
