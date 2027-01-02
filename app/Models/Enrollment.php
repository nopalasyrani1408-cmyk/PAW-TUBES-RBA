<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Enrollment extends Model
{
    use HasFactory;

    protected $fillable = [
        'kode_pendaftaran',
        'student_id',
        'program_id',
        'study_class_id',
        'initial_study_class_id',
        'offered_study_class_id',
        'offered_tarif',
        'offered_periode_bulan',
        'offered_note',
        'offer_version',
        'offer_accepted_version',
        'tanggal_daftar',
        'jalur_pendaftaran',
        'diusulkan_oleh',
        'periode_bulan',
        'paket_bulan',
        'jumlah_kunjungan',
        'promo_code',
        'promo_code_id',
        'diskon_disetujui',
        'diskon_paket',
        'diskon_saudara',
        'diskon_promo',
        'referral_credit_used',
        'promo_released_at',
        'tarif_disetujui',
        'pilih_modul',
        'biaya_modul_disetujui',
        'status',
        'catatan_wali',
        'alasan_keputusan',
        'decided_by',
        'decided_at',
        'reserved_until',
        'approval_popup_dismissed_at',
        'first_paid_at',
        'berhenti_at',
        'alasan_berhenti',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_daftar' => 'date',
            'pilih_modul' => 'boolean',
            'decided_at' => 'datetime',
            'reserved_until' => 'datetime',
            'approval_popup_dismissed_at' => 'datetime',
            'promo_released_at' => 'datetime',
            'first_paid_at' => 'datetime',
            'berhenti_at' => 'date',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function studyClass(): BelongsTo
    {
        return $this->belongsTo(StudyClass::class);
    }

    public function initialStudyClass(): BelongsTo
    {
        return $this->belongsTo(StudyClass::class, 'initial_study_class_id');
    }

    public function offeredStudyClass(): BelongsTo
    {
        return $this->belongsTo(StudyClass::class, 'offered_study_class_id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diusulkan_oleh');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function billings(): HasMany
    {
        return $this->hasMany(Billing::class);
    }

    public function isReservationExpired(?\Carbon\CarbonInterface $at = null): bool
    {
        if ($this->status !== 'disetujui' || $this->reserved_until === null) {
            return false;
        }

        return ($at ?? now())->gt($this->reserved_until);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'draf' => 'Draf Menunggu Aktivasi',
            'menunggu_persetujuan' => 'Menunggu Persetujuan',
            'menunggu_respons_wali' => 'Menunggu Respons Wali',
            'disetujui' => 'Disetujui (Siap Dibayar)',
            'aktif' => 'Aktif',
            'ditolak' => 'Ditolak',
            'dibatalkan' => 'Dibatalkan',
            'kedaluwarsa' => 'Kedaluwarsa',
            'berhenti' => 'Berhenti',
            'selesai' => 'Selesai',
            default => ucwords(str_replace('_', ' ', $this->status)),
        };
    }
}
