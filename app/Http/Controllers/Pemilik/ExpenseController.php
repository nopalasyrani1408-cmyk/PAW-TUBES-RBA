<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CashCorrection;
use App\Models\ClassSession;
use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
        $validated['is_estimated_fee'] = false;
        $expense->update($validated);

        AuditLog::record(Auth::id(), 'expense_corrected', 'Expense', $expense->id, $validated['alasan_koreksi'], $old, [
            'tanggal_bayar' => $expense->tanggal_bayar->toDateString(),
            'kategori' => $expense->kategori,
            'nominal' => $expense->nominal,
            'uraian' => $expense->uraian,
        ]);

        return back()->with('success', 'Koreksi pengeluaran tersimpan beserta alasan dan riwayat perubahan.');
    }

    // Refunds linked to an invoice must reference a paid invoice and never exceed remaining refundable amount (RBA-37).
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

        $res = DB::transaction(function () use ($validated) {
            if (!empty($validated['billing_id'])) {
                $billing = Billing::lockForUpdate()->findOrFail((int) $validated['billing_id']);
                if (!$billing->isLunas() || $billing->isCancelled()) {
                    return ['ok' => false, 'message' => 'Pengembalian dana hanya dapat ditautkan ke tagihan aktif yang sudah Lunas.'];
                }

                $alreadyRefunded = (int) CashCorrection::where('billing_id', $billing->id)->sum('nominal');
                $remaining = max(0, (int) $billing->total_bayar - $alreadyRefunded);

                if ((int) $validated['nominal'] > $remaining) {
                    return [
                        'ok' => false,
                        'message' => 'Nominal pengembalian melebihi sisa dana yang dapat dikembalikan (tersisa Rp ' . number_format($remaining, 0, ',', '.') . ' dari Rp ' . number_format((int) $billing->total_bayar, 0, ',', '.') . ').',
                    ];
                }
            }

            $correction = CashCorrection::create($validated + ['created_by' => Auth::id()]);

            AuditLog::record(Auth::id(), 'cash_correction_created', 'CashCorrection', $correction->id, $correction->alasan, null, [
                'billing_id' => $correction->billing_id,
                'nominal' => $correction->nominal,
            ]);

            return ['ok' => true, 'correction' => $correction];
        });

        if (!$res['ok']) {
            return back()->withErrors(['nominal' => $res['message']])->withInput();
        }

        return back()->with('success', 'Koreksi / pengembalian dana sebesar Rp ' . number_format($res['correction']->nominal, 0, ',', '.') . ' dicatat sebagai pengurang pemasukan.');
    }

    public function cancel(Request $request, Expense $expense)
    {
        $validated = $request->validate([
            'cancel_reason' => 'required|string|max:400',
        ], [
            'cancel_reason.required' => 'Alasan pembatalan pengeluaran wajib diisi.',
        ]);

        $cancelledNow = DB::transaction(function () use ($expense, $validated) {
            $locked = Expense::lockForUpdate()->findOrFail($expense->id);
            if ($locked->isCancelled()) {
                return false;
            }

            $locked->update([
                'cancelled_at' => now(),
                'cancel_reason' => trim($validated['cancel_reason']),
                'cancelled_by' => Auth::id(),
            ]);

            // Sync linked session honor flag so cancelled honor becomes payable again (RBA-25).
            if ($locked->class_session_id) {
                $session = ClassSession::lockForUpdate()->find($locked->class_session_id);
                if ($session && (int) $session->honor_expense_id === (int) $locked->id) {
                    $session->update([
                        'honor_dibayar' => false,
                        'honor_expense_id' => null,
                        'honor_terutang' => (bool) $session->sesi_dihitung,
                    ]);
                }
            }

            AuditLog::record(Auth::id(), 'expense_cancelled', 'Expense', $locked->id, $validated['cancel_reason'], [
                'nominal' => $locked->nominal,
                'uraian' => $locked->uraian,
                'class_session_id' => $locked->class_session_id,
            ]);

            return true;
        });

        if (!$cancelledNow) {
            return back()->with('error', 'Pengeluaran ini sudah dibatalkan sebelumnya.');
        }

        return back()->with('success', 'Pengeluaran dibatalkan dan dikeluarkan dari perhitungan laba bersih (tetap tercatat di riwayat aktivitas).');
    }
}
