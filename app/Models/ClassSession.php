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
}
