<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromoCode extends Model
{
    protected $fillable = [
        'kode',
        'nama',
        'tipe',
        'nilai',
        'min_transaksi',
        'kuota',
        'terpakai',
        'berlaku_hingga',
        'status_aktif',
    ];

    protected function casts(): array
    {
        return [
            'berlaku_hingga' => 'date',
            'status_aktif' => 'boolean',
        ];
    }

    public function isValidFor(int $subtotal): bool
    {
        if (!$this->status_aktif) {
            return false;
        }
        if ($this->berlaku_hingga && $this->berlaku_hingga->isPast() && !$this->berlaku_hingga->isToday()) {
            return false;
        }
        if ($this->kuota !== null && $this->terpakai >= $this->kuota) {
            return false;
        }
        if ($subtotal < (int) $this->min_transaksi) {
            return false;
        }
        return true;
    }

    public function calculateDiscount(int $subtotal): int
    {
        if (!$this->isValidFor($subtotal)) {
            return 0;
        }
        $raw = $this->tipe === 'persen'
            ? (int) round($subtotal * (min(100, (int) $this->nilai) / 100))
            : (int) $this->nilai;

        return max(0, min($subtotal, $raw));
    }
}
