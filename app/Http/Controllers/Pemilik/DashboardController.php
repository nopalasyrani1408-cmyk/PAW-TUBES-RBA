<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\Student;
use App\Models\StudyClass;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $bulanIni = Carbon::now()->format('Y-m');

        $pemasukanBulanIni = Billing::where('periode_bulan', $bulanIni)
            ->where('status', 'lunas')
            ->sum('total_bayar');

        $totalTunggakan = Billing::whereIn('status', ['belum_lunas', 'menunggak', 'ditolak'])
            ->sum('total_bayar');

        $jumlahTagihanBelumLunas = Billing::whereIn('status', ['belum_lunas', 'menunggak', 'ditolak'])
            ->count();

        $menungguVerifikasi = Billing::where('status', 'menunggu_verifikasi')->count();

        $totalSiswaAktif = Student::where('status_aktif', true)->count();
        $classes = StudyClass::with('program')->get();
        $totalSisaKuota = $classes->sum('sisa_kuota');

        $tagihanTerbaru = Billing::with(['student', 'program'])
            ->latest()
            ->take(5)
            ->get();

        return view('pemilik.dashboard', compact(
            'pemasukanBulanIni',
            'totalTunggakan',
            'jumlahTagihanBelumLunas',
            'menungguVerifikasi',
            'totalSiswaAktif',
            'classes',
            'totalSisaKuota',
            'tagihanTerbaru'
        ));
    }
}
