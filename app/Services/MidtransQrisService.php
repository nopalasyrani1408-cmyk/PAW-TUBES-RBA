<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\PaymentAttempt;
use App\Support\QrCodeSvg;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class MidtransQrisService
{
    public function __construct(
        private BillingSettlementService $settlementService,
        private EmailNotificationService $emailService
    ) {}

    public function isLiveConfigured(): bool
    {
        return trim((string) config('services.midtrans.server_key')) !== '';
    }

    public function mode(): string
    {
        if (!$this->isLiveConfigured()) {
            return 'demo_local';
        }

        return config('services.midtrans.is_production') ? 'production' : 'sandbox';
    }

    // Reuses an active non-expired QRIS attempt on reload; fails honestly when live provider rejects or times out (RBA-08).
    public function getOrCreateActiveQris(Billing $billing): PaymentAttempt
    {
        $active = $billing->paymentAttempts()
            ->where('method', 'qris_midtrans')
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();

        if ($active) {
            return $active;
        }

        $billing->paymentAttempts()
            ->where('method', 'qris_midtrans')
            ->where('status', 'pending')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);

        $expiryMinutes = max(5, (int) config('services.midtrans.qris_expiry_minutes', 15));
        $orderId = 'RBA-QRIS-' . $billing->id . '-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(4));
        $amount = (int) $billing->total_bayar;
        $expiresAt = now()->addMinutes($expiryMinutes);
        $estimatedFee = (int) round($amount * 0.007);

        if ($this->isLiveConfigured()) {
            $baseUrl = config('services.midtrans.is_production')
                ? 'https://api.midtrans.com'
                : 'https://api.sandbox.midtrans.com';

            try {
                $response = Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
                    ->acceptJson()
                    ->timeout(10)
                    ->post("{$baseUrl}/v2/charge", [
                        'payment_type' => 'qris',
                        'transaction_details' => [
                            'order_id' => $orderId,
                            'gross_amount' => $amount,
                        ],
                        'custom_expiry' => [
                            'expiry_duration' => $expiryMinutes,
                            'unit' => 'minute',
                        ],
                        'customer_details' => [
                            'first_name' => $billing->student->nama_siswa ?? 'Siswa RBA',
                            'email' => $billing->student?->wali?->email ?? 'wali@rba.com',
                            'phone' => $billing->student->no_wa_ortu ?? '',
                        ],
                    ]);

                $json = $response->json();
                $statusCode = is_array($json) ? (string) ($json['status_code'] ?? '') : '';
                $qrisPayload = is_array($json) ? (string) ($json['qr_string'] ?? '') : '';
                $qrisUrl = null;

                if (is_array($json)) {
                    foreach (($json['actions'] ?? []) as $act) {
                        if (in_array($act['name'] ?? '', ['generate-qr-code', 'generate-qr-code-v2'], true) && !empty($act['url'])) {
                            $qrisUrl = (string) $act['url'];
                        }
                    }
                }

                // Require valid business status AND real QR string/URL before displaying pending payment (RBA-08).
                if (!$response->successful() || !in_array($statusCode, ['200', '201'], true) || ($qrisPayload === '' && $qrisUrl === null)) {
                    $reason = is_array($json)
                        ? (string) ($json['status_message'] ?? 'Respons Midtrans tidak memuat kode QRIS yang sah.')
                        : 'Midtrans mengembalikan respons gagal (HTTP ' . $response->status() . ').';

                    return PaymentAttempt::create([
                        'billing_id' => $billing->id,
                        'method' => 'qris_midtrans',
                        'order_id' => $orderId,
                        'amount' => $amount,
                        'status' => 'failed',
                        'failure_reason' => $reason,
                        'provider_fee' => 0,
                        'provider_payload' => is_array($json) ? $json : ['http_status' => $response->status()],
                    ]);
                }

                $attempt = PaymentAttempt::create([
                    'billing_id' => $billing->id,
                    'method' => 'qris_midtrans',
                    'order_id' => $orderId,
                    'amount' => $amount,
                    'status' => 'pending',
                    'qris_payload' => $qrisPayload !== '' ? $qrisPayload : null,
                    'qris_url' => $qrisUrl,
                    'expires_at' => $expiresAt,
                    'provider_fee' => $estimatedFee,
                    'provider_payload' => $json,
                ]);
            } catch (\Throwable $e) {
                return PaymentAttempt::create([
                    'billing_id' => $billing->id,
                    'method' => 'qris_midtrans',
                    'order_id' => $orderId,
                    'amount' => $amount,
                    'status' => 'uncertain',
                    'failure_reason' => 'Koneksi ke Midtrans terputus atau melewati batas waktu. Klik Periksa Status atau coba beberapa saat lagi.',
                    'provider_fee' => 0,
                    'provider_payload' => ['exception' => $e->getMessage()],
                ]);
            }
        } else {
            // Explicit local demo mode payload (never masquerades as live Midtrans production QR).
            $qrisPayload = "00020101021226610014ID.CO.MIDTRANS01189360091400000000010215{$orderId}52048299530336054" . strlen((string) $amount) . "{$amount}5802ID5920RUMAH BELAJAR ANAKKU6005DEPOK6304ABCD";
            $attempt = PaymentAttempt::create([
                'billing_id' => $billing->id,
                'method' => 'qris_midtrans',
                'order_id' => $orderId,
                'amount' => $amount,
                'status' => 'pending',
                'qris_payload' => $qrisPayload,
                'qris_url' => null,
                'expires_at' => $expiresAt,
                'provider_fee' => $estimatedFee,
                'provider_payload' => ['mode' => 'demo_local', 'order_id' => $orderId],
            ]);
        }

        if (!$billing->isLunas() && !$billing->isCancelled() && $billing->payment_process_status !== 'bukti_sedang_diperiksa') {
            $billing->update([
                'payment_method' => 'qris_midtrans',
                'payment_process_status' => 'menunggu_pembayaran',
            ]);
        }

        return $attempt;
    }

    public function cancelActiveQris(PaymentAttempt $attempt): void
    {
        if ($attempt->method !== 'qris_midtrans' || $attempt->status !== 'pending') {
            return;
        }

        if ($this->isLiveConfigured()) {
            $baseUrl = config('services.midtrans.is_production')
                ? 'https://api.midtrans.com'
                : 'https://api.sandbox.midtrans.com';

            try {
                Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
                    ->acceptJson()
                    ->timeout(8)
                    ->post("{$baseUrl}/v2/{$attempt->order_id}/cancel");
            } catch (\Throwable) {
                // Keep audit trail honest if provider cancel is unreachable.
            }
        }

        $attempt->update(['status' => 'expired']);
    }

    public function checkStatus(PaymentAttempt $attempt): array
    {
        $attempt->refresh();
        $billing = $attempt->billing()->with(['student.wali', 'program'])->firstOrFail();

        if ($billing->isLunas() || $attempt->status === 'settlement') {
            return ['status' => 'settlement', 'message' => 'Pembayaran QRIS sudah diterima. Tagihan Anda lunas.'];
        }

        if ($attempt->status === 'needs_review') {
            return ['status' => 'needs_review', 'message' => 'Transaksi sedang ditinjau Pemilik karena selisih nominal atau kondisi khusus.'];
        }

        if ($attempt->status === 'failed') {
            return ['status' => 'failed', 'message' => 'Kode QR belum bisa dibuat. Jika saldo belum terpotong, coba lagi atau pilih transfer bank. Jika sudah terpotong, hubungi RBA.'];
        }

        if ($this->isLiveConfigured()) {
            $baseUrl = config('services.midtrans.is_production')
                ? 'https://api.midtrans.com'
                : 'https://api.sandbox.midtrans.com';

            try {
                $response = Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
                    ->acceptJson()
                    ->timeout(10)
                    ->get("{$baseUrl}/v2/{$attempt->order_id}/status");

                if ($response->successful()) {
                    $json = $response->json();
                    if (is_array($json) && isset($json['transaction_status'])) {
                        return $this->processNotification($json, skipSignatureCheck: true);
                    }
                }
            } catch (\Throwable) {
                return ['status' => 'pending', 'message' => 'Status pembayaran belum bisa diperiksa. Coba lagi sebentar. Jika sudah membayar, jangan bayar lagi.'];
            }
        }

        if ($attempt->status === 'uncertain') {
            return ['status' => 'uncertain', 'message' => 'Pembayaran belum bisa dipastikan. Periksa statusnya lagi sebelum membuat kode QR baru.'];
        }

        if ($attempt->expires_at && $attempt->expires_at->isPast()) {
            $attempt->update(['status' => 'expired']);
            if (!$billing->isLunas() && !$billing->isCancelled() && $billing->payment_process_status === 'menunggu_pembayaran') {
                $billing->update(['payment_process_status' => 'belum_bayar']);
            }
            return ['status' => 'expired', 'message' => 'Kode QR telah berakhir tanpa dana masuk. Anda dapat membuat QR baru atau memilih Transfer Bank.'];
        }

        return ['status' => 'pending', 'message' => 'Kami masih menunggu konfirmasi pembayaran QRIS. Anda tidak perlu mengunggah bukti.'];
    }

    public function verifySignature(array $payload): bool
    {
        $serverKey = (string) config('services.midtrans.server_key');
        if ($serverKey === '') {
            $serverKey = 'rba-sandbox-key';
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signature = (string) ($payload['signature_key'] ?? '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signature === '') {
            return false;
        }

        $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);

        return hash_equals($expected, $signature);
    }

    public function processNotification(array $payload, bool $skipSignatureCheck = false): array
    {
        if (!$skipSignatureCheck && !$this->verifySignature($payload)) {
            return ['status' => 'invalid_signature', 'message' => 'Tanda tangan notifikasi Midtrans tidak valid.'];
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $txStatus = strtolower((string) ($payload['transaction_status'] ?? ''));
        $grossAmount = (int) round((float) ($payload['gross_amount'] ?? 0));

        $attempt = PaymentAttempt::where('order_id', $orderId)->first();
        if (!$attempt) {
            return ['status' => 'not_found', 'message' => 'ID pesanan tidak ditemukan.'];
        }

        $billing = $attempt->billing()->with(['student', 'program', 'enrollment'])->firstOrFail();
        $attempt->update(['provider_payload' => $payload]);

        // Never downgrade a paid invoice on delayed pending/expire webhooks (FR-09, U12).
        if ($billing->isLunas()) {
            if ($txStatus === 'settlement' && $attempt->status !== 'settlement') {
                $attempt->update(['status' => 'needs_review', 'is_late_or_duplicate' => true]);
                $this->flagForOwnerReview($billing, $attempt, 'Dana pembayaran kedua diterima setelah tagihan Lunas.');
            }
            return ['status' => 'settlement', 'message' => 'Tagihan sudah Lunas. Pemberitahuan diabaikan.'];
        }

        if ($txStatus === 'settlement' || $txStatus === 'capture') {
            if ($grossAmount !== (int) $billing->total_bayar) {
                $attempt->update(['status' => 'needs_review', 'is_late_or_duplicate' => true]);
                $this->flagForOwnerReview($billing, $attempt, "Selisih nominal QRIS: diterima Rp {$grossAmount}, tagihan Rp {$billing->total_bayar}.");
                return ['status' => 'needs_review', 'message' => 'Nominal tidak cocok. Kasus ditahan untuk pemeriksaan Pemilik.'];
            }

            if ($billing->isCancelled() || ($billing->enrollment && in_array($billing->enrollment->status, ['dibatalkan', 'kedaluwarsa'], true))) {
                $attempt->update(['status' => 'needs_review', 'is_late_or_duplicate' => true]);
                $this->flagForOwnerReview($billing, $attempt, 'Dana QRIS masuk setelah reservasi dilepas atau pendaftaran dibatalkan.');
                return ['status' => 'needs_review', 'message' => 'Dana masuk setelah reservasi dilepas. Pemilik akan meninjau kasus ini.'];
            }

            $settled = $this->settlementService->settle(
                billing: $billing,
                method: 'qris_midtrans',
                attempt: $attempt,
                verifiedBy: null,
                mutationRef: $orderId,
                note: "Pembayaran otomatis terverifikasi Midtrans ({$orderId})."
            );

            if (!$settled->isLunas()) {
                return ['status' => 'needs_review', 'message' => 'Dana masuk melewati batas reservasi atau kapasitas penuh. Pemilik akan meninjau kasus ini.'];
            }

            return ['status' => 'settlement', 'message' => 'Pembayaran QRIS Midtrans berhasil dan kuitansi telah diterbitkan.'];
        }

        if (in_array($txStatus, ['expire', 'cancel', 'deny', 'failure'], true)) {
            $attempt->update(['status' => $txStatus === 'expire' ? 'expired' : 'failed']);
            if ($billing->payment_process_status === 'menunggu_pembayaran') {
                $billing->update(['payment_process_status' => 'belum_bayar']);
            }
            return ['status' => 'expired', 'message' => 'Transaksi QRIS berakhir tanpa dana masuk.'];
        }

        return ['status' => 'pending', 'message' => 'Menunggu pembayaran QRIS Midtrans.'];
    }

    /**
     * Standards-compliant ISO/IEC 18004 QR SVG encoder so independent decoders read exact URLs (RBA-09).
     */
    public function renderQrSvg(string $payload): string
    {
        return QrCodeSvg::renderSvg($payload, 200);
    }

    private function flagForOwnerReview(Billing $billing, PaymentAttempt $attempt, string $reason): void
    {
        if (!$billing->isLunas()) {
            $billing->update(['payment_process_status' => 'perlu_pemeriksaan_selisih']);
        }

        AuditLog::record(null, 'payment_needs_review', 'PaymentAttempt', $attempt->id, $reason);

        $this->emailService->notifyPemilik(
            eventKey: 'payment_needs_review',
            subject: "Perlu Pemeriksaan Transaksi {$billing->kode_tagihan}",
            bodySummary: "{$reason}\nOrder ID: {$attempt->order_id}, Siswa: {$billing->student->nama_siswa}. Sistem tidak mengaktifkan kelas atau menggandakan pendapatan secara otomatis.",
            actionUrl: route('pemilik.verifikasi', ['process' => 'perlu_pemeriksaan_selisih']),
            actionLabel: 'Periksa Transaksi',
            dedupeSuffix: "review:{$attempt->id}"
        );
    }
}
