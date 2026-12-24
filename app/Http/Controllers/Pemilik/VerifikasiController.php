<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\PaymentAttempt;
use App\Services\BillingSettlementService;
use App\Services\EmailNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class VerifikasiController extends Controller
{
    public function __construct(
        private BillingSettlementService $settlementService,
        private EmailNotificationService $emailService
    ) {}

    public function index(Request $request)
    {
        $query = Billing::with(['student.wali', 'program', 'paymentAttempts'])
            ->whereNull('cancelled_at');

        if (in_array($request->status, ['lunas', 'belum_lunas'], true)) {
            $query->where('status', $request->status);
        }

        if ($request->filled('process')) {
            $query->where('payment_process_status', $request->process);
        }

        $billings = $query->orderByRaw("CASE WHEN payment_process_status = 'perlu_pemeriksaan_selisih' THEN 0 WHEN payment_process_status = 'bukti_sedang_diperiksa' THEN 1 ELSE 2 END")
            ->latest('updated_at')
            ->get();

        $reviewAttempts = PaymentAttempt::with(['billing.student', 'billing.program'])
            ->where('status', 'needs_review')
            ->latest()
            ->get();

        return view('pemilik.verifikasi', compact('billings', 'reviewAttempts'));
    }

    public function proses(Request $request, Billing $billing)
    {
        $validated = $request->validate([
            'aksi' => 'required|in:terima,tolak',
            'bank_mutation_ref' => 'nullable|string|max:120',
            'catatan' => 'nullable|string|max:400',
        ]);

        $catatan = $request->filled('catatan') ? trim((string) $request->catatan) : null;
        $mutationRef = $request->filled('bank_mutation_ref') ? trim((string) $request->bank_mutation_ref) : null;
        $latestTransfer = $billing->paymentAttempts()->where('method', 'transfer_bank')->first();

        if ($validated['aksi'] === 'terima') {
            $settled = $this->settlementService->settle(
                billing: $billing,
                method: 'transfer_bank',
                attempt: $latestTransfer,
                verifiedBy: Auth::id(),
                mutationRef: $mutationRef ?: 'MUTASI-TERVERIFIKASI',
                note: $catatan ?: 'Pembayaran telah diverifikasi sesuai mutasi rekening oleh pemilik.'
            );

            return back()->with('success', "Tagihan {$settled->kode_tagihan} terkonfirmasi Lunas. Kuitansi {$settled->receipt_number} telah diterbitkan dan dikirim ke email wali.");
        }

        // Rejecting transfer proof requires a clear reason so Wali can fix and re-upload (FR-08, U16).
        if (!$catatan) {
            return back()->with('error', 'Alasan penolakan bukti wajib diisi (misalnya bukti buram atau nominal selisih).');
        }

        if ($latestTransfer) {
            $latestTransfer->update([
                'status' => 'rejected',
                'rejection_reason' => $catatan,
                'verified_by' => Auth::id(),
            ]);
        }

        $billing->update([
            'status' => 'belum_lunas',
            'payment_process_status' => 'bukti_ditolak',
            'verified_by' => Auth::id(),
            'rejection_reason' => $catatan,
            'catatan' => $catatan,
        ]);

        AuditLog::record(Auth::id(), 'transfer_proof_rejected', 'Billing', $billing->id, $catatan);

        $wali = $billing->student?->wali;
        if ($wali) {
            $this->emailService->send(
                eventKey: 'transfer_proof_rejected',
                recipientEmail: $wali->email,
                subject: "Bukti Transfer Perlu Diperbaiki ({$billing->kode_tagihan})",
                bodySummary: "Bukti transfer untuk tagihan {$billing->kode_tagihan} ({$billing->student->nama_siswa}) ditolak oleh Pemilik.\nAlasan: {$catatan}.\nSilakan unggah ulang bukti yang jelas melalui tombol Perbaiki Bukti (berkas tidak dilampirkan di email).",
                actionUrl: route('wali.tagihan.transfer', $billing),
                actionLabel: 'Perbaiki Bukti',
                recipientUser: $wali
            );
        }

        return back()->with('error', "Bukti pembayaran {$billing->kode_tagihan} ditolak dengan alasan tercatat dan email pemberitahuan telah dikirim.");
    }

    public function viewProof(Billing $billing)
    {
        $path = $billing->bukti_transfer;
        if (!$path) {
            abort(404);
        }

        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->response($path);
        }

        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->response($path);
        }

        abort(404);
    }
}
