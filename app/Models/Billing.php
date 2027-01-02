<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Billing extends Model
{
    use HasFactory;

    protected $fillable = [
        'kode_tagihan',
        'student_id',
        'program_id',
        'enrollment_id',
        'created_by',
        'verified_by',
        'periode_bulan',
        'jenis_tagihan',
        'tanggal_terbit',
        'jatuh_tempo',
        'tanggal_bayar',
        'paid_at',
        'harga_program',
        'biaya_modul',
        'diskon',
        'total_bayar',
        'bukti_transfer',
        'bank_mutation_ref',
        'rejection_reason',
        'status',
        'payment_process_status',
        'locked_version',
        'payment_method',
        'receipt_number',
        'catatan',
        'cancelled_at',
        'cancel_reason',
        'cancelled_by',
        'spp_reminder_h5_sent_at',
        'spp_popup_dismissed_on',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_terbit' => 'date',
            'jatuh_tempo' => 'date',
            'tanggal_bayar' => 'date',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'spp_reminder_h5_sent_at' => 'datetime',
            'spp_popup_dismissed_on' => 'date',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class)->orderByDesc('id');
    }

    public function cashCorrections(): HasMany
    {
        return $this->hasMany(CashCorrection::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BillingAllocation::class);
    }

    public function isLunas(): bool
    {
        return $this->status === 'lunas';
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    // Payment status label is strictly Lunas or Belum Lunas per PRD FR-09/FR-10/FR-11.
    public function paymentStatusLabel(): string
    {
        return $this->status === 'lunas' ? 'Lunas' : 'Belum Lunas';
    }

    public function processNoteLabel(): ?string
    {
        if ($this->isCancelled()) {
            return 'Dibatalkan: ' . ($this->cancel_reason ?: 'Pendaftaran dibatalkan');
        }

        return match ($this->payment_process_status) {
            'menunggu_pembayaran' => 'Menunggu pembayaran QRIS Midtrans',
            'bukti_sedang_diperiksa' => 'Bukti sedang diperiksa. Anda tidak perlu membayar lagi.',
            'bukti_ditolak' => 'Bukti ditolak: ' . ($this->rejection_reason ?: 'Silakan perbaiki bukti transfer.'),
            'perlu_pemeriksaan_selisih' => 'Sedang diperiksa Pemilik (selisih nominal / dana terlambat)',
            'terverifikasi' => $this->payment_method === 'qris_midtrans' ? 'Lunas via QRIS Midtrans' : 'Lunas via Transfer Bank',
            default => null,
        };
    }

    public function isPaymentLocked(): bool
    {
        return $this->isLunas()
            || $this->isCancelled()
            || in_array($this->payment_process_status, ['bukti_sedang_diperiksa', 'perlu_pemeriksaan_selisih'], true);
    }

    public function isProofPendingReview(): bool
    {
        return !$this->isLunas()
            && !$this->isCancelled()
            && $this->payment_process_status === 'bukti_sedang_diperiksa';
    }

    public static function nextReceiptNumber(?string $periodeBulan = null): string
    {
        $periodKey = $periodeBulan && preg_match('/^\d{4}-\d{2}$/', $periodeBulan)
            ? str_replace('-', '', $periodeBulan)
            : now()->format('Ym');
        $prefix = 'KWT-' . $periodKey . '-';

        $lastNumber = static::where('receipt_number', 'like', $prefix . '%')
            ->pluck('receipt_number')
            ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        $next = $lastNumber + 1;
        do {
            $code = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('receipt_number', $code)->exists());

        return $code;
    }
}
