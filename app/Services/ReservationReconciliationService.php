<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\StudyClass;
use App\Support\RbaPeriod;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ReservationReconciliationService
{
    public function __construct(
        private BillingObligationService $obligationService,
        private EmailNotificationService $emailService
    ) {}

    /**
     * Releases approved class reservations whose 24h / first-session deadline has passed
     * ONLY when there is no proof under review or unresolved discrepancy case (RBA-05).
     */
    public function expireStaleReservations(?CarbonInterface $asOf = null): int
    {
        $ref = RbaPeriod::now($asOf);

        $candidates = Enrollment::with(['student.wali', 'program', 'billings'])
            ->where('status', 'disetujui')
            ->whereNotNull('reserved_until')
            ->where('reserved_until', '<', $ref)
            ->get();

        $expiredCount = 0;

        foreach ($candidates as $candidate) {
            $expiredNow = false;
            $cancelledBill = null;

            DB::transaction(function () use ($candidate, $ref, &$expiredNow, &$cancelledBill) {
                $enr = Enrollment::lockForUpdate()
                    ->with(['billings', 'student.wali', 'program'])
                    ->find($candidate->id);

                if (!$enr || $enr->status !== 'disetujui' || !$enr->isReservationExpired($ref)) {
                    return;
                }

                $initialBill = $enr->billings
                    ->where('jenis_tagihan', 'pendaftaran_awal')
                    ->whereNull('cancelled_at')
                    ->first();

                if ($initialBill) {
                    if ($initialBill->isLunas()) {
                        return;
                    }
                    // Keep reservation locked while proof/discrepancy awaits owner inspection.
                    if (in_array($initialBill->payment_process_status, ['bukti_sedang_diperiksa', 'perlu_pemeriksaan_selisih'], true)) {
                        return;
                    }

                    $initialBill->update([
                        'cancelled_at' => $ref,
                        'cancel_reason' => 'Batas waktu reservasi kursi berakhir sebelum pembayaran.',
                        'payment_process_status' => 'dibatalkan',
                        'locked_version' => ((int) $initialBill->locked_version) + 1,
                    ]);
                    $this->obligationService->releaseAllocations($initialBill);
                    $initialBill->paymentAttempts()
                        ->where('method', 'qris_midtrans')
                        ->where('status', 'pending')
                        ->update(['status' => 'expired']);
                    $cancelledBill = $initialBill;
                }

                $enr->update([
                    'status' => 'kedaluwarsa',
                    'alasan_keputusan' => 'Reservasi 24 jam berakhir tanpa pembayaran terkonfirmasi.',
                ]);

                app(EnrollmentEligibilityService::class)->releasePromoAndCredit($enr, null);

                if ($enr->study_class_id) {
                    StudyClass::lockForUpdate()->find($enr->study_class_id)?->syncRemainingQuota();
                }

                AuditLog::record(null, 'reservation_expired', 'Enrollment', $enr->id, "Kedaluwarsa per {$ref->toIso8601String()}");
                $expiredNow = true;
            });

            if ($expiredNow) {
                $expiredCount++;
                $wali = $candidate->student?->wali;
                if ($wali && $cancelledBill) {
                    $this->emailService->send(
                        eventKey: 'reservation_expired',
                        recipientEmail: $wali->email,
                        subject: "Reservasi Kelas Berakhir ({$candidate->kode_pendaftaran})",
                        bodySummary: "Batas waktu pembayaran reservasi {$candidate->program->nama_program} untuk {$candidate->student->nama_siswa} telah berakhir. Kursi telah dilepaskan dan tagihan awal {$cancelledBill->kode_tagihan} ditutup.",
                        actionUrl: route('wali.daftar'),
                        actionLabel: 'Ajukan Jadwal Ulang',
                        recipientUser: $wali,
                        dedupeKey: "resexp:{$candidate->id}"
                    );
                }
            }
        }

        return $expiredCount;
    }
}
