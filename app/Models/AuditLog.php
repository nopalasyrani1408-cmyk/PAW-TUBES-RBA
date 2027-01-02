<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id',
        'action',
        'object_type',
        'object_id',
        'reason',
        'old_values',
        'new_values',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            'enrollment_submitted' => 'Pengajuan kelas dikirim',
            'enrollment_approved' => 'Pendaftaran disetujui',
            'enrollment_rejected' => 'Pengajuan ditolak',
            'enrollment_withdrawn' => 'Pengajuan dibatalkan wali',
            'enrollment_alternative_offered' => 'Tawaran alternatif dikirim',
            'enrollment_alternative_accepted' => 'Tawaran alternatif diterima',
            'enrollment_alternative_rejected' => 'Tawaran alternatif ditolak',
            'billing_settled' => 'Pembayaran lunas',
            'billing_cancelled' => 'Tagihan SPP dibatalkan',
            'registration_cancelled' => 'Pendaftaran dibatalkan',
            'reservation_expired' => 'Batas bayar habis, kursi dilepas',
            'payment_needs_review' => 'Pembayaran perlu dicek ulang',
            'proof_rejected' => 'Bukti transfer ditolak',
            'transfer_proof_rejected' => 'Bukti transfer ditolak',
            'transfer_proof_uploaded' => 'Bukti transfer diunggah',
            'referral_reward_granted' => 'Bonus ajak teman diberikan',
            'promo_credit_released' => 'Promo atau saldo dikembalikan',
            'expense_created' => 'Pengeluaran dicatat',
            'expense_updated' => 'Pengeluaran diperbarui',
            'expense_cancelled' => 'Pengeluaran dibatalkan',
            'session_honor_paid' => 'Honor tentor dibayar',
            'student_stopped' => 'Siswa berhenti belajar',
            'student_reactivated' => 'Profil siswa diaktifkan kembali',
            default => ucfirst(str_replace('_', ' ', (string) $this->action)),
        };
    }

    public static function record(
        ?int $userId,
        string $action,
        string $objectType,
        ?int $objectId = null,
        ?string $reason = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): self {
        return self::create([
            'user_id' => $userId,
            'action' => $action,
            'object_type' => $objectType,
            'object_id' => $objectId,
            'reason' => $reason,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }
}
