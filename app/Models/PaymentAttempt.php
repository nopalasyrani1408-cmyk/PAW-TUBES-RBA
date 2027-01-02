<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'billing_id',
        'method',
        'order_id',
        'amount',
        'status',
        'qris_payload',
        'qris_url',
        'expires_at',
        'bank_account_label',
        'proof_path',
        'proof_original_name',
        'mutation_ref',
        'rejection_reason',
        'failure_reason',
        'provider_fee',
        'provider_payload',
        'is_late_or_duplicate',
        'verified_by',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'settled_at' => 'datetime',
            'provider_payload' => 'array',
            'is_late_or_duplicate' => 'boolean',
        ];
    }

    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isActiveQris(): bool
    {
        return $this->method === 'qris_midtrans'
            && $this->status === 'pending'
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }
}
