<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashCorrection extends Model
{
    protected $fillable = [
        'billing_id',
        'payment_attempt_id',
        'tanggal_koreksi',
        'nominal',
        'alasan',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_koreksi' => 'date',
        ];
    }

    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class);
    }

    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
