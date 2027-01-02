<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\PromoCode;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\User;
use App\Support\AtomicCodeGenerator;
use App\Support\RbaPeriod;
use Illuminate\Support\Facades\DB;

class EnrollmentEligibilityService
{
    public function __construct(
        private EmailNotificationService $emailService,
        private PricingCalculatorService $pricingCalculator,
        private BillingObligationService $obligationService
    ) {}

    // Checks eligibility in strict FR-11 order: ownership -> unpaid child -> duplicate -> schedule/capacity (RBA-14, RBA-16).
    public function checkEligibility(
        User $actor,
        Student $student,
        Program $program,
        ?StudyClass $studyClass,
        string $periodeBulan,
        ?int $ignoreEnrollmentId = null
    ): array {
        if ($actor->isWali() && (int) $student->user_id !== (int) $actor->id) {
            return ['ok' => false, 'code' => 'unauthorized', 'message' => 'Akses ditolak. Data anak tidak terhubung dengan akun keluarga Anda.'];
        }

        if (!RbaPeriod::isValidMonth($periodeBulan)) {
            return ['ok' => false, 'code' => 'invalid_period', 'message' => 'Format periode belajar tidak valid (gunakan YYYY-MM).'];
        }

        $unpaid = $student->activeUnpaidBillings()->oldest('jatuh_tempo')->first();
        if ($unpaid) {
            $detailMsg = $unpaid->payment_process_status === 'bukti_sedang_diperiksa'
                ? "Bukti pembayaran tagihan {$unpaid->kode_tagihan} untuk {$student->nama_siswa} sedang diperiksa. Pengajuan program baru terkunci sementara hingga tagihan tersebut Lunas."
                : "{$student->nama_siswa} masih memiliki tagihan aktif Belum Lunas ({$unpaid->kode_tagihan}). Lunasi tagihan tersebut sebelum mengajukan program baru. Saudara dalam akun yang sama tetap dapat mendaftar.";

            return [
                'ok' => false,
                'code' => 'unpaid_billing',
                'billing_id' => $unpaid->id,
                'message' => $detailMsg,
            ];
        }

        $dupQuery = Enrollment::where('student_id', $student->id)
            ->where('program_id', $program->id)
            ->where('periode_bulan', $periodeBulan)
            ->whereIn('status', ['draf', 'menunggu_persetujuan', 'menunggu_respons_wali', 'disetujui', 'aktif']);

        if ($ignoreEnrollmentId) {
            $dupQuery->where('id', '!=', $ignoreEnrollmentId);
        }

        $duplicate = $dupQuery->first();
        if ($duplicate) {
            $msg = $duplicate->status === 'aktif'
                ? "{$student->nama_siswa} sudah aktif di program {$program->nama_program} untuk periode {$periodeBulan}."
                : "Sudah ada pengajuan terbuka ({$duplicate->kode_pendaftaran}) untuk {$student->nama_siswa} pada program dan periode yang sama.";

            return [
                'ok' => false,
                'code' => 'duplicate',
                'enrollment_id' => $duplicate->id,
                'message' => $msg,
            ];
        }

        if ($studyClass) {
            $clsErr = $this->validateClassCandidate($student, $program, $studyClass, $ignoreEnrollmentId);
            if ($clsErr !== null) {
                return $clsErr;
            }
        }

        return ['ok' => true, 'code' => 'eligible', 'message' => 'Memenuhi syarat pengajuan.'];
    }

    public function validateClassCandidate(Student $student, Program $program, StudyClass $studyClass, ?int $ignoreEnrollmentId = null): ?array
    {
        if ((int) $studyClass->program_id !== (int) $program->id) {
            return ['ok' => false, 'code' => 'invalid_class', 'message' => 'Kelas tidak sesuai dengan program yang dipilih.'];
        }

        if ($studyClass->status_terbit !== 'dibuka') {
            return ['ok' => false, 'code' => 'class_closed', 'message' => 'Kelas tersebut belum dibuka atau sudah diarsipkan.'];
        }

        if ($studyClass->jenjang && $studyClass->jenjang !== 'Semua' && $studyClass->jenjang !== $student->jenjang) {
            return ['ok' => false, 'code' => 'jenjang_mismatch', 'message' => "Kelas {$studyClass->nama_kelas} ditujukan untuk jenjang {$studyClass->jenjang}, sedangkan {$student->nama_siswa} berada di jenjang {$student->jenjang}."];
        }

        if ($studyClass->availableSeatsCount() <= 0) {
            return ['ok' => false, 'code' => 'class_full', 'message' => "Kursi untuk kelas {$studyClass->nama_kelas} sudah penuh (0 kursi tersisa). Silakan lihat jadwal lain."];
        }

        // Fixed-schedule classes must have at least one upcoming active session (RBA-14).
        if (!$program->butuh_penawaran && !$studyClass->hasBookableSessions()) {
            return ['ok' => false, 'code' => 'no_bookable_sessions', 'message' => "Kelas {$studyClass->nama_kelas} belum memiliki tanggal sesi mendatang yang terjadwal. Pilih kelas lain atau hubungi RBA."];
        }

        $sessions = $studyClass->sessions()->upcomingActive()->get();
        if ($sessions->isNotEmpty()) {
            $conflict = $this->findStudentScheduleConflict($student, $sessions, $ignoreEnrollmentId);
            if ($conflict) {
                return [
                    'ok' => false,
                    'code' => 'schedule_conflict',
                    'message' => "Jadwal bertabrakan pada {$conflict['tanggal']} pukul {$conflict['jam']} dengan kelas {$conflict['existing_class']}. Pilih jadwal pengganti lain.",
                ];
            }
        }

        return null;
    }

