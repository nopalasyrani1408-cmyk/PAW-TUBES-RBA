<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'nis',
        'nama_siswa',
        'tanggal_lahir',
        'jenjang',
        'asal_sekolah',
        'nama_ortu',
        'no_wa_ortu',
        'tanggal_gajian_ortu',
        'alamat',
        'status_aktif',
        'berhenti_at',
        'alasan_berhenti',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
            'berhenti_at' => 'date',
            'status_aktif' => 'boolean',
        ];
    }

    public function wali(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function billings(): HasMany
    {
        return $this->hasMany(Billing::class);
    }

    public function sessionRequests(): HasMany
    {
        return $this->hasMany(SessionRequest::class);
    }

    public function progressReports(): HasMany
    {
        return $this->hasMany(ProgressReport::class)->orderByDesc('periode_bulan');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class)->orderByDesc('tanggal_terbit');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(SessionAttendance::class);
    }

    public function waitlists(): HasMany
    {
        return $this->hasMany(ClassWaitlist::class);
    }

    // Active unpaid billings block only this child from registering for a new program (FR-11).
    public function activeUnpaidBillings(): HasMany
    {
        return $this->hasMany(Billing::class)
            ->where('status', 'belum_lunas')
            ->whereNull('cancelled_at');
    }

    public function hasActiveUnpaidBilling(): bool
    {
        return $this->activeUnpaidBillings()->exists();
    }
}
