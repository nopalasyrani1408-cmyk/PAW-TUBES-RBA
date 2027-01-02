<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingAllocation extends Model
{
    protected $fillable = [
        'student_id',
        'program_id',
        'enrollment_id',
        'billing_id',
        'periode_bulan',
        'status',
        'active_key',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class);
    }

    public static function makeActiveKey(int $studentId, int $programId, string $periodeBulan): string
    {
        return "{$studentId}:{$programId}:{$periodeBulan}";
    }
}
