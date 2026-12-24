<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrialRequest extends Model
{
    protected $fillable = [
        'nama_wali',
        'no_wa',
        'email',
        'nama_anak',
        'jenjang',
        'program_id',
        'jadwal_pilihan',
        'catatan',
        'status',
        'catatan_pemilik',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }
}
