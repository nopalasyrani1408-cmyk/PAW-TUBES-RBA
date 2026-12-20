<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    private function getFilteredData(Request $request)
    {
        $query = Billing::with(['student', 'program']);

        if ($request->filled('tanggal_mulai')) {
            $query->whereDate('tanggal_terbit', '>=', $request->tanggal_mulai);
        }

        if ($request->filled('tanggal_selesai')) {
            $query->whereDate('tanggal_terbit', '<=', $request->tanggal_selesai);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return $query->latest('tanggal_terbit')->get();
    }

    public function index(Request $request)
    {
        $billings = $this->getFilteredData($request);

        $totalSemua      = $billings->where('status', '!=', 'batal')->sum('total_bayar');
        $totalLunas      = $billings->where('status', 'lunas')->sum('total_bayar');
        $totalBelumLunas = $billings->whereIn('status', ['belum_lunas', 'menunggu_verifikasi', 'menunggak', 'ditolak'])->sum('total_bayar');

        return view('pemilik.reports.index', compact(
            'billings',
            'totalSemua',
            'totalLunas',
            'totalBelumLunas'
        ));
    }

    public function exportCsv(Request $request)
    {
        $billings = $this->getFilteredData($request);
        $fileName = 'Laporan_SPP_RBA_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($billings) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [
                'Kode Tagihan',
                'NIS',
                'Nama Siswa',
                'Jenjang',
                'Program Belajar',
                'Periode Bulan',
                'Tanggal Terbit',
                'Tarif Program',
                'Biaya Modul',
                'Diskon',
                'Total Bayar',
                'Status Pembayaran',
                'Tanggal Bayar'
            ]);

            foreach ($billings as $item) {
                fputcsv($handle, [
                    $item->kode_tagihan,
                    $item->student->nis ?? '-',
                    $item->student->nama_siswa ?? '-',
                    $item->student->jenjang ?? '-',
                    $item->program->nama_program ?? '-',
                    $item->periode_bulan,
                    $item->tanggal_terbit?->format('Y-m-d') ?? '-',
                    $item->harga_program,
                    $item->biaya_modul,
                    $item->diskon,
                    $item->total_bayar,
                    strtoupper(str_replace('_', ' ', $item->status)),
                    $item->tanggal_bayar?->format('Y-m-d') ?? '-',
                ]);
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportPdf(Request $request)
    {
        $billings   = $this->getFilteredData($request);
        $totalLunas = $billings->where('status', 'lunas')->sum('total_bayar');

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pemilik.reports.pdf', compact('billings', 'totalLunas'))
                ->setPaper('a4', 'landscape');
            return $pdf->download('Laporan_SPP_RBA_' . now()->format('Ymd_His') . '.pdf');
        }

        return view('pemilik.reports.pdf', compact('billings', 'totalLunas'));
    }
}
