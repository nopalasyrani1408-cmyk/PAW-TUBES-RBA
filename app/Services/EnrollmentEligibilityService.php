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
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class EnrollmentEligibilityService
{
    public function __construct(
        private EmailNotificationService $emailService
    ) {}

    // Checks eligibility in strict FR-11 order: ownership -> unpaid child -> duplicate -> schedule/capacity.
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

            $sessions = $studyClass->sessions()->where('status', '!=', 'dibatalkan')->get();
            if ($sessions->isNotEmpty()) {
                $firstSession = $sessions->first();
                $firstStart = Carbon::parse($firstSession->tanggal->format('Y-m-d') . ' ' . $firstSession->jam_mulai);
                if ($firstStart->isPast() && $sessions->every(fn (ClassSession $s) => Carbon::parse($s->tanggal->format('Y-m-d') . ' ' . $s->jam_selesai)->isPast())) {
                    return ['ok' => false, 'code' => 'past_schedule', 'message' => 'Seluruh sesi pada paket jadwal ini sudah lewat. Pilih jadwal periode berikutnya.'];
                }

                $conflict = $this->findStudentScheduleConflict($student, $sessions, $ignoreEnrollmentId);
                if ($conflict) {
                    return [
                        'ok' => false,
                        'code' => 'schedule_conflict',
                        'message' => "Jadwal bertabrakan pada {$conflict['tanggal']} pukul {$conflict['jam']} WIB dengan kelas {$conflict['existing_class']}. Pilih jadwal pengganti lain.",
                    ];
                }
            }
        }

        return ['ok' => true, 'code' => 'eligible', 'message' => 'Memenuhi syarat pengajuan.'];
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
        ?int $ignoreSessionId = null
    ): ?string {
        $sessions = ClassSession::with('studyClass')
            ->whereDate('tanggal', $tanggal)
            ->whereNotIn('status', ['dibatalkan', 'diganti'])
            ->when($ignoreSessionId, fn ($q) => $q->where('id', '!=', $ignoreSessionId))
            ->get();

        foreach ($sessions as $s) {
            if (!$this->timesOverlap($jamMulai, $jamSelesai, $s->jam_mulai, $s->jam_selesai)) {
                continue;
            }
            if (strtolower(trim($s->nama_tentor)) === strtolower(trim($namaTentor))) {
                return "Bentrok tentor: {$namaTentor} sudah terjadwal di kelas {$s->studyClass->nama_kelas} pada {$tanggal} ({$s->jamRangeWib()}).";
            }
            if ($ruang && strtolower(trim($ruang)) !== 'online' && strtolower(trim($ruang)) !== 'rumah siswa'
                && strtolower(trim((string) $s->ruang_atau_moda)) === strtolower(trim($ruang))) {
                return "Bentrok ruang: {$ruang} sudah dipakai kelas {$s->studyClass->nama_kelas} pada {$tanggal} ({$s->jamRangeWib()}).";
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
        bool $useReferralCredit = false
    ): array {
        $check = $this->checkEligibility($actor, $student, $program, $studyClass, $periodeBulan);
        if (!$check['ok']) {
            return $check;
        }

        $paketBulan = in_array($paketBulan, [1, 3, 6], true) ? $paketBulan : 1;
        $tarif = (int) ($program->tarif ?: ($program->tarif_min ?? 0));
        $biayaModul = $pilihModul ? (int) $program->biaya_modul_opsional : 0;
        $subtotal = ($tarif * $paketBulan) + $biayaModul;

        $diskonTotal = 0;
        $appliedCode = null;
        $appliedPromoModel = null;
        $usedCreditAmount = 0;

        // Bundle discount for multi-month payment options (3 months: 5%, 6 months: 10%).
        if ($paketBulan === 3) {
            $diskonTotal += (int) round(($tarif * 3) * 0.05);
        } elseif ($paketBulan === 6) {
            $diskonTotal += (int) round(($tarif * 6) * 0.10);
        }

        // Optional sibling discount only when explicitly requested and family has >= 2 active children.
        if ($useSiblingDiscount && Student::where('user_id', $student->user_id)->where('status_aktif', true)->count() >= 2) {
            $diskonTotal += 25000;
        }

        $normalizedCode = strtoupper(trim((string) $promoCode));
        if ($normalizedCode !== '') {
            $promo = PromoCode::where('kode', $normalizedCode)->first();
            if ($promo && $promo->isValidFor($subtotal)) {
                $diskonTotal += $promo->calculateDiscount($subtotal);
                $appliedCode = $promo->kode;
                $appliedPromoModel = $promo;
            } else {
                $referrer = User::where('referral_code', $normalizedCode)
                    ->where('id', '!=', $student->user_id)
                    ->first();
                if ($referrer) {
                    $diskonTotal += 25000;
                    $appliedCode = $referrer->referral_code;
                    $waliUser = $student->wali;
                    if ($waliUser && !$waliUser->referred_by_user_id) {
                        $waliUser->update(['referred_by_user_id' => $referrer->id]);
                    }
                }
            }
        }

        $waliUser = $student->wali;
        if ($useReferralCredit && $waliUser && (int) $waliUser->referral_credit > 0) {
            $remaining = max(0, $subtotal - $diskonTotal);
            $usedCreditAmount = min((int) $waliUser->referral_credit, $remaining);
            $diskonTotal += $usedCreditAmount;
        }

        $diskonTotal = min($subtotal, $diskonTotal);

        $enrollment = DB::transaction(function () use (
            $actor,
            $student,
            $program,
            $studyClass,
            $periodeBulan,
            $pilihModul,
            $tarif,
            $biayaModul,
            $catatanWali,
            $jalur,
            $initialStatus,
            $paketBulan,
            $appliedCode,
            $diskonTotal,
            $appliedPromoModel,
            $usedCreditAmount,
            $waliUser
        ) {
            // Re-check open duplicate inside transaction to guard rapid double clicks (U07).
            $existing = Enrollment::lockForUpdate()
                ->where('student_id', $student->id)
                ->where('program_id', $program->id)
                ->where('periode_bulan', $periodeBulan)
                ->whereIn('status', ['draf', 'menunggu_persetujuan', 'menunggu_respons_wali', 'disetujui', 'aktif'])
                ->first();

            if ($existing) {
                return $existing;
            }

            $kode = $this->generateRequestCode($periodeBulan);

            $created = Enrollment::create([
                'kode_pendaftaran' => $kode,
                'student_id' => $student->id,
                'program_id' => $program->id,
                'study_class_id' => $studyClass?->id,
                'initial_study_class_id' => $studyClass?->id,
                'tanggal_daftar' => now()->toDateString(),
                'jalur_pendaftaran' => $jalur,
                'diusulkan_oleh' => $actor->id,
                'periode_bulan' => $periodeBulan,
                'paket_bulan' => $paketBulan,
                'promo_code' => $appliedCode,
                'diskon_disetujui' => $diskonTotal,
                'tarif_disetujui' => $tarif,
                'pilih_modul' => $pilihModul,
                'biaya_modul_disetujui' => $biayaModul,
                'status' => $initialStatus,
                'catatan_wali' => $catatanWali,
            ]);

            if ($appliedPromoModel) {
                $appliedPromoModel->increment('terpakai');
            }
            if ($usedCreditAmount > 0 && $waliUser) {
                $waliUser->decrement('referral_credit', $usedCreditAmount);
            }

            AuditLog::record($actor->id, 'enrollment_submitted', 'Enrollment', $created->id, $jalur);

            return $created;
        });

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

    // Atomic owner approval: locks class row, verifies last seat & eligibility, reserves seat, creates one invoice (FR-06, U09).
    public function approve(User $owner, Enrollment $enrollment, ?int $overrideClassId = null, ?string $note = null): array
    {
        $approvedNow = false;

        $result = DB::transaction(function () use ($owner, $enrollment, $overrideClassId, $note, &$approvedNow) {
            $enr = Enrollment::lockForUpdate()
                ->with(['student.wali', 'program', 'studyClass.sessions'])
                ->findOrFail($enrollment->id);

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

            $targetClassId = $overrideClassId ?: $enr->study_class_id;
            if (!$targetClassId) {
                return ['ok' => false, 'message' => 'Pilih kelas yang tersedia sebelum menyetujui pengajuan.'];
            }

            $lockedClass = StudyClass::lockForUpdate()->with('sessions')->findOrFail($targetClassId);

            // Re-run FR-11 unpaid check & capacity check inside lock to prevent overselling the last seat (U09).
            if ($enr->student->hasActiveUnpaidBilling()) {
                return ['ok' => false, 'message' => "{$enr->student->nama_siswa} masih memiliki tagihan aktif Belum Lunas. Persetujuan ditahan sampai tagihan anak tersebut Lunas."];
            }

            if ((int) $lockedClass->program_id !== (int) $enr->program_id) {
                return ['ok' => false, 'message' => 'Kelas tujuan tidak sesuai dengan program pada pengajuan ini.'];
            }

            if ($lockedClass->availableSeatsCount() <= 0) {
                return ['ok' => false, 'message' => "Kuota kelas {$lockedClass->nama_kelas} sudah habis (0 kursi tersisa). Tawarkan jadwal alternatif kepada wali."];
            }

            $sessions = $lockedClass->sessions->where('status', '!=', 'dibatalkan');
            $firstSessionStart = null;
            if ($sessions->isNotEmpty()) {
                $first = $sessions->first();
                $firstSessionStart = Carbon::parse($first->tanggal->format('Y-m-d') . ' ' . $first->jam_mulai);
                if ($firstSessionStart->isPast() && $sessions->every(fn (ClassSession $s) => Carbon::parse($s->tanggal->format('Y-m-d') . ' ' . $s->jam_selesai)->isPast())) {
                    return ['ok' => false, 'message' => 'Jadwal sesi kelas ini sudah lewat. Tawarkan jadwal baru kepada wali.'];
                }

                $conflict = $this->findStudentScheduleConflict($enr->student, $sessions, $enr->id);
                if ($conflict) {
                    return ['ok' => false, 'message' => "Jadwal siswa bentrok pada {$conflict['tanggal']} ({$conflict['jam']}). Tawarkan alternatif jadwal."];
                }
            }

            $defaultReserveUntil = now()->addHours(24);
            $reservedUntil = ($firstSessionStart && $firstSessionStart->isFuture() && $firstSessionStart->lt($defaultReserveUntil))
                ? $firstSessionStart
                : $defaultReserveUntil;

            $enr->update([
                'study_class_id' => $lockedClass->id,
                'initial_study_class_id' => $enr->initial_study_class_id ?: $lockedClass->id,
                'status' => 'disetujui',
                'alasan_keputusan' => $note ?: 'Kursi tersedia. Persetujuan menahan 1 kursi selama 24 jam atau sebelum sesi pertama.',
                'decided_by' => $owner->id,
                'decided_at' => now(),
                'reserved_until' => $reservedUntil,
                'approval_popup_dismissed_at' => null,
            ]);

            $lockedClass->syncRemainingQuota();

            $periode = $enr->periode_bulan ?: now()->format('Y-m');
            $paketBulan = max(1, (int) ($enr->paket_bulan ?? 1));
            $hargaProgram = (int) ($enr->tarif_disetujui ?: $enr->program->tarif) * $paketBulan;
            $biayaModul = $enr->pilih_modul ? (int) $enr->biaya_modul_disetujui : 0;
            $diskon = min($hargaProgram + $biayaModul, (int) ($enr->diskon_disetujui ?? 0));
            $totalBayar = max(0, $hargaProgram + $biayaModul - $diskon);

            $billing = Billing::create([
                'kode_tagihan' => $this->generateInvoiceCode($periode),
                'student_id' => $enr->student_id,
                'program_id' => $enr->program_id,
                'enrollment_id' => $enr->id,
                'created_by' => $owner->id,
                'periode_bulan' => $periode,
                'jenis_tagihan' => 'pendaftaran_awal',
                'tanggal_terbit' => now()->toDateString(),
                'jatuh_tempo' => $reservedUntil->toDateString(),
                'harga_program' => $hargaProgram,
                'biaya_modul' => $biayaModul,
                'diskon' => $diskon,
                'total_bayar' => $totalBayar,
                'status' => 'belum_lunas',
                'payment_process_status' => 'belum_bayar',
                'catatan' => "Tagihan pendaftaran awal {$lockedClass->nama_kelas}" . ($paketBulan > 1 ? " ({$paketBulan} bulan)" : '') . " ({$enr->kode_pendaftaran}).",
            ]);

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

        if ($approvedNow && $result['ok']) {
            $enr = $result['enrollment'];
            $bill = $result['billing'];
            $wali = $enr->student?->wali;
            if ($wali) {
                $firstSession = $enr->studyClass?->sessions?->first();
                $mulaiText = $firstSession
                    ? $firstSession->tanggal->translatedFormat('l, d F Y') . ' pukul ' . str_replace(':', '.', $firstSession->jam_mulai) . ' WIB'
                    : ($enr->studyClass->hari . ' ' . $enr->studyClass->jadwal_sesi);
                $batasText = $enr->reserved_until ? $enr->reserved_until->translatedFormat('d F Y') . ' pukul ' . $enr->reserved_until->format('H.i') . ' WIB' : '-';
                $nominal = 'Rp ' . number_format($bill->total_bayar, 0, ',', '.');

                $this->emailService->send(
                    eventKey: 'enrollment_approved',
                    recipientEmail: $wali->email,
                    subject: "Kelas {$enr->student->nama_siswa} Disetujui ({$bill->kode_tagihan})",
                    bodySummary: "Kelas {$enr->student->nama_siswa} disetujui. {$enr->studyClass->nama_kelas} mulai {$mulaiText}. Total {$nominal}. Kursi tersedia untuk {$enr->student->nama_siswa} hingga {$batasText}.",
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
        string $note
    ): array {
        if ($enrollment->status !== 'menunggu_persetujuan') {
            return ['ok' => false, 'message' => 'Hanya pengajuan berstatus Menunggu Persetujuan yang dapat diberi tawaran alternatif.'];
        }

        $enrollment->update([
            'offered_study_class_id' => $alternativeClass?->id ?? $enrollment->study_class_id,
            'offered_tarif' => $offeredTarif ?? $enrollment->tarif_disetujui,
            'offered_note' => $note,
            'status' => 'menunggu_respons_wali',
            'decided_by' => $owner->id,
            'decided_at' => now(),
        ]);

        AuditLog::record($owner->id, 'enrollment_alternative_offered', 'Enrollment', $enrollment->id, $note);

        $wali = $enrollment->student?->wali;
        if ($wali) {
            $oldClassName = $enrollment->studyClass->nama_kelas ?? $enrollment->program->nama_program;
            $newClassName = $alternativeClass?->nama_kelas ?? $oldClassName;
            $tarifText = 'Rp ' . number_format((int) ($offeredTarif ?? $enrollment->tarif_disetujui), 0, ',', '.');

            $this->emailService->send(
                eventKey: 'enrollment_alternative',
                recipientEmail: $wali->email,
                subject: "Tawaran Jadwal / Tarif Alternatif ({$enrollment->kode_pendaftaran})",
                bodySummary: "Pemilik menawarkan alternatif untuk {$enrollment->student->nama_siswa}: dari {$oldClassName} menjadi {$newClassName} (Tarif {$tarifText}). Catatan: {$note}. Belum ada tagihan yang terbit.",
                actionUrl: route('wali.daftar'),
                actionLabel: 'Tinjau Tawaran',
                recipientUser: $wali,
                dedupeKey: "alt:{$enrollment->id}:" . now()->format('YmdHi')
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
            $enrollment->update([
                'study_class_id' => $enrollment->offered_study_class_id ?: $enrollment->study_class_id,
                'tarif_disetujui' => $enrollment->offered_tarif ?? $enrollment->tarif_disetujui,
                'status' => 'menunggu_persetujuan',
                'alasan_keputusan' => 'Wali menerima tawaran alternatif; kembali ke antrean Pemilik untuk persetujuan final.',
            ]);

            AuditLog::record($wali->id, 'enrollment_alternative_accepted', 'Enrollment', $enrollment->id);

            $this->emailService->notifyPemilik(
                eventKey: 'enrollment_alternative_accepted',
                subject: "Wali Menerima Tawaran ({$enrollment->kode_pendaftaran})",
                bodySummary: "Wali {$enrollment->student->nama_siswa} menerima tawaran alternatif. Pengajuan kembali ke antrean untuk persetujuan final.",
                actionUrl: route('pemilik.enrollments.index'),
                actionLabel: 'Tinjau Antrean'
            );

            return ['ok' => true, 'message' => 'Tawaran diterima. Pengajuan dikembalikan ke Pemilik untuk persetujuan final (belum ada tagihan).'];
        }

        $enrollment->update([
            'status' => 'dibatalkan',
            'alasan_keputusan' => 'Wali menolak tawaran alternatif tanpa tagihan.',
        ]);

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
            'decided_at' => now(),
        ]);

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
        $lastNumber = Enrollment::where('kode_pendaftaran', 'like', $prefix . '%')
            ->pluck('kode_pendaftaran')
            ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        $next = $lastNumber + 1;
        do {
            $kode = $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $next++;
        } while (Enrollment::where('kode_pendaftaran', $kode)->exists());

        return $kode;
    }

    public function generateInvoiceCode(string $periodeBulan): string
    {
        $prefix = 'INV-' . str_replace('-', '', $periodeBulan) . '-';
        $lastNumber = Billing::where('kode_tagihan', 'like', $prefix . '%')
            ->pluck('kode_tagihan')
            ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        $next = $lastNumber + 1;
        do {
            $kode = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (Billing::where('kode_tagihan', $kode)->exists());

        return $kode;
    }

    private function timesOverlap(string $startA, string $endA, string $startB, string $endB): bool
    {
        return $startA < $endB && $startB < $endA;
    }
}
