<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'study_class_id',
        'tanggal',
        'jam_mulai',
        'jam_selesai',
        'mata_pelajaran',
        'nama_tentor',
        'ruang_atau_moda',
        'status',
        'tentor_bertugas',
        'sesi_dihitung',
        'honor_tentor',
        'honor_dibayar',
        'honor_terutang',
        'honor_expense_id',
        'replaced_session_id',
        'catatan_perubahan',
        'materi_harian',
        'tautan_materi',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'sesi_dihitung' => 'boolean',
            'honor_dibayar' => 'boolean',
            'honor_terutang' => 'boolean',
        ];
    }

    public function studyClass(): BelongsTo
    {
        return $this->belongsTo(StudyClass::class);
    }

    public function replacedSession(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_session_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(SessionRequest::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(SessionAttendance::class);
    }

    public function jamRangeWib(): string
    {
        return str_replace(':', '.', $this->jam_mulai) . ' - ' . str_replace(':', '.', $this->jam_selesai) . ' WIB';
    }

    public function scopeUpcomingActive($query, ?\Carbon\CarbonInterface $now = null)
    {
        $ref = \App\Support\RbaPeriod::now($now);
        $today = $ref->toDateString();
        $time = $ref->format('H:i');

        return $query->where('status', 'terjadwal')
            ->where(function ($q) use ($today, $time) {
                $q->whereDate('tanggal', '>', $today)
                    ->orWhere(function ($q2) use ($today, $time) {
                        $q2->whereDate('tanggal', '=', $today)
                            ->where('jam_selesai', '>=', $time);
                    });
            });
    }

    public function isInProgress(?\Carbon\CarbonInterface $now = null): bool
    {
        if ($this->status !== 'terjadwal') {
            return false;
        }
        $ref = \App\Support\RbaPeriod::now($now);
        if ($this->tanggal->toDateString() !== $ref->toDateString()) {
            return false;
        }
        $t = $ref->format('H:i');
        return $this->jam_mulai <= $t && $t <= $this->jam_selesai;
    }
}
