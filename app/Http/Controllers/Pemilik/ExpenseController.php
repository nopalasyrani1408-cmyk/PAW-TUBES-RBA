<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CashCorrection;
use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ExpenseController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'tanggal_bayar' => 'required|date',
            'kategori' => 'required|in:honor,sewa,listrik,modul,biaya_pembayaran,biaya_lain',
            'nominal' => 'required|integer|min:1',
            'uraian' => 'required|string|max:500',
            'nama_tentor' => 'nullable|string|max:120',
            'jumlah_sesi' => 'nullable|integer|min:1|max:500',
            'tarif_per_sesi' => 'nullable|integer|min:0',
        ], [
            'nominal.min' => 'Nominal pengeluaran harus bernilai positif (lebih dari Rp 0).',
            'uraian.required' => 'Uraian pengeluaran wajib diisi.',
        ]);

        $validated['created_by'] = Auth::id();
        $expense = Expense::create($validated);

        AuditLog::record(Auth::id(), 'expense_created', 'Expense', $expense->id, $expense->uraian, null, [
            'kategori' => $expense->kategori,
            'nominal' => $expense->nominal,
        ]);

        return back()->with('success', 'Pengeluaran sebesar Rp ' . number_format($expense->nominal, 0, ',', '.') . ' berhasil dicatat ke laporan kas.');
    }

    // Editing a recorded expense requires an explicit audit reason (FR-15, U26).
    public function update(Request $request, Expense $expense)
    {
        $validated = $request->validate([
            'tanggal_bayar' => 'required|date',
            'kategori' => 'required|in:honor,sewa,listrik,modul,biaya_pembayaran,biaya_lain',
            'nominal' => 'required|integer|min:1',
            'uraian' => 'required|string|max:500',
            'alasan_koreksi' => 'required|string|max:400',
        ], [
            'alasan_koreksi.required' => 'Alasan koreksi wajib diisi saat mengubah angka pengeluaran yang sudah tercatat.',
        ]);

        $old = [
            'tanggal_bayar' => $expense->tanggal_bayar->toDateString(),
            'kategori' => $expense->kategori,
            'nominal' => $expense->nominal,
            'uraian' => $expense->uraian,
        ];

        $validated['updated_by'] = Auth::id();
        $expense->update($validated);

        AuditLog::record(Auth::id(), 'expense_corrected', 'Expense', $expense->id, $validated['alasan_koreksi'], $old, [
            'tanggal_bayar' => $expense->tanggal_bayar->toDateString(),
            'kategori' => $expense->kategori,
            'nominal' => $expense->nominal,
            'uraian' => $expense->uraian,
        ]);

        return back()->with('success', 'Koreksi pengeluaran tersimpan beserta alasan dan riwayat perubahan.');
    }

    public function storeCorrection(Request $request)
    {
        $validated = $request->validate([
            'billing_id' => 'nullable|exists:billings,id',
            'tanggal_koreksi' => 'required|date',
            'nominal' => 'required|integer|min:1',
            'alasan' => 'required|string|max:400',
        ], [
            'nominal.min' => 'Nominal pengembalian / koreksi harus lebih dari Rp 0.',
            'alasan.required' => 'Alasan pengembalian / koreksi dana wajib diisi.',
        ]);

        $validated['created_by'] = Auth::id();
        $correction = CashCorrection::create($validated);

        AuditLog::record(Auth::id(), 'cash_correction_created', 'CashCorrection', $correction->id, $correction->alasan, null, [
            'billing_id' => $correction->billing_id,
            'nominal' => $correction->nominal,
        ]);

        return back()->with('success', 'Koreksi / pengembalian dana sebesar Rp ' . number_format($correction->nominal, 0, ',', '.') . ' dicatat sebagai pengurang pemasukan.');
    }

    public function cancel(Request $request, Expense $expense)
    {
        $validated = $request->validate([
            'cancel_reason' => 'required|string|max:400',
        ], [
            'cancel_reason.required' => 'Alasan pembatalan pengeluaran wajib diisi.',
        ]);

        if ($expense->isCancelled()) {
            return back()->with('error', 'Pengeluaran ini sudah dibatalkan sebelumnya.');
        }

        $expense->update([
            'cancelled_at' => now(),
            'cancel_reason' => trim($validated['cancel_reason']),
            'cancelled_by' => Auth::id(),
        ]);

        AuditLog::record(Auth::id(), 'expense_cancelled', 'Expense', $expense->id, $validated['cancel_reason'], [
            'nominal' => $expense->nominal,
            'uraian' => $expense->uraian,
        ]);

        return back()->with('success', 'Pengeluaran dibatalkan dan dikeluarkan dari perhitungan laba bersih (tetap tercatat di riwayat aktivitas).');
    }
}