    public function findStudentScheduleConflict(Student $student, $candidateSessions, ?int $ignoreEnrollmentId = null): ?array
    {
        $existingClassIds = Enrollment::where('student_id', $student->id)
            ->whereIn('status', ['disetujui', 'aktif'])
            ->when($ignoreEnrollmentId, fn ($q) => $q->where('id', '!=', $ignoreEnrollmentId))
            ->whereNotNull('study_class_id')
            ->pluck('study_class_id')
            ->unique();

        if ($existingClassIds->isEmpty()) {
            return null;
        }

        $existingSessions = ClassSession::with('studyClass')
            ->whereIn('study_class_id', $existingClassIds)
            ->whereNotIn('status', ['dibatalkan', 'diganti'])
            ->get();

        foreach ($candidateSessions as $cand) {
            foreach ($existingSessions as $ex) {
                if ($cand->tanggal->format('Y-m-d') !== $ex->tanggal->format('Y-m-d')) {
                    continue;
                }
                if ($this->timesOverlap($cand->jam_mulai, $cand->jam_selesai, $ex->jam_mulai, $ex->jam_selesai)) {
                    return [
                        'tanggal' => $cand->tanggal->translatedFormat('l, d M Y'),
                        'jam' => $cand->jamRangeWib(),
                        'existing_class' => $ex->studyClass->nama_kelas ?? 'Kelas aktif',
                    ];
                }
            }
        }

        return null;
    }

    public function hasRoomOrTentorConflict(
        string $tanggal,
        string $jamMulai,
        string $jamSelesai,
        string $namaTentor,
        ?string $ruang,
        ?int $ignoreSessionId = null,
        ?string $moda = null
    ): ?string {
        $sessions = ClassSession::with('studyClass')
            ->whereDate('tanggal', $tanggal)
            ->whereNotIn('status', ['dibatalkan', 'diganti'])
            ->when($ignoreSessionId, fn ($q) => $q->where('id', '!=', $ignoreSessionId))
            ->get();

        $isVirtualOrVisit = $moda === 'online'
            || $moda === 'home_visit'
            || $this->isVirtualOrVisitRoom($ruang);

        foreach ($sessions as $s) {
            if (!$this->timesOverlap($jamMulai, $jamSelesai, $s->jam_mulai, $s->jam_selesai)) {
                continue;
            }
            if (strtolower(trim($s->nama_tentor)) === strtolower(trim($namaTentor))) {
                return "Bentrok tentor: {$namaTentor} sudah terjadwal di kelas {$s->studyClass->nama_kelas} pada {$tanggal} ({$s->jamRangeWib()}).";
            }

            $existingVirtual = ($s->studyClass?->moda === 'online' || $s->studyClass?->moda === 'home_visit')
                || $this->isVirtualOrVisitRoom($s->ruang_atau_moda);

            if (!$isVirtualOrVisit && !$existingVirtual && $ruang
                && strtolower(trim((string) $s->ruang_atau_moda)) === strtolower(trim($ruang))) {
                return "Bentrok ruang: {$ruang} sudah dipakai kelas {$s->studyClass->nama_kelas} pada {$tanggal} ({$s->jamRangeWib()}).";
            }
        }

        return null;
    }

    public function hasClassStudentConflict(
        StudyClass $class,
        string $tanggal,
        string $jamMulai,
        string $jamSelesai,
        ?int $ignoreSessionId = null
    ): ?string {
        $activeEnrollments = Enrollment::with('student')
            ->where('study_class_id', $class->id)
            ->whereIn('status', ['aktif', 'disetujui'])
            ->get();

        if ($activeEnrollments->isEmpty()) {
            return null;
        }

        foreach ($activeEnrollments as $enr) {
            $student = $enr->student;
            if (!$student) {
                continue;
            }
            $otherClassIds = Enrollment::where('student_id', $student->id)
                ->where('study_class_id', '!=', $class->id)
                ->whereIn('status', ['aktif', 'disetujui'])
                ->whereNotNull('study_class_id')
                ->pluck('study_class_id')
                ->unique();

            if ($otherClassIds->isEmpty()) {
                continue;
            }

            $otherSessions = ClassSession::with('studyClass')
                ->whereIn('study_class_id', $otherClassIds)
                ->whereDate('tanggal', $tanggal)
                ->whereNotIn('status', ['dibatalkan', 'diganti'])
                ->when($ignoreSessionId, fn ($q) => $q->where('id', '!=', $ignoreSessionId))
                ->get();

            foreach ($otherSessions as $os) {
                if ($this->timesOverlap($jamMulai, $jamSelesai, $os->jam_mulai, $os->jam_selesai)) {
                    return "Bentrok jadwal siswa: {$student->nama_siswa} sudah memiliki kelas {$os->studyClass->nama_kelas} pada {$tanggal} ({$os->jamRangeWib()}).";
                }
            }
        }

        return null;
    }

