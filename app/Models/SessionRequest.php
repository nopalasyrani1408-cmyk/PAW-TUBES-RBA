<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'class_session_id',
        'student_id',
        'requested_by',
        'jenis',
        'alasan',
        'tanggal_usulan',
        'jam_mulai_usulan',
        'jam_selesai_usulan',
        'tentor_sudah_tiba',
        'status',
        'catatan_pemilik',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_usulan' => 'date',
            'tentor_sudah_tiba' => 'boolean',
            'decided_at' => 'datetime',
        ];
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
