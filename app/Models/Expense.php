<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use HasFactory;

    public const CATEGORIES = [
        'honor' => 'Honor Tentor',
        'sewa' => 'Sewa Tempat',
        'listrik' => 'Listrik & Internet',
        'modul' => 'Modul & Cetak',
        'biaya_pembayaran' => 'Biaya Pembayaran / QRIS',
        'biaya_lain' => 'Biaya Operasional Lain',
    ];

    protected $fillable = [
        'tanggal_bayar',
        'kategori',
        'nominal',
        'uraian',
        'nama_tentor',
        'jumlah_sesi',
        'tarif_per_sesi',
        'bukti_path',
        'payment_attempt_id',
        'class_session_id',
        'is_estimated_fee',
        'created_by',
        'updated_by',
        'alasan_koreksi',
        'cancelled_at',
        'cancel_reason',
        'cancelled_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_bayar' => 'date',
            'cancelled_at' => 'datetime',
            'is_estimated_fee' => 'boolean',
        ];
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class);
    }

    public function kategoriLabel(): string
    {
        return self::CATEGORIES[$this->kategori] ?? ucwords(str_replace('_', ' ', $this->kategori));
    }
}