    public function submitRequest(
        User $actor,
        Student $student,
        Program $program,
        ?StudyClass $studyClass,
        string $periodeBulan,
        bool $pilihModul = false,
        ?string $catatanWali = null,
        string $jalur = 'mandiri',
        string $initialStatus = 'menunggu_persetujuan',
        int $paketBulan = 1,
        ?string $promoCode = null,
        bool $useSiblingDiscount = false,
        bool $useReferralCredit = false,
        ?int $jumlahKunjungan = null
    ): array {
        $check = $this->checkEligibility($actor, $student, $program, $studyClass, $periodeBulan);
        if (!$check['ok']) {
            return $check;
        }

        $duplicateHit = false;
        $enrollment = DB::transaction(function () use (
            $actor,
            $student,
            $program,
            $studyClass,
            $periodeBulan,
            $pilihModul,
            $catatanWali,
            $jalur,
            $initialStatus,
            $paketBulan,
            $promoCode,
            $useSiblingDiscount,
            $useReferralCredit,
            $jumlahKunjungan,
            &$duplicateHit
        ) {
            // Re-check open duplicate inside transaction to guard rapid double clicks (U07).
            $existing = Enrollment::lockForUpdate()
                ->where('student_id', $student->id)
                ->where('program_id', $program->id)
                ->where('periode_bulan', $periodeBulan)
                ->whereIn('status', ['draf', 'menunggu_persetujuan', 'menunggu_respons_wali', 'disetujui', 'aktif'])
                ->first();

            if ($existing) {
                $duplicateHit = true;
                return $existing;
            }

            // Lock family user row so two siblings cannot spend the same referral credit simultaneously (RBA-12).
            $lockedWali = $student->user_id ? User::lockForUpdate()->find($student->user_id) : null;

            $pricing = $this->pricingCalculator->calculate(
                program: $program,
                wali: $lockedWali,
                customTarif: null,
                paketBulan: $paketBulan,
                jumlahKunjungan: $jumlahKunjungan,
                pilihModul: $pilihModul,
                promoCode: $promoCode,
                useSiblingDiscount: $useSiblingDiscount,
                useReferralCredit: $useReferralCredit
            );

            $promoModel = $pricing['promo_model'];
            $lockedPromoId = null;
            if ($promoModel) {
                $lockedPromo = PromoCode::lockForUpdate()->find($promoModel->id);
                if ($lockedPromo && ($lockedPromo->kuota === null || $lockedPromo->terpakai < $lockedPromo->kuota)) {
                    $lockedPromo->increment('terpakai');
                    $lockedPromoId = $lockedPromo->id;
                } else {
                    // Promo quota exhausted inside race condition; recompute without promo.
                    $pricing = $this->pricingCalculator->calculate(
                        program: $program,
                        wali: $lockedWali,
                        customTarif: null,
                        paketBulan: $paketBulan,
                        jumlahKunjungan: $jumlahKunjungan,
                        pilihModul: $pilihModul,
                        promoCode: null,
                        useSiblingDiscount: $useSiblingDiscount,
                        useReferralCredit: $useReferralCredit
                    );
                }
            }

            if ($pricing['referrer_user'] && $lockedWali && !$lockedWali->referred_by_user_id) {
                $lockedWali->update(['referred_by_user_id' => $pricing['referrer_user']->id]);
            }

            if ($pricing['referral_credit_used'] > 0 && $lockedWali) {
                $lockedWali->decrement('referral_credit', $pricing['referral_credit_used']);
            }

            $kode = $this->generateRequestCode($periodeBulan);

            $created = Enrollment::create([
                'kode_pendaftaran' => $kode,
                'student_id' => $student->id,
                'program_id' => $program->id,
                'study_class_id' => $studyClass?->id,
                'initial_study_class_id' => $studyClass?->id,
                'tanggal_daftar' => RbaPeriod::now()->toDateString(),
                'jalur_pendaftaran' => $jalur,
                'diusulkan_oleh' => $actor->id,
                'periode_bulan' => $periodeBulan,
                'paket_bulan' => $pricing['paket_bulan'],
                'jumlah_kunjungan' => $pricing['jumlah_kunjungan'],
                'promo_code' => $pricing['applied_code'],
                'promo_code_id' => $lockedPromoId,
                'diskon_disetujui' => $pricing['diskon_total'],
                'diskon_paket' => $pricing['diskon_paket'],
                'diskon_saudara' => $pricing['diskon_saudara'],
                'diskon_promo' => $pricing['diskon_promo'],
                'referral_credit_used' => $pricing['referral_credit_used'],
                'tarif_disetujui' => $pricing['tarif_satuan'],
                'pilih_modul' => $pilihModul,
                'biaya_modul_disetujui' => $pricing['biaya_modul'],
                'status' => $initialStatus,
                'catatan_wali' => $catatanWali,
                'offer_version' => 1,
            ]);

            AuditLog::record($actor->id, 'enrollment_submitted', 'Enrollment', $created->id, $jalur);

            return $created;
        });

        if ($duplicateHit) {
            return [
                'ok' => false,
                'code' => 'duplicate',
                'enrollment_id' => $enrollment->id,
                'message' => "Sudah ada pengajuan terbuka ({$enrollment->kode_pendaftaran}) untuk {$student->nama_siswa} pada program dan periode yang sama.",
            ];
        }

        if ($enrollment->status === 'menunggu_persetujuan') {
            $classLabel = $studyClass?->nama_kelas ?? 'Penawaran / Jadwal Konfirmasi Pemilik';
            $wali = $student->wali;
            if ($wali) {
                $this->emailService->send(
                    eventKey: 'enrollment_submitted',
                    recipientEmail: $wali->email,
                    subject: "Pengajuan Kelas Diterima ({$enrollment->kode_pendaftaran})",
                    bodySummary: "Pengajuan kelas {$classLabel} ({$program->nama_program}, periode {$periodeBulan}) untuk {$student->nama_siswa} telah dikirim dan sedang menunggu persetujuan Pemilik. Belum ada tagihan yang diterbitkan.",
                    actionUrl: route('wali.daftar'),
                    actionLabel: 'Lihat Pengajuan',
                    recipientUser: $wali,
                    dedupeKey: "submitted:wali:{$enrollment->id}"
                );
            }

            $this->emailService->notifyPemilik(
                eventKey: 'enrollment_submitted_owner',
                subject: "Pengajuan Kelas Baru {$enrollment->kode_pendaftaran} ({$student->nama_siswa})",
                bodySummary: "Jalur: {$jalur}. Anak: {$student->nama_siswa} ({$student->jenjang}). Kelas: {$classLabel}. Periode: {$periodeBulan}. Tinjau kursi dan jadwalkan keputusan di Antrean Pengajuan.",
                actionUrl: route('pemilik.enrollments.index'),
                actionLabel: 'Tinjau Pengajuan',
                dedupeSuffix: "enr:{$enrollment->id}"
            );
        }

        return [
            'ok' => true,
            'code' => 'submitted',
            'enrollment' => $enrollment->fresh(['student', 'program', 'studyClass']),
            'message' => "Pengajuan {$enrollment->kode_pendaftaran} berhasil dikirim. Menunggu persetujuan Pemilik RBA (belum ada tagihan).",
        ];
    }

