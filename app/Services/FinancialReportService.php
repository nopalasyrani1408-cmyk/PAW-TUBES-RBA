<?php

namespace App\Services;

use App\Models\Billing;
use App\Models\CashCorrection;
use App\Models\Expense;
use App\Models\Student;
use Carbon\Carbon;

class FinancialReportService
{
    // Cash-basis WIB report shared identically across screen, CSV export, and PDF export (FR-15, U25-U26).
    public function build(?string $tanggalMulai = null, ?string $tanggalSelesai = null): array
    {
        $start = $tanggalMulai
            ? Carbon::parse($tanggalMulai)->startOfDay()
            : now()->startOfMonth()->startOfDay();
        $end = $tanggalSelesai
            ? Carbon::parse($tanggalSelesai)->endOfDay()
            : now()->endOfMonth()->endOfDay();

        $paidBillings = Billing::with(['student', 'program'])
            ->where('status', 'lunas')
            ->whereNull('cancelled_at')
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('paid_at', [$start, $end])
                  ->orWhere(function ($q2) use ($start, $end) {
                      $q2->whereNull('paid_at')
                         ->whereDate('tanggal_bayar', '>=', $start->toDateString())
                         ->whereDate('tanggal_bayar', '<=', $end->toDateString());
                  });
            })
            ->orderByDesc('tanggal_bayar')
            ->get();

        $corrections = CashCorrection::with(['billing.student', 'billing.program', 'creator'])
            ->whereDate('tanggal_koreksi', '>=', $start->toDateString())
            ->whereDate('tanggal_koreksi', '<=', $end->toDateString())
            ->orderByDesc('tanggal_koreksi')
            ->get();

        $expenses = Expense::with(['creator', 'updater'])
            ->whereNull('cancelled_at')
            ->whereDate('tanggal_bayar', '>=', $start->toDateString())
            ->whereDate('tanggal_bayar', '<=', $end->toDateString())
            ->orderByDesc('tanggal_bayar')
            ->get();

        $cancelledExpenses = Expense::with(['creator', 'updater'])
            ->whereNotNull('cancelled_at')
            ->whereDate('tanggal_bayar', '>=', $start->toDateString())
            ->whereDate('tanggal_bayar', '<=', $end->toDateString())
            ->orderByDesc('cancelled_at')
            ->get();

        // Active unpaid billings are tracked separately and never counted into cash net profit.
        $unpaidBillings = Billing::with(['student', 'program'])
            ->where('status', 'belum_lunas')
            ->whereNull('cancelled_at')
            ->orderBy('jatuh_tempo')
            ->get();

        $pemasukanBruto = (int) $paidBillings->sum('total_bayar');
        $totalKoreksi = (int) $corrections->sum('nominal');
        $totalPengeluaran = (int) $expenses->sum('nominal');
        $labaBersih = $pemasukanBruto - $totalKoreksi - $totalPengeluaran;
        $totalBelumLunas = (int) $unpaidBillings->sum('total_bayar');

        $ledgerRows = [];

        foreach ($paidBillings as $b) {
            $ledgerRows[] = [
                'tanggal' => ($b->paid_at ? $b->paid_at->format('Y-m-d') : ($b->tanggal_bayar?->format('Y-m-d') ?? '-')),
                'referensi' => $b->receipt_number ?: $b->kode_tagihan,
                'jenis' => 'Pemasukan',
                'kategori' => $b->payment_method === 'qris_midtrans' ? 'QRIS Midtrans' : 'Transfer Bank',
                'program' => $b->program->nama_program ?? '-',
                'nominal' => (int) $b->total_bayar,
                'catatan' => ($b->student->nama_siswa ?? '-') . " ({$b->kode_tagihan}, {$b->periode_bulan})",
            ];
        }

        foreach ($corrections as $c) {
            $ledgerRows[] = [
                'tanggal' => $c->tanggal_koreksi->format('Y-m-d'),
                'referensi' => $c->billing?->kode_tagihan ?? 'KOR-' . $c->id,
                'jenis' => 'Koreksi / Pengembalian',
                'kategori' => 'Pengurang Pemasukan',
                'program' => $c->billing?->program?->nama_program ?? '-',
                'nominal' => -1 * (int) $c->nominal,
                'catatan' => $c->alasan,
            ];
        }

        foreach ($expenses as $e) {
            $ledgerRows[] = [
                'tanggal' => $e->tanggal_bayar->format('Y-m-d'),
                'referensi' => 'EXP-' . str_pad((string) $e->id, 4, '0', STR_PAD_LEFT),
                'jenis' => 'Pengeluaran',
                'kategori' => $e->kategoriLabel(),
                'program' => $e->nama_tentor ? "Tentor: {$e->nama_tentor}" : '-',
                'nominal' => -1 * (int) $e->nominal,
                'catatan' => $e->uraian . ($e->alasan_koreksi ? " [Koreksi: {$e->alasan_koreksi}]" : ''),
            ];
        }

        usort($ledgerRows, fn ($a, $b) => strcmp($b['tanggal'], $a['tanggal']));

        return [
            'tanggal_mulai' => $start->toDateString(),
            'tanggal_selesai' => $end->toDateString(),
            'pemasukan_bruto' => $pemasukanBruto,
            'total_koreksi' => $totalKoreksi,
            'total_pengeluaran' => $totalPengeluaran,
            'laba_bersih' => $labaBersih,
            'is_rugi' => $labaBersih < 0,
            'label_hasil' => $labaBersih < 0 ? 'Rugi Bersih' : 'Laba Bersih',
            'total_belum_lunas' => $totalBelumLunas,
            'count_belum_lunas' => $unpaidBillings->count(),
            'paid_billings' => $paidBillings,
            'corrections' => $corrections,
            'expenses' => $expenses,
            'cancelled_expenses' => $cancelledExpenses,
            'unpaid_billings' => $unpaidBillings,
            'ledger_rows' => $ledgerRows,
        ];
    }

    public function monthlyTrend(int $months = 6): array
    {
        $rows = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $monthStart = now()->startOfMonth()->subMonths($i);
            $monthEnd = $monthStart->copy()->endOfMonth();

            $paid = (int) Billing::where('status', 'lunas')
                ->whereNull('cancelled_at')
                ->where(function ($q) use ($monthStart, $monthEnd) {
                    $q->whereBetween('paid_at', [$monthStart->copy()->startOfDay(), $monthEnd->copy()->endOfDay()])
                      ->orWhere(function ($q2) use ($monthStart, $monthEnd) {
                          $q2->whereNull('paid_at')
                             ->whereDate('tanggal_bayar', '>=', $monthStart->toDateString())
                             ->whereDate('tanggal_bayar', '<=', $monthEnd->toDateString());
                      });
                })
                ->sum('total_bayar');

            $corr = (int) CashCorrection::whereDate('tanggal_koreksi', '>=', $monthStart->toDateString())
                ->whereDate('tanggal_koreksi', '<=', $monthEnd->toDateString())
                ->sum('nominal');

            $exp = (int) Expense::whereNull('cancelled_at')
                ->whereDate('tanggal_bayar', '>=', $monthStart->toDateString())
                ->whereDate('tanggal_bayar', '<=', $monthEnd->toDateString())
                ->sum('nominal');

            $siswaBaru = Student::whereBetween('created_at', [$monthStart->copy()->startOfDay(), $monthEnd->copy()->endOfDay()])->count();
            $siswaBerhenti = Student::whereDate('berhenti_at', '>=', $monthStart->toDateString())
                ->whereDate('berhenti_at', '<=', $monthEnd->toDateString())
                ->count();

            $pemasukan = max(0, $paid - $corr);
            $rows[] = [
                'periode' => $monthStart->format('Y-m'),
                'label' => $monthStart->translatedFormat('M Y'),
                'pemasukan' => $pemasukan,
                'pengeluaran' => $exp,
                'laba_bersih' => $pemasukan - $exp,
                'siswa_baru' => $siswaBaru,
                'siswa_berhenti' => $siswaBerhenti,
            ];
        }

        return $rows;
    }

    public function tutorHonorSummary(?string $tanggalMulai = null, ?string $tanggalSelesai = null): array
    {
        $start = $tanggalMulai ? Carbon::parse($tanggalMulai)->toDateString() : now()->startOfMonth()->toDateString();
        $end = $tanggalSelesai ? Carbon::parse($tanggalSelesai)->toDateString() : now()->endOfMonth()->toDateString();

        $rows = Expense::whereNull('cancelled_at')
            ->where('kategori', 'honor')
            ->whereNotNull('nama_tentor')
            ->where('nama_tentor', '!=', '')
            ->whereDate('tanggal_bayar', '>=', $start)
            ->whereDate('tanggal_bayar', '<=', $end)
            ->get()
            ->groupBy(fn (Expense $e) => trim((string) $e->nama_tentor))
            ->map(function ($group, $nama) {
                return [
                    'nama_tentor' => $nama,
                    'total_sesi' => (int) $group->sum(fn ($e) => $e->jumlah_sesi ?: 1),
                    'total_honor' => (int) $group->sum('nominal'),
                    'jumlah_transaksi' => $group->count(),
                ];
            })
            ->sortByDesc('total_honor')
            ->values()
            ->all();

        return $rows;
    }
}
