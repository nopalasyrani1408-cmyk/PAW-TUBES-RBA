<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\Expense;
use App\Models\PaymentAttempt;
use App\Models\StudyClass;
use App\Models\User;
use App\Support\AtomicCodeGenerator;
use App\Support\RbaPeriod;
use Illuminate\Support\Facades\DB;

class BillingSettlementService
{
    public function __construct(
        private EmailNotificationService $emailService,
        private BillingObligationService $obligationService
    ) {}

    // Atomic settlement ensures one paid receipt, one income record, and strict reservation/activation rules (RBA-04, RBA-05, RBA-37).
    public function settle(
        Billing $billing,
        string $method,
        ?PaymentAttempt $attempt = null,
        ?int $verifiedBy = null,
        ?string $mutationRef = null,
        ?string $note = null,
        ?\Carbon\CarbonInterface $paidAt = null
    ): Billing {
        $settledNow = false;
        $reviewReason = null;

        $locked = DB::transaction(function () use (
            $billing,
            $method,
            $attempt,
            $verifiedBy,
            $mutationRef,
            $note,
            $paidAt,
            &$settledNow,
            &$reviewReason
        ) {
            $bill = Billing::lockForUpdate()->with(['student.wali', 'program', 'enrollment'])->findOrFail($billing->id);

            // Idempotent guard: never create a second receipt or downgrade an already-paid invoice.
            if ($bill->isLunas()) {
                return $bill;
            }

            $timestamp = $paidAt ? RbaPeriod::now($paidAt) : RbaPeriod::now();

            // Late settlement after cancellation must be flagged for owner review instead of auto-activating.
            if ($bill->isCancelled()) {
                $reviewReason = 'Dana diterima setelah tagihan dibatalkan.';
                $this->flagAttemptAndBillingForReview($bill, $attempt, $verifiedBy, $reviewReason);
                return $bill->fresh(['student.wali', 'program', 'enrollment.studyClass']);
            }

            // For initial registration invoices, verify reservation expiry & capacity inside the transaction (RBA-05).
            if ($bill->jenis_tagihan === 'pendaftaran_awal' && $bill->enrollment) {
                $enr = $bill->enrollment()->lockForUpdate()->first();
                if ($enr && in_array($enr->status, ['kedaluwarsa', 'dibatalkan', 'ditolak'], true)) {
                    $reviewReason = "Dana diterima setelah pendaftaran berstatus {$enr->statusLabel()}.";
                    $this->flagAttemptAndBillingForReview($bill, $attempt, $verifiedBy, $reviewReason);
                    return $bill->fresh(['student.wali', 'program', 'enrollment.studyClass']);
                }

                $underProofInspection = $bill->payment_process_status === 'bukti_sedang_diperiksa';
                if ($enr && $enr->isReservationExpired($timestamp) && !$underProofInspection) {
                    $reviewReason = 'Dana diterima melewati batas reservasi 24 jam (' . $enr->reserved_until?->format('d/m/Y H.i') . ' WIB).';
                    $this->flagAttemptAndBillingForReview($bill, $attempt, $verifiedBy, $reviewReason);
                    return $bill->fresh(['student.wali', 'program', 'enrollment.studyClass']);
                }

                if ($enr && $enr->study_class_id && !in_array($enr->status, ['aktif', 'disetujui'], true)) {
                    $cls = StudyClass::lockForUpdate()->find($enr->study_class_id);
                    if ($cls && $cls->availableSeatsCount() <= 0) {
                        $reviewReason = "Kursi kelas {$cls->nama_kelas} sudah penuh saat dana diterima.";
                        $this->flagAttemptAndBillingForReview($bill, $attempt, $verifiedBy, $reviewReason);
                        return $bill->fresh(['student.wali', 'program', 'enrollment.studyClass']);
                    }
                }
            }

            $receiptPrefix = 'KWT-' . (RbaPeriod::isValidMonth($bill->periode_bulan) ? str_replace('-', '', $bill->periode_bulan) : $timestamp->format('Ym')) . '-';
            $receiptNumber = AtomicCodeGenerator::next($receiptPrefix, 4, 'billings', 'receipt_number');

            $bill->update([
                'status' => 'lunas',
                'payment_process_status' => 'terverifikasi',
                'locked_version' => ((int) $bill->locked_version) + 1,
                'payment_method' => $method,
                'receipt_number' => $receiptNumber,
                'tanggal_bayar' => $timestamp->toDateString(),
                'paid_at' => $timestamp,
                'verified_by' => $verifiedBy,
                'bank_mutation_ref' => $mutationRef ?? $bill->bank_mutation_ref,
                'rejection_reason' => null,
                'catatan' => $note ?: $bill->catatan,
            ]);

            $this->obligationService->markAllocationsPaid($bill);

            if ($attempt) {
                $attempt->update([
                    'status' => 'settlement',
                    'verified_by' => $verifiedBy,
                    'mutation_ref' => $mutationRef ?? $attempt->mutation_ref,
                    'settled_at' => $timestamp,
                ]);

                if ($attempt->provider_fee > 0 && !Expense::where('payment_attempt_id', $attempt->id)->exists()) {
                    $creatorId = $verifiedBy ?? $bill->created_by;
                    Expense::create([
                        'tanggal_bayar' => $timestamp->toDateString(),
                        'kategori' => 'biaya_pembayaran',
                        'nominal' => $attempt->provider_fee,
                        'uraian' => "Estimasi biaya layanan QRIS Midtrans ({$attempt->order_id})",
                        'payment_attempt_id' => $attempt->id,
                        'is_estimated_fee' => true,
                        'created_by' => $creatorId,
                    ]);
                }
            }

            // Strictly only initial registration payments may activate an enrollment reservation (RBA-04).
            if ($bill->jenis_tagihan === 'pendaftaran_awal' && $bill->enrollment) {
                $enr = $bill->enrollment()->lockForUpdate()->first();
                if ($enr) {
                    $updates = [];
                    if ($enr->status === 'disetujui') {
                        $updates['status'] = 'aktif';
                    }
                    if ($enr->first_paid_at === null) {
                        $updates['first_paid_at'] = $timestamp;
                    }
                    if ($updates !== []) {
                        $enr->update($updates);
                    }
                    if ($enr->study_class_id) {
                        StudyClass::lockForUpdate()->find($enr->study_class_id)?->syncRemainingQuota();
                    }
                }
            }

            // Grant one-time referral credit to the inviting parent upon first paid initial invoice.
            $payerWali = $bill->student?->wali;
            if ($bill->jenis_tagihan === 'pendaftaran_awal' && $payerWali && $payerWali->referred_by_user_id) {
                $alreadyRewarded = AuditLog::where('action', 'referral_reward_granted')
                    ->where('object_type', 'User')
                    ->where('object_id', $payerWali->id)
                    ->exists();
                if (!$alreadyRewarded) {
                    $referrer = User::lockForUpdate()->find($payerWali->referred_by_user_id);
                    if ($referrer && $referrer->id !== $payerWali->id) {
                        $referrer->increment('referral_credit', 25000);
                        AuditLog::record(
                            $verifiedBy,
                            'referral_reward_granted',
                            'User',
                            $payerWali->id,
                            "Bonus referral Rp 25.000 untuk {$referrer->email} dari pelunasan {$bill->kode_tagihan}"
                        );
                    }
                }
            }

            AuditLog::record(
                $verifiedBy,
                'billing_settled',
                'Billing',
                $bill->id,
                $note ?: "Pelunasan via {$method}",
                ['status' => 'belum_lunas'],
                ['status' => 'lunas', 'receipt_number' => $receiptNumber, 'method' => $method]
            );

            $settledNow = true;

            return $bill->fresh(['student.wali', 'program', 'enrollment.studyClass']);
        });

        if ($reviewReason !== null) {
            $this->emailService->notifyPemilik(
                eventKey: 'payment_needs_review',
                subject: "Perlu Pemeriksaan Dana {$locked->kode_tagihan}",
                bodySummary: "{$reviewReason} Siswa: {$locked->student?->nama_siswa}. Sistem tidak mengaktifkan kelas atau menggandakan pendapatan secara otomatis.",
                actionUrl: route('pemilik.verifikasi', ['process' => 'perlu_pemeriksaan_selisih']),
                actionLabel: 'Periksa Transaksi',
                dedupeSuffix: "late:{$locked->id}:" . ($attempt?->id ?? 'manual')
            );
        }

        if ($settledNow) {
            $wali = $locked->student?->wali;
            $methodLabel = $method === 'qris_midtrans' ? 'QRIS Midtrans' : 'Transfer Bank';
            $nominal = 'Rp ' . number_format($locked->total_bayar, 0, ',', '.');
            $summary = "Pembayaran tagihan {$locked->kode_tagihan} untuk {$locked->student->nama_siswa} ({$locked->program->nama_program}, periode {$locked->periode_bulan}) sebesar {$nominal} telah terkonfirmasi Lunas melalui {$methodLabel}.\nNomor Kuitansi: {$locked->receipt_number}.";

            if ($wali) {
                $this->emailService->send(
                    eventKey: 'payment_settled',
                    recipientEmail: $wali->email,
                    subject: "Kuitansi Pembayaran Lunas {$locked->receipt_number}",
                    bodySummary: $summary,
                    actionUrl: route('wali.tagihan.receipt', $locked),
                    actionLabel: 'Unduh Kuitansi',
                    recipientUser: $wali,
                    dedupeKey: "settled:wali:{$locked->id}"
                );
            }

            $this->emailService->notifyPemilik(
                eventKey: 'payment_settled_owner',
                subject: "Pembayaran Lunas {$locked->kode_tagihan} ({$locked->student->nama_siswa})",
                bodySummary: $summary,
                actionUrl: route('pemilik.billings.index'),
                actionLabel: 'Buka Tagihan & Keuangan',
                dedupeSuffix: "billing:{$locked->id}"
            );
        }

        return $locked;
    }