    // Idempotently restores reserved promo quota and family referral credit when a request ends without payment (RBA-12).
    public function releasePromoAndCredit(Enrollment $enrollment, ?int $actorId = null): void
    {
        DB::transaction(function () use ($enrollment, $actorId) {
            $locked = Enrollment::lockForUpdate()->with('student')->find($enrollment->id);
            if (!$locked || $locked->promo_released_at !== null) {
                return;
            }

            $changed = false;
            if ($locked->promo_code_id) {
                $promo = PromoCode::lockForUpdate()->find($locked->promo_code_id);
                if ($promo && $promo->terpakai > 0) {
                    $promo->decrement('terpakai');
                    $changed = true;
                }
            }

            if ((int) $locked->referral_credit_used > 0 && $locked->student?->user_id) {
                $wali = User::lockForUpdate()->find($locked->student->user_id);
                if ($wali) {
                    $wali->increment('referral_credit', (int) $locked->referral_credit_used);
                    $changed = true;
                }
            }

            $locked->update(['promo_released_at' => now()]);

            if ($changed) {
                AuditLog::record($actorId, 'promo_credit_released', 'Enrollment', $locked->id, 'Pengembalian kuota promo/saldo referral karena pengajuan ditutup tanpa pembayaran.');
            }
        });
    }

