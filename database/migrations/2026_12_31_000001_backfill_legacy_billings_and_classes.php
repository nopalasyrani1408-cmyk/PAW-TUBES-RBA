<?php

use App\Models\Billing;
use App\Models\StudyClass;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Backfill receipt_number, paid_at, and payment_method on legacy paid billings so /kuitansi never crashes.
        $legacyPaid = Billing::where('status', 'lunas')
            ->where(function ($q) {
                $q->whereNull('receipt_number')->orWhere('receipt_number', '');
            })
            ->orderBy('id')
            ->get();

        foreach ($legacyPaid as $billing) {
            $billing->forceFill([
                'receipt_number' => Billing::nextReceiptNumber($billing->periode_bulan),
                'paid_at' => $billing->paid_at ?: ($billing->tanggal_bayar ? $billing->tanggal_bayar->copy()->startOfDay() : ($billing->updated_at ?: now())),
                'payment_method' => $billing->payment_method ?: 'transfer_bank',
            ])->save();
        }

        // 2. Normalize and archive empty legacy study classes from early schema before PRD 2.0.
        $openClasses = StudyClass::where('status_terbit', 'dibuka')
            ->withCount('sessions')
            ->withCount([
                'enrollments as active_or_pending_enrollments_count' => function ($q) {
                    $q->whereNotIn('status', ['dibatalkan', 'ditolak', 'berhenti']);
                },
            ])
            ->get();

        foreach ($openClasses as $cls) {
            $updates = [];
            $nameLower = strtolower(trim((string) $cls->nama_kelas));
            $sesiLower = strtolower((string) $cls->jadwal_sesi);

            if ($cls->jam_mulai === '16:30' && $cls->jam_selesai === '18:00') {
                if (str_contains($sesiLower, 'pagi') || str_contains($nameLower, 'pagi')) {
                    $updates['jam_mulai'] = '09:30';
                    $updates['jam_selesai'] = '12:00';
                } elseif (str_contains($sesiLower, 'malam') || str_contains($nameLower, 'malam')) {
                    $updates['jam_mulai'] = '18:30';
                    $updates['jam_selesai'] = '20:00';
                }
            }

            if ($cls->jenjang === 'SMP') {
                if (str_contains($nameLower, 'bimba')) {
                    $updates['jenjang'] = 'Bimba';
                } elseif (str_contains($nameLower, 'sma') || str_contains($nameLower, 'utbk')) {
                    $updates['jenjang'] = 'SMA';
                } elseif (str_contains($nameLower, 'sd')) {
                    $updates['jenjang'] = 'SD';
                }
            }

            if (str_contains($nameLower, 'online')) {
                if ($cls->moda !== 'online') {
                    $updates['moda'] = 'online';
                }
                if (empty($cls->ruang) || $cls->ruang === 'Ruang RBA') {
                    $updates['ruang'] = 'Online (Google Meet)';
                }
            } elseif (empty($cls->ruang)) {
                $updates['ruang'] = $cls->moda === 'home_visit' ? 'Rumah Siswa' : 'Ruang RBA';
            }

            if ($cls->sessions_count === 0 && $cls->active_or_pending_enrollments_count === 0) {
                $updates['status_terbit'] = 'diarsipkan';
            } elseif ($nameLower === 'private online') {
                $updates['nama_kelas'] = 'Privat Online';
                if (strtolower((string) $cls->hari) === 'senin & jumat') {
                    $updates['hari'] = 'Senin & Jumat';
                }
            }

            if (!empty($updates)) {
                $cls->update($updates);
            }
        }
    }

    public function down(): void
    {
        // Data backfill migration only.
    }
};
