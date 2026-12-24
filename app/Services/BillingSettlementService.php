<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\Expense;
use App\Models\PaymentAttempt;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BillingSettlementService
{
    public function __construct(
        private EmailNotificationService $emailService
    ) {}

    // Atomic settlement ensures one paid receipt, one income record, and one seat activation (FR-09).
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

        $locked = DB::transaction(function () use (
            $billing,
            $method,
            $attempt,
            $verifiedBy,
            $mutationRef,
            $note,
            $paidAt,
            &$settledNow
        ) {
            $bill = Billing::lockForUpdate()->with(['student.wali', 'program', 'enrollment'])->findOrFail($billing->id);

            // Idempotent guard: never create a second receipt or downgrade an already-paid invoice.
            if ($bill->isLunas()) {
                return $bill;
            }

            // Late settlement after cancellation must be flagged for owner review instead of auto-activating.
            if ($bill->isCancelled()) {
                if ($attempt) {
                    $attempt->update([
                        'status' => 'needs_review',
                        'is_late_or_duplicate' => true,
                    ]);
                }
                $bill->update(['payment_process_status' => 'perlu_pemeriksaan_selisih']);
                return $bill;
            }

            $timestamp = $paidAt ?? now();
            $receiptNumber = $this->generateReceiptNumber($bill->periode_bulan);

            $bill->update([
                'status' => 'lunas',
                'payment_process_status' => 'terverifikasi',
                'payment_method' => $method,
                'receipt_number' => $receiptNumber,
                'tanggal_bayar' => $timestamp->toDateString(),
                'paid_at' => $timestamp,
                'verified_by' => $verifiedBy,
                'bank_mutation_ref' => $mutationRef ?? $bill->bank_mutation_ref,
                'rejection_reason' => null,
                'catatan' => $note ?: $bill->catatan,
            ]);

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
                        'uraian' => "Biaya layanan QRIS Midtrans otomatis ({$attempt->order_id})",
                        'payment_attempt_id' => $attempt->id,
                        'created_by' => $creatorId,
                    ]);
                }
            }

            if ($bill->enrollment) {
                $enr = $bill->enrollment;
                $updates = [];
                if (in_array($enr->status, ['disetujui', 'menunggu_persetujuan'], true)) {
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

    public function cancelInitialRegistration(Billing $billing, int $actorId, string $reason): array
    {
        $result = DB::transaction(function () use ($billing, $actorId, $reason) {
            $bill = Billing::lockForUpdate()->with(['enrollment', 'student.wali', 'program'])->findOrFail($billing->id);

            if ($bill->jenis_tagihan !== 'pendaftaran_awal') {
                return ['ok' => false, 'message' => 'Pembatalan pendaftaran hanya berlaku untuk tagihan pendaftaran awal.'];
            }

            if ($bill->isLunas()) {
                return ['ok' => false, 'message' => 'Tagihan sudah Lunas dan tidak dapat dibatalkan.'];
            }

            if ($bill->isCancelled()) {
                return ['ok' => true, 'message' => 'Pendaftaran ini sudah dibatalkan sebelumnya.', 'billing' => $bill];
            }

            if (in_array($bill->payment_process_status, ['bukti_sedang_diperiksa', 'perlu_pemeriksaan_selisih'], true)) {
                return ['ok' => false, 'message' => 'Pembatalan ditahan karena bukti atau transaksi pembayaran sedang diperiksa.'];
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
            ]);

            if ($bill->enrollment) {
                $bill->enrollment->update([
                    'status' => 'dibatalkan',
                    'alasan_keputusan' => $reason,
                ]);
                if ($bill->enrollment->study_class_id) {
                    StudyClass::lockForUpdate()->find($bill->enrollment->study_class_id)?->syncRemainingQuota();
                }
            }

            AuditLog::record($actorId, 'registration_cancelled', 'Billing', $bill->id, $reason);

            return ['ok' => true, 'message' => 'Pendaftaran awal dibatalkan dan kursi telah dilepaskan.', 'billing' => $bill->fresh(['student.wali', 'program'])];
        });

        if ($result['ok'] && isset($result['billing'])) {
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

    private function generateReceiptNumber(string $periodeBulan): string
    {
        $prefix = 'KWT-' . str_replace('-', '', $periodeBulan) . '-';
        $lastNumber = Billing::where('receipt_number', 'like', $prefix . '%')
            ->pluck('receipt_number')
            ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        $next = $lastNumber + 1;
        do {
            $code = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (Billing::where('receipt_number', $code)->exists());

        return $code;
    }
}
