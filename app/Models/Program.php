<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Program extends Model
{
    use HasFactory;

    protected $fillable = [
        'nama_program',
        'jenis_program',
        'tarif',
        'tarif_min',
        'tarif_max',
        'satuan_tarif',
        'jumlah_pertemuan',
        'biaya_modul_opsional',
        'butuh_penawaran',
        'butuh_alamat',
        'deskripsi',
        'aturan_ganti_hari',
        'status_aktif',
    ];

    protected function casts(): array
    {
        return [
            'status_aktif' => 'boolean',
            'butuh_penawaran' => 'boolean',
            'butuh_alamat' => 'boolean',
        ];
    }

    public function studyClasses(): HasMany
    {
        return $this->hasMany(StudyClass::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function billings(): HasMany
    {
        return $this->hasMany(Billing::class);
    }

    public function displayTarifLabel(): string
    {
        if ($this->tarif_min && $this->tarif_max && $this->tarif_min !== $this->tarif_max) {
            return 'Rp ' . number_format($this->tarif_min, 0, ',', '.') . ' - Rp ' . number_format($this->tarif_max, 0, ',', '.');
        }

        if ($this->tarif > 0) {
            return 'Rp ' . number_format($this->tarif, 0, ',', '.');
        }

        return 'Sesuai Konfirmasi RBA';
    }
}
