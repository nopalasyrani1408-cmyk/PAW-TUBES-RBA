<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\Expense;
use App\Services\FinancialReportService;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(
        private FinancialReportService $reportService
    ) {}

    public function index(Request $request)
    {
        $validated = $request->validate([
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
        ], [
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
        ]);

        $report = $this->reportService->build(
            $validated['tanggal_mulai'] ?? null,
            $validated['tanggal_selesai'] ?? null
        );

        $paidBillingsForRefund = Billing::with('student')
            ->where('status', 'lunas')
            ->whereNull('cancelled_at')
            ->latest('tanggal_bayar')
            ->take(30)
            ->get();

        $categories = Expense::CATEGORIES;
        $monthlyTrend = $this->reportService->monthlyTrend(6);
        $tutorHonorSummary = $this->reportService->tutorHonorSummary(
            $report['tanggal_mulai'],
            $report['tanggal_selesai']
        );

        return view('pemilik.reports.index', compact(
            'report',
            'paidBillingsForRefund',
            'categories',
            'monthlyTrend',
            'tutorHonorSummary'
        ));
    }

    public function exportCsv(Request $request)
    {
        $validated = $request->validate([
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
        ]);

        $report = $this->reportService->build(
            $validated['tanggal_mulai'] ?? null,
            $validated['tanggal_selesai'] ?? null
        );

        $fileName = 'Laporan_Kas_RBA_' . $report['tanggal_mulai'] . '_sd_' . $report['tanggal_selesai'] . '.csv';

        return response()->streamDownload(function () use ($report) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [
                'Tanggal',
                'Referensi',
                'Jenis',
                'Kategori',
                'Program / Tentor',
                'Nominal (Rp)',
                'Catatan',
            ]);

            foreach ($report['ledger_rows'] as $row) {
                fputcsv($handle, [
                    $row['tanggal'],
                    $row['referensi'],
                    $row['jenis'],
                    $row['kategori'],
                    $row['program'],
                    $row['nominal'],
                    $row['catatan'],
                ]);
            }

            fputcsv($handle, []);
            fputcsv($handle, ['RINGKASAN BASIS KAS (WIB)', $report['tanggal_mulai'] . ' s.d. ' . $report['tanggal_selesai']]);
            fputcsv($handle, ['Pemasukan Bruto (Lunas)', '', '', '', '', $report['pemasukan_bruto'], '']);
            fputcsv($handle, ['Pengembalian / Koreksi Dana', '', '', '', '', -1 * $report['total_koreksi'], '']);
            fputcsv($handle, ['Total Pengeluaran', '', '', '', '', -1 * $report['total_pengeluaran'], '']);
            fputcsv($handle, [$report['label_hasil'], '', '', '', '', $report['laba_bersih'], '']);
            fputcsv($handle, ['Informasi Terpisah: Tagihan Aktif Belum Lunas', '', '', '', '', $report['total_belum_lunas'], $report['count_belum_lunas'] . ' tagihan (tidak dihitung di laba kas)']);

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportPdf(Request $request)
    {
        $validated = $request->validate([
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
        ]);

        $report = $this->reportService->build(
            $validated['tanggal_mulai'] ?? null,
            $validated['tanggal_selesai'] ?? null
        );

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pemilik.reports.pdf', compact('report'))
                ->setPaper('a4', 'landscape');
            return $pdf->download('Laporan_Kas_RBA_' . now()->format('Ymd_His') . '.pdf');
        }

        return view('pemilik.reports.pdf', compact('report'));
    }
}
