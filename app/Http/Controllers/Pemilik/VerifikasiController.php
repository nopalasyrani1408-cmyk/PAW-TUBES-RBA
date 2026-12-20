<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VerifikasiController extends Controller
{
    public function index(Request $request)
    {
        $query = Billing::with(['student', 'program']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $billings = $query->latest()->get();
        return view('pemilik.verifikasi', compact('billings'));
    }

    public function proses(Request $request, Billing $billing)
    {
        $request->validate([
            'aksi'    => 'required|in:terima,tolak',
            'catatan' => 'nullable|string|max:255',
        ]);

        $catatan = $request->filled('catatan') ? trim((string) $request->catatan) : null;

        if ($request->aksi === 'terima') {
            $billing->update([
                'status'        => 'lunas',
                'tanggal_bayar' => now()->toDateString(),
                'verified_by'   => Auth::id(),
                'catatan'       => $catatan ?? 'Pembayaran telah diverifikasi dan diterima oleh pemilik.',
            ]);
            return back()->with('success', "Tagihan {$billing->kode_tagihan} berhasil diverifikasi sebagai LUNAS.");
        }

        $billing->update([
            'status'      => 'ditolak',
            'verified_by' => Auth::id(),
            'catatan'     => $catatan ?? 'Bukti transfer ditolak/tidak terbaca. Silakan unggah ulang.',
        ]);

        return back()->with('error', "Bukti pembayaran {$billing->kode_tagihan} ditolak.");
    }
}