    // Atomic owner approval: locks class row, verifies last seat, bookable sessions, Home Visit offer acceptance, reserves allocations (RBA-03..05, 14, 16..17).
    public function approve(User $owner, Enrollment $enrollment, ?int $overrideClassId = null, ?string $note = null): array
    {
        $approvedNow = false;

        try {
            $result = DB::transaction(function () use ($owner, $enrollment, $overrideClassId, $note, &$approvedNow) {
                $enr = Enrollment::lockForUpdate()
                    ->with(['student.wali', 'program', 'studyClass.sessions'])
                    ->findOrFail($enrollment->id);

                if (!$enr->student || !$enr->program) {
                    return ['ok' => false, 'message' => 'Data siswa atau program pada pengajuan ini sudah tidak tersedia.'];
                }

                // Idempotent re-click returns existing approval & invoice without creating duplicates.
                if (in_array($enr->status, ['disetujui', 'aktif'], true)) {
                    $existingBill = $enr->billings()->where('jenis_tagihan', 'pendaftaran_awal')->whereNull('cancelled_at')->first();
                    return [
                        'ok' => true,
                        'enrollment' => $enr,
                        'billing' => $existingBill,
                        'message' => "Pengajuan {$enr->kode_pendaftaran} sudah disetujui sebelumnya.",
                    ];
                }

            if ($enr->status !== 'menunggu_persetujuan') {
                return ['ok' => false, 'message' => "Pengajuan berstatus {$enr->statusLabel()} tidak dapat disetujui langsung."];
            }

            // Home Visit requires an explicit offer accepted by Wali before billing (RBA-17).
            if ($enr->program->butuh_penawaran && $enr->offer_accepted_version === null) {
                return ['ok' => false, 'message' => 'Program Home Visit wajib melalui Tawarkan Alternatif (tarif & jumlah kunjungan final) dan disetujui Wali terlebih dahulu.'];
            }

            $targetClassId = $overrideClassId ?: $enr->study_class_id;
            if (!$targetClassId) {
                return ['ok' => false, 'message' => 'Pilih kelas yang tersedia sebelum menyetujui pengajuan.'];
            }

            $lockedClass = StudyClass::lockForUpdate()->with('sessions')->findOrFail($targetClassId);

            // Prevent silently changing period/class on approve without Wali agreeing via alternative offer (RBA-16).
            if ($overrideClassId && $enr->study_class_id && (int) $overrideClassId !== (int) $enr->study_class_id) {
                if ($lockedClass->periode_bulan && $enr->periode_bulan && $lockedClass->periode_bulan !== $enr->periode_bulan) {
                    return ['ok' => false, 'message' => "Kelas {$lockedClass->nama_kelas} berada di periode {$lockedClass->periode_bulan}, berbeda dengan pengajuan ({$enr->periode_bulan}). Gunakan Tawarkan Alternatif agar Wali menyetujui bulan baru."];
                }
            }

            // Re-run FR-11 unpaid check & full class validation inside lock.
            if ($enr->student->hasActiveUnpaidBilling()) {
                return ['ok' => false, 'message' => "{$enr->student->nama_siswa} masih memiliki tagihan aktif Belum Lunas. Persetujuan ditahan sampai tagihan anak tersebut Lunas."];
            }

            $clsErr = $this->validateClassCandidate($enr->student, $enr->program, $lockedClass, $enr->id);
            if ($clsErr !== null) {
                return $clsErr;
            }

            $sessions = $lockedClass->sessions()->upcomingActive()->get();
            $firstSessionStart = null;
            if ($sessions->isNotEmpty()) {
                $first = $sessions->first();
                $normalizedTime = str_replace('.', ':', trim((string) $first->jam_mulai));
                try {
                    $firstSessionStart = \Carbon\Carbon::parse($first->tanggal->format('Y-m-d') . ' ' . $normalizedTime, RbaPeriod::TIMEZONE);
                } catch (\Throwable) {
                    $firstSessionStart = null;
                }
            }

            $periode = RbaPeriod::isValidMonth($enr->periode_bulan)
                ? $enr->periode_bulan
                : (RbaPeriod::isValidMonth($lockedClass->periode_bulan) ? $lockedClass->periode_bulan : RbaPeriod::nextMonth());

            $covered = $enr->program->satuan_tarif === 'per_pertemuan'
                ? []
                : RbaPeriod::coveredMonths($periode, max(1, (int) ($enr->paket_bulan ?? 1)));

            foreach ($covered as $ym) {
                $conflictAlloc = $this->obligationService->isMonthCovered($enr->student_id, $enr->program_id, $ym);
                if ($conflictAlloc !== null) {
                    return ['ok' => false, 'message' => $conflictAlloc['reason']];
                }
            }

            $defaultReserveUntil = RbaPeriod::now()->addHours(24);
            $reservedUntil = ($firstSessionStart && $firstSessionStart->isFuture() && $firstSessionStart->lt($defaultReserveUntil))
                ? $firstSessionStart
                : $defaultReserveUntil;

            // Compute final invoice from stored approved terms (explicit null vs 0 check, RBA-13 & RBA-17).
            $unitTarif = $enr->tarif_disetujui !== null
                ? (int) $enr->tarif_disetujui
                : (int) ($enr->program->tarif !== null ? $enr->program->tarif : 0);
            $isPerSession = $enr->program->satuan_tarif === 'per_pertemuan';
            $paketBulan = $isPerSession ? 1 : max(1, (int) ($enr->paket_bulan ?? 1));
            $qty = $isPerSession ? max(1, (int) ($enr->jumlah_kunjungan ?? $enr->program->jumlah_pertemuan ?? 4)) : $paketBulan;
            $hargaProgram = $unitTarif * $qty;
            $biayaModul = $enr->pilih_modul ? (int) $enr->biaya_modul_disetujui : 0;
            $diskon = min($hargaProgram + $biayaModul, (int) ($enr->diskon_disetujui ?? 0));
            $totalBayar = max(0, $hargaProgram + $biayaModul - $diskon);

            $enr->update([
                'study_class_id' => $lockedClass->id,
                'initial_study_class_id' => $enr->initial_study_class_id ?: $lockedClass->id,
                'periode_bulan' => $periode,
                'tarif_disetujui' => $unitTarif,
                'status' => 'disetujui',
                'alasan_keputusan' => $note ?: 'Kursi tersedia. Persetujuan menahan 1 kursi selama 24 jam atau sebelum sesi pertama.',
                'decided_by' => $owner->id,
                'decided_at' => RbaPeriod::now(),
                'reserved_until' => $reservedUntil,
                'approval_popup_dismissed_at' => null,
            ]);

            $lockedClass->syncRemainingQuota();

            $catatanLabel = $isPerSession
                ? "Tagihan paket Home Visit {$qty} kunjungan ({$enr->kode_pendaftaran})."
                : "Tagihan pendaftaran awal {$lockedClass->nama_kelas}" . ($paketBulan > 1 ? " ({$paketBulan} bulan)" : '') . " ({$enr->kode_pendaftaran}).";

            $billing = Billing::create([
                'kode_tagihan' => $this->generateInvoiceCode($periode),
                'student_id' => $enr->student_id,
                'program_id' => $enr->program_id,
                'enrollment_id' => $enr->id,
                'created_by' => $owner->id,
                'periode_bulan' => $periode,
                'jenis_tagihan' => 'pendaftaran_awal',
                'tanggal_terbit' => RbaPeriod::now()->toDateString(),
                'jatuh_tempo' => $reservedUntil->toDateString(),
                'harga_program' => $hargaProgram,
                'biaya_modul' => $biayaModul,
                'diskon' => $diskon,
                'total_bayar' => $totalBayar,
                'status' => 'belum_lunas',
                'payment_process_status' => 'belum_bayar',
                'catatan' => $catatanLabel,
            ]);

            if (!$isPerSession) {
                $this->obligationService->reserveAllocationsForBilling($billing, $periode, $paketBulan);
            }

            AuditLog::record($owner->id, 'enrollment_approved', 'Enrollment', $enr->id, $note, null, [
                'study_class_id' => $lockedClass->id,
                'billing_id' => $billing->id,
                'reserved_until' => $reservedUntil->toIso8601String(),
            ]);

            $approvedNow = true;

            return [
                'ok' => true,
                'enrollment' => $enr->fresh(['student.wali', 'program', 'studyClass.sessions']),
                'billing' => $billing,
                'message' => "Pengajuan {$enr->kode_pendaftaran} disetujui. 1 kursi ditahan, tagihan {$billing->kode_tagihan} diterbitkan, dan email pemberitahuan Bayar Sekarang telah dikirim ke wali.",
            ];
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            \Illuminate\Support\Facades\Log::warning('Unique constraint conflict during enrollment approval', [
                'enrollment_id' => $enrollment->id,
                'owner_id' => $owner->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'message' => 'Tagihan untuk siswa, program, dan periode ini sudah tercatat di sistem. Periksa menu Tagihan sebelum menyetujui ulang.',
            ];
        }

        if ($approvedNow && $result['ok']) {
            $enr = $result['enrollment'];
            $bill = $result['billing'];
            $wali = $enr->student?->wali;
            if ($wali) {
                $firstSession = $enr->studyClass?->sessions()->upcomingActive()->first();
                $mulaiText = $firstSession
                    ? $firstSession->tanggal->translatedFormat('l, d F Y') . ' pukul ' . str_replace(':', '.', $firstSession->jam_mulai) . ' WIB'
                    : (($enr->studyClass?->hari ?? '-') . ' ' . ($enr->studyClass?->jadwal_sesi ?? '-'));
                $batasText = $enr->reserved_until ? $enr->reserved_until->translatedFormat('d F Y') . ' pukul ' . $enr->reserved_until->format('H.i') . ' WIB' : '-';
                $nominal = 'Rp ' . number_format($bill->total_bayar, 0, ',', '.');
                $kelasNama = $enr->studyClass?->nama_kelas ?? $enr->program?->nama_program ?? 'Kelas RBA';

                $this->emailService->send(
                    eventKey: 'enrollment_approved',
                    recipientEmail: $wali->email,
                    subject: "Kelas {$enr->student->nama_siswa} Disetujui ({$bill->kode_tagihan})",
                    bodySummary: "Kelas {$enr->student->nama_siswa} disetujui. {$kelasNama} mulai {$mulaiText}. Total {$nominal}. Kursi tersedia untuk {$enr->student->nama_siswa} hingga {$batasText}.",
                    actionUrl: route('wali.tagihan.qris', $bill),
                    actionLabel: 'Bayar Sekarang',
                    recipientUser: $wali,
                    dedupeKey: "approved:{$enr->id}"
                );
            }
        }

        return $result;
    }

    public function offerAlternative(
        User $owner,
        Enrollment $enrollment,
        ?StudyClass $alternativeClass,
        ?int $offeredTarif,
        string $note,
        ?string $offeredPeriode = null,
        ?int $jumlahKunjungan = null
    ): array {
        if ($enrollment->status !== 'menunggu_persetujuan') {
            return ['ok' => false, 'message' => 'Hanya pengajuan berstatus Menunggu Persetujuan yang dapat diberi tawaran alternatif.'];
        }

        if ($alternativeClass) {
            $clsErr = $this->validateClassCandidate($enrollment->student, $enrollment->program, $alternativeClass, $enrollment->id);
            if ($clsErr !== null) {
                return $clsErr;
            }
        }

        $targetPeriode = ($offeredPeriode && RbaPeriod::isValidMonth($offeredPeriode))
            ? $offeredPeriode
            : ($alternativeClass?->periode_bulan && RbaPeriod::isValidMonth($alternativeClass->periode_bulan)
                ? $alternativeClass->periode_bulan
                : $enrollment->periode_bulan);

        $nextVersion = ((int) ($enrollment->offer_version ?? 1)) + 1;
        $finalTarif = $offeredTarif !== null ? $offeredTarif : $enrollment->tarif_disetujui;
        $finalVisits = $enrollment->program->satuan_tarif === 'per_pertemuan'
            ? max(1, (int) ($jumlahKunjungan ?? $enrollment->jumlah_kunjungan ?? $enrollment->program->jumlah_pertemuan ?? 4))
            : $enrollment->jumlah_kunjungan;

        $enrollment->update([
            'offered_study_class_id' => $alternativeClass?->id ?? $enrollment->study_class_id,
            'offered_tarif' => $finalTarif,
            'offered_periode_bulan' => $targetPeriode,
            'offered_note' => $note,
            'jumlah_kunjungan' => $finalVisits,
            'offer_version' => $nextVersion,
            'status' => 'menunggu_respons_wali',
            'decided_by' => $owner->id,
            'decided_at' => RbaPeriod::now(),
        ]);

        AuditLog::record($owner->id, 'enrollment_alternative_offered', 'Enrollment', $enrollment->id, $note, null, [
            'offer_version' => $nextVersion,
            'offered_study_class_id' => $alternativeClass?->id ?? $enrollment->study_class_id,
            'offered_periode_bulan' => $targetPeriode,
            'offered_tarif' => $finalTarif,
            'jumlah_kunjungan' => $finalVisits,
        ]);

        $wali = $enrollment->student?->wali;
        if ($wali) {
            $oldClassName = $enrollment->studyClass->nama_kelas ?? $enrollment->program->nama_program;
            $newClassName = $alternativeClass?->nama_kelas ?? $oldClassName;
            $tarifText = 'Rp ' . number_format((int) $finalTarif, 0, ',', '.');
            $visitText = $finalVisits ? " ({$finalVisits} kunjungan)" : '';

            $this->emailService->send(
                eventKey: 'enrollment_alternative',
                recipientEmail: $wali->email,
                subject: "Tawaran Jadwal / Tarif Alternatif ({$enrollment->kode_pendaftaran})",
                bodySummary: "Pemilik menawarkan alternatif untuk {$enrollment->student->nama_siswa}: dari {$oldClassName} menjadi {$newClassName} periode {$targetPeriode} (Tarif {$tarifText}{$visitText}). Catatan: {$note}. Belum ada tagihan yang terbit.",
                actionUrl: route('wali.daftar'),
                actionLabel: 'Tinjau Tawaran',
                recipientUser: $wali,
                dedupeKey: "alt:{$enrollment->id}:v{$nextVersion}"
            );
        }

        return ['ok' => true, 'message' => "Tawaran alternatif untuk {$enrollment->kode_pendaftaran} telah dikirim ke Wali Murid."];
    }

    public function respondAlternative(User $wali, Enrollment $enrollment, bool $accept): array
    {
        if ((int) $enrollment->student->user_id !== (int) $wali->id) {
            return ['ok' => false, 'message' => 'Akses ditolak.'];
        }

        if ($enrollment->status !== 'menunggu_respons_wali') {
            return ['ok' => false, 'message' => 'Tidak ada tawaran alternatif aktif untuk pengajuan ini.'];
        }

        if ($accept) {
            $targetClassId = $enrollment->offered_study_class_id ?: $enrollment->study_class_id;
            $targetClass = $targetClassId ? StudyClass::with('sessions')->find($targetClassId) : null;
            $targetPeriode = ($enrollment->offered_periode_bulan && RbaPeriod::isValidMonth($enrollment->offered_periode_bulan))
                ? $enrollment->offered_periode_bulan
                : ($targetClass?->periode_bulan ?: $enrollment->periode_bulan);

            $check = $this->checkEligibility($wali, $enrollment->student, $enrollment->program, $targetClass, $targetPeriode, $enrollment->id);
            if (!$check['ok']) {
                return $check;
            }

            // Recompute discounts cleanly against the newly agreed tariff & visits (RBA-13, RBA-16).
            $newTarif = $enrollment->offered_tarif !== null
                ? (int) $enrollment->offered_tarif
                : (int) ($enrollment->tarif_disetujui ?? $enrollment->program->tarif);

            $pricing = $this->pricingCalculator->calculate(
                program: $enrollment->program,
                wali: $wali,
                customTarif: $newTarif,
                paketBulan: (int) ($enrollment->paket_bulan ?? 1),
                jumlahKunjungan: $enrollment->jumlah_kunjungan,
                pilihModul: (bool) $enrollment->pilih_modul,
                promoCode: $enrollment->promo_code,
                useSiblingDiscount: (int) $enrollment->diskon_saudara > 0,
                useReferralCredit: (int) $enrollment->referral_credit_used > 0,
                overrideCreditCap: (int) $enrollment->referral_credit_used
            );

            $enrollment->update([
                'study_class_id' => $targetClass?->id,
                'periode_bulan' => $targetPeriode,
                'tarif_disetujui' => $newTarif,
                'diskon_paket' => $pricing['diskon_paket'],
                'diskon_saudara' => $pricing['diskon_saudara'],
                'diskon_promo' => $pricing['diskon_promo'],
                'diskon_disetujui' => $pricing['diskon_total'],
                'offer_accepted_version' => (int) ($enrollment->offer_version ?? 1),
                'status' => 'menunggu_persetujuan',
                'alasan_keputusan' => 'Wali menerima tawaran alternatif; kembali ke antrean Pemilik untuk persetujuan final.',
            ]);

            AuditLog::record($wali->id, 'enrollment_alternative_accepted', 'Enrollment', $enrollment->id);

            $this->emailService->notifyPemilik(
                eventKey: 'enrollment_alternative_accepted',
                subject: "Wali Menerima Tawaran ({$enrollment->kode_pendaftaran})",
                bodySummary: "Wali {$enrollment->student->nama_siswa} menerima tawaran alternatif ({$targetPeriode}). Pengajuan kembali ke antrean untuk persetujuan final.",
                actionUrl: route('pemilik.enrollments.index'),
                actionLabel: 'Tinjau Antrean'
            );

            return ['ok' => true, 'message' => 'Tawaran diterima. Pengajuan dikembalikan ke Pemilik untuk persetujuan final (belum ada tagihan).'];
        }

        $enrollment->update([
            'status' => 'dibatalkan',
            'alasan_keputusan' => 'Wali menolak tawaran alternatif tanpa tagihan.',
        ]);

        $this->releasePromoAndCredit($enrollment, $wali->id);
        AuditLog::record($wali->id, 'enrollment_alternative_rejected', 'Enrollment', $enrollment->id);

        return ['ok' => true, 'message' => 'Tawaran ditolak dan pengajuan ditutup tanpa tagihan.'];
    }

    public function reject(User $owner, Enrollment $enrollment, string $reason): array
    {
        if (!in_array($enrollment->status, ['menunggu_persetujuan', 'menunggu_respons_wali'], true)) {
            return ['ok' => false, 'message' => 'Pengajuan ini tidak berada di antrean persetujuan.'];
        }

        $enrollment->update([
            'status' => 'ditolak',
            'alasan_keputusan' => $reason,
            'decided_by' => $owner->id,
            'decided_at' => RbaPeriod::now(),
        ]);

        $this->releasePromoAndCredit($enrollment, $owner->id);
        AuditLog::record($owner->id, 'enrollment_rejected', 'Enrollment', $enrollment->id, $reason);

        $wali = $enrollment->student?->wali;
        if ($wali) {
            $this->emailService->send(
                eventKey: 'enrollment_rejected',
                recipientEmail: $wali->email,
                subject: "Pengajuan Kelas Ditolak ({$enrollment->kode_pendaftaran})",
                bodySummary: "Pengajuan {$enrollment->program->nama_program} untuk {$enrollment->student->nama_siswa} ditolak. Alasan: {$reason}. Tidak ada tagihan yang diterbitkan.",
                actionUrl: route('wali.daftar'),
                actionLabel: 'Pilih Kelas Lain',
                recipientUser: $wali,
                dedupeKey: "rejected:{$enrollment->id}"
            );
        }

        return ['ok' => true, 'message' => "Pengajuan {$enrollment->kode_pendaftaran} ditolak dan email pemberitahuan telah dikirim."];
    }

    public function generateRequestCode(string $periodeBulan): string
    {
        $prefix = 'REQ-' . str_replace('-', '', $periodeBulan) . '-';
        return AtomicCodeGenerator::next($prefix, 3, 'enrollments', 'kode_pendaftaran');
    }

    public function generateInvoiceCode(string $periodeBulan): string
    {
        $prefix = 'INV-' . str_replace('-', '', $periodeBulan) . '-';
        return AtomicCodeGenerator::next($prefix, 4, 'billings', 'kode_tagihan');
    }

    private function isVirtualOrVisitRoom(?string $ruang): bool
    {
        $r = strtolower(trim((string) $ruang));
        return $r === ''
            || str_contains($r, 'online')
            || str_contains($r, 'meet')
            || str_contains($r, 'zoom')
            || str_contains($r, 'daring')
            || str_contains($r, 'rumah siswa');
    }

    private function timesOverlap(string $startA, string $endA, string $startB, string $endB): bool
    {
        return $startA < $endB && $startB < $endA;
    }
}
