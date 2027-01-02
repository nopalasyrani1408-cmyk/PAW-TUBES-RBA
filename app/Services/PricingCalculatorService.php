<?php

namespace App\Services;

use App\Models\Program;
use App\Models\PromoCode;
use App\Models\Student;
use App\Models\User;

class PricingCalculatorService
{
    /**
     * Pure, side-effect-free calculation shared across preview API, enrollment submission,
     * alternative offers, and final invoice generation (RBA-12, RBA-13, RBA-17).
     */
    public function calculate(
        Program $program,
        ?User $wali = null,
        ?int $customTarif = null,
        int $paketBulan = 1,
        ?int $jumlahKunjungan = null,
        bool $pilihModul = false,
        ?string $promoCode = null,
        bool $useSiblingDiscount = false,
        bool $useReferralCredit = false,
        ?int $overrideCreditCap = null
    ): array {
        $isPerSession = $program->satuan_tarif === 'per_pertemuan';
        $tarifSatuan = $customTarif !== null
            ? max(0, $customTarif)
            : max(0, (int) ($program->tarif !== null ? $program->tarif : ($program->tarif_min ?? 0)));

        $effectivePaketBulan = $isPerSession ? 1 : (in_array($paketBulan, [1, 3, 6], true) ? $paketBulan : 1);
        $effectiveVisits = $isPerSession
            ? max(1, (int) ($jumlahKunjungan ?? $program->jumlah_pertemuan ?? 4))
            : null;

        $qty = $isPerSession ? $effectiveVisits : $effectivePaketBulan;
        $hargaDasar = $tarifSatuan * $qty;
        $biayaModul = $pilihModul ? max(0, (int) $program->biaya_modul_opsional) : 0;
        $subtotal = $hargaDasar + $biayaModul;

        $diskonPaket = 0;
        if (!$isPerSession && $effectivePaketBulan === 3) {
            $diskonPaket = (int) round($hargaDasar * 0.05);
        } elseif (!$isPerSession && $effectivePaketBulan === 6) {
            $diskonPaket = (int) round($hargaDasar * 0.10);
        }

        $activeChildrenCount = $wali
            ? Student::where('user_id', $wali->id)->where('status_aktif', true)->count()
            : 0;
        $diskonSaudara = ($useSiblingDiscount && $activeChildrenCount >= 2) ? 25000 : 0;

        $normalizedCode = strtoupper(trim((string) $promoCode));
        $diskonPromo = 0;
        $appliedCode = null;
        $promoModel = null;
        $referrerUser = null;
        $promoStatus = 'none';
        $promoMessage = null;

        if ($normalizedCode !== '') {
            $promo = PromoCode::where('kode', $normalizedCode)->first();
            if ($promo) {
                if (!$promo->status_aktif) {
                    $promoStatus = 'invalid';
                    $promoMessage = "Kode promo {$normalizedCode} sedang tidak aktif.";
                } elseif ($promo->berlaku_hingga && $promo->berlaku_hingga->isBefore(today())) {
                    $promoStatus = 'invalid';
                    $promoMessage = "Kode promo {$normalizedCode} sudah kedaluwarsa.";
                } elseif ($promo->kuota !== null && $promo->terpakai >= $promo->kuota) {
                    $promoStatus = 'invalid';
                    $promoMessage = "Kuota kode promo {$normalizedCode} sudah habis.";
                } elseif ($subtotal < (int) $promo->min_transaksi) {
                    $promoStatus = 'invalid';
                    $promoMessage = 'Minimal transaksi untuk promo ' . $normalizedCode . ' adalah Rp ' . number_format((int) $promo->min_transaksi, 0, ',', '.') . '.';
                } else {
                    $diskonPromo = (int) $promo->calculateDiscount($subtotal);
                    $appliedCode = $promo->kode;
                    $promoModel = $promo;
                    $promoStatus = 'applied_promo';
                    $promoMessage = "Promo {$promo->kode} berhasil diterapkan (-Rp " . number_format($diskonPromo, 0, ',', '.') . ').';
                }
            } else {
                $referrer = User::where('referral_code', $normalizedCode)
                    ->when($wali, fn ($q) => $q->where('id', '!=', $wali->id))
                    ->first();

                if ($referrer) {
                    $diskonPromo = 25000;
                    $appliedCode = $referrer->referral_code;
                    $referrerUser = $referrer;
                    $promoStatus = 'applied_referral';
                    $promoMessage = "Kode referral {$referrer->referral_code} valid (-Rp 25.000).";
                } else {
                    $promoStatus = 'invalid';
                    $promoMessage = "Kode promo atau referral {$normalizedCode} tidak ditemukan.";
                }
            }
        }

        $totalBeforeCredit = max(0, $subtotal - ($diskonPaket + $diskonSaudara + $diskonPromo));
        $availableCredit = $overrideCreditCap !== null
            ? max(0, $overrideCreditCap)
            : max(0, (int) ($wali?->referral_credit ?? 0));
        $referralCreditUsed = ($useReferralCredit && $availableCredit > 0)
            ? min($availableCredit, $totalBeforeCredit)
            : 0;

        $diskonTotal = min($subtotal, $diskonPaket + $diskonSaudara + $diskonPromo + $referralCreditUsed);
        $totalAkhir = max(0, $subtotal - $diskonTotal);

        return [
            'is_per_session' => $isPerSession,
            'tarif_satuan' => $tarifSatuan,
            'paket_bulan' => $effectivePaketBulan,
            'jumlah_kunjungan' => $effectiveVisits,
            'qty' => $qty,
            'harga_dasar' => $hargaDasar,
            'biaya_modul' => $biayaModul,
            'subtotal' => $subtotal,
            'diskon_paket' => $diskonPaket,
            'diskon_saudara' => $diskonSaudara,
            'diskon_promo' => $diskonPromo,
            'referral_credit_used' => $referralCreditUsed,
            'diskon_total' => $diskonTotal,
            'total_akhir' => $totalAkhir,
            'applied_code' => $appliedCode,
            'promo_model' => $promoModel,
            'referrer_user' => $referrerUser,
            'promo_status' => $promoStatus,
            'promo_message' => $promoMessage,
        ];
    }
}
