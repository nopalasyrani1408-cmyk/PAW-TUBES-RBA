<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyClass extends Model
{
    use HasFactory;

    protected $fillable = [
        'program_id',
        'nama_kelas',
        'jenjang',
        'periode_bulan',
        'moda',
        'ruang',
        'nama_tentor',
        'jadwal_sesi',
        'jam_mulai',
        'jam_selesai',
        'hari',
        'kuota_maks',
        'sisa_kuota',
        'status_terbit',
        'tautan_kelas',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function initialEnrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'initial_study_class_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class)->orderBy('tanggal')->orderBy('jam_mulai');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ClassMaterial::class)->latest();
    }

    public function waitlists(): HasMany
    {
        return $this->hasMany(ClassWaitlist::class)->latest();
    }

    public function occupiedSeatsCount(): int
    {
        $activeIds = $this->enrollments()
            ->where('status', 'aktif')
            ->pluck('student_id');

        $reservedIds = $this->enrollments()
            ->where('status', 'disetujui')
            ->where(function ($q) {
                $q->whereNull('reserved_until')
                  ->orWhere('reserved_until', '>=', now())
                  ->orWhereHas('billings', function ($bq) {
                      $bq->whereNull('cancelled_at')
                         ->whereIn('payment_process_status', ['bukti_sedang_diperiksa', 'perlu_pemeriksaan_selisih']);
                  });
            })
            ->pluck('student_id');

        return $activeIds->merge($reservedIds)->unique()->count();
    }

    public function hasBookableSessions(?\Carbon\CarbonInterface $asOf = null): bool
    {
        $ref = \App\Support\RbaPeriod::now($asOf);
        $today = $ref->toDateString();
        $time = $ref->format('H:i');

        return $this->sessions()
            ->where('status', 'terjadwal')
            ->where(function ($q) use ($today, $time) {
                $q->whereDate('tanggal', '>', $today)
                    ->orWhere(function ($q2) use ($today, $time) {
                        $q2->whereDate('tanggal', '=', $today)
                            ->where('jam_selesai', '>=', $time);
                    });
            })
            ->exists();
    }

    public function availableSeatsCount(): int
    {
        return max(0, (int) $this->kuota_maks - $this->occupiedSeatsCount());
    }

    public function syncRemainingQuota(): void
    {
        $this->update(['sisa_kuota' => $this->availableSeatsCount()]);
    }
}