    /**
     * Unified billing cancellation used by BOTH Wali and Pemilik portals (RBA-06, RBA-12).
     * Initial registration cancels the enrollment, releases seat + promo/credit + allocations.
     * Monthly SPP cancellation only closes that billing & its allocation without stopping the active class.
     */
    public function cancelBilling(Billing $billing, int $actorId, string $reason, bool $isOwner = false): array
    {
        $result = DB::transaction(function () use ($billing, $actorId, $reason, $isOwner) {
            $bill = Billing::lockForUpdate()->with(['enrollment', 'student.wali', 'program'])->findOrFail($billing->id);

            if ($bill->isLunas()) {
                return ['ok' => false, 'message' => 'Tagihan sudah Lunas dan tidak dapat dibatalkan. Gunakan fitur Koreksi / Pengembalian Dana di Laporan Keuangan.'];
            }

            if ($bill->isCancelled()) {
                return ['ok' => true, 'message' => 'Tagihan ini sudah dibatalkan sebelumnya.', 'billing' => $bill];
            }

            if ($bill->jenis_tagihan !== 'pendaftaran_awal' && !$isOwner) {
                return ['ok' => false, 'message' => 'Hanya tagihan pendaftaran awal yang bisa Anda batalkan sendiri. Untuk tagihan lain, hubungi RBA.'];
            }

            if (in_array($bill->payment_process_status, ['bukti_sedang_diperiksa', 'perlu_pemeriksaan_selisih'], true)) {
                return ['ok' => false, 'message' => 'Pendaftaran belum bisa dibatalkan selama pembayaran diperiksa. Tunggu hasil pemeriksaan.'];
            }

            $activeQris = $bill->paymentAttempts()
                ->where('method', 'qris_midtrans')
                ->where('status', 'pending')
                ->where('expires_at', '>', now())
                ->exists();

            if ($activeQris) {
                return ['ok' => false, 'message' => 'Pembayaran QRIS masih berjalan. Klik Periksa Status terlebih dahulu sebelum membatalkan.'];
            }

            $bill->update([
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'cancelled_by' => $actorId,
                'payment_process_status' => 'dibatalkan',
                'locked_version' => ((int) $bill->locked_version) + 1,
            ]);

            $this->obligationService->releaseAllocations($bill);

            if ($bill->jenis_tagihan === 'pendaftaran_awal' && $bill->enrollment) {
                $enr = $bill->enrollment()->lockForUpdate()->first();
                if ($enr && in_array($enr->status, ['disetujui', 'menunggu_persetujuan', 'menunggu_respons_wali', 'draf'], true)) {
                    $enr->update([
                        'status' => 'dibatalkan',
                        'alasan_keputusan' => $reason,
                    ]);
                    app(EnrollmentEligibilityService::class)->releasePromoAndCredit($enr, $actorId);
                    if ($enr->study_class_id) {
                        StudyClass::lockForUpdate()->find($enr->study_class_id)?->syncRemainingQuota();
                    }
                }

                AuditLog::record($actorId, 'registration_cancelled', 'Billing', $bill->id, $reason);

                return [
                    'ok' => true,
                    'is_initial' => true,
                    'message' => 'Pendaftaran awal sudah dibatalkan. Tempat di kelas kini tersedia untuk siswa lain.',
                    'billing' => $bill->fresh(['student.wali', 'program']),
                ];
            }

            AuditLog::record($actorId, 'billing_cancelled', 'Billing', $bill->id, $reason);

            return [
                'ok' => true,
                'is_initial' => false,
                'message' => "Tagihan SPP {$bill->kode_tagihan} diarsipkan sebagai dibatalkan tanpa menghentikan kepesertaan kelas aktif.",
                'billing' => $bill->fresh(['student.wali', 'program']),
            ];
        });

        if ($result['ok'] && !empty($result['is_initial']) && isset($result['billing'])) {
            $bill = $result['billing'];
            $wali = $bill->student?->wali;
            if ($wali) {
                $this->emailService->send(
                    eventKey: 'registration_cancelled',
                    recipientEmail: $wali->email,
                    subject: "Pendaftaran Dibatalkan ({$bill->kode_tagihan})",
                    bodySummary: "Pendaftaran {$bill->program->nama_program} untuk {$bill->student->nama_siswa} telah dibatalkan. Alasan: {$reason}. Kursi yang sebelumnya ditahan sudah dilepaskan.",
                    actionUrl: route('wali.daftar'),
                    actionLabel: 'Pilih Kelas Lain',
                    recipientUser: $wali,
                    dedupeKey: "cancel:{$bill->id}"
                );
            }
        }

        return $result;
    }

    public function cancelInitialRegistration(Billing $billing, int $actorId, string $reason): array
    {
        return $this->cancelBilling($billing, $actorId, $reason, isOwner: false);
    }

    private function flagAttemptAndBillingForReview(Billing $bill, ?PaymentAttempt $attempt, ?int $verifiedBy, string $reason): void
    {
        if ($attempt) {
            $attempt->update([
                'status' => 'needs_review',
                'is_late_or_duplicate' => true,
                'failure_reason' => $reason,
            ]);
        }

        $bill->update([
            'payment_process_status' => 'perlu_pemeriksaan_selisih',
            'locked_version' => ((int) $bill->locked_version) + 1,
        ]);

        AuditLog::record($verifiedBy, 'payment_needs_review', 'Billing', $bill->id, $reason);
    }
}
