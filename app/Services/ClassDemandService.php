<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\StudyClass;

class ClassDemandService
{
    // Computes unique-child class demand without double-counting duplicates, drafts, cancellations, or SPP renewals (FR-14, U23-U24).
    public function summary(?string $periodeBulan = null, string $mode = 'pengajuan'): array
    {
        $openClasses = StudyClass::with('program')
            ->where('status_terbit', 'dibuka')
            ->orderBy('nama_kelas')
            ->get();

        $rows = [];
        foreach ($openClasses as $cls) {
            if ($mode === 'lunas') {
                $uniqueChildren = Enrollment::where('study_class_id', $cls->id)
                    ->whereNotNull('first_paid_at')
                    ->when($periodeBulan, fn ($q) => $q->where('periode_bulan', $periodeBulan))
                    ->distinct('student_id')
                    ->count('student_id');
            } else {
                // Uses initial_study_class_id so owner transfers do not distort original class demand.
                $uniqueChildren = Enrollment::whereRaw('COALESCE(initial_study_class_id, study_class_id) = ?', [$cls->id])
                    ->whereNotIn('status', ['draf', 'dibatalkan'])
                    ->when($periodeBulan, fn ($q) => $q->where('periode_bulan', $periodeBulan))
                    ->distinct('student_id')
                    ->count('student_id');
            }

            $activeSeats = $cls->occupiedSeatsCount();

            $rows[] = [
                'class' => $cls,
                'count' => (int) $uniqueChildren,
                'active_seats' => $activeSeats,
                'kuota_maks' => (int) $cls->kuota_maks,
            ];
        }

        usort($rows, fn ($a, $b) => $b['count'] <=> $a['count']);

        $totalDemand = array_sum(array_column($rows, 'count'));
        $classCount = count($rows);

        if ($classCount === 0 || $totalDemand === 0) {
            return [
                'mode' => $mode,
                'periode_bulan' => $periodeBulan,
                'state' => 'empty',
                'rows' => $rows,
                'top' => [],
                'bottom' => [],
                'max_count' => 0,
                'message' => 'Belum ada pengajuan pada periode ini.',
            ];
        }

        if ($classCount === 1) {
            return [
                'mode' => $mode,
                'periode_bulan' => $periodeBulan,
                'state' => 'single',
                'rows' => $rows,
                'top' => [$rows[0]],
                'bottom' => [],
                'max_count' => $rows[0]['count'],
                'message' => 'Hanya terdapat satu kelas dibuka sehingga peringkat tidak ditampilkan.',
            ];
        }

        $maxVal = $rows[0]['count'];
        $minVal = $rows[$classCount - 1]['count'];
        $top = array_values(array_filter($rows, fn ($r) => $r['count'] === $maxVal));
        $bottom = array_values(array_filter($rows, fn ($r) => $r['count'] === $minVal));
        $allTied = ($maxVal === $minVal);

        return [
            'mode' => $mode,
            'periode_bulan' => $periodeBulan,
            'state' => $allTied ? 'all_tied' : 'ranked',
            'rows' => $rows,
            'top' => $top,
            'bottom' => $allTied ? [] : $bottom,
            'max_count' => max(1, $maxVal),
            'is_top_tied' => count($top) > 1,
            'is_bottom_tied' => count($bottom) > 1,
            'message' => $allTied ? 'Seluruh kelas memiliki jumlah peminat yang sama (seri).' : null,
        ];
    }
}
