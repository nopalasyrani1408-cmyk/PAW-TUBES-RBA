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
use Illuminate\Support\Facades\DB;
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

        $viewMode = $request->query('view', 'queue');
        $hasExplicitFilter = in_array($request->status, ['lunas', 'belum_lunas'], true) || $request->filled('process');

        if (in_array($request->status, ['lunas', 'belum_lunas'], true)) {
            $query->where('status', $request->status);
        }

        if ($request->filled('process')) {
            $query->where('payment_process_status', $request->process);
        } elseif (!$hasExplicitFilter && $viewMode === 'queue') {
            $query->whereIn('payment_process_status', ['bukti_sedang_diperiksa', 'perlu_pemeriksaan_selisih']);
        }

        $billings = $query->orderByRaw("CASE WHEN payment_process_status = 'perlu_pemeriksaan_selisih' THEN 0 WHEN payment_process_status = 'bukti_sedang_diperiksa' THEN 1 ELSE 2 END")
            ->latest('updated_at')
            ->get();

        $reviewAttempts = PaymentAttempt::with(['billing.student', 'billing.program'])
            ->where('status', 'needs_review')
            ->latest()
            ->get();

        $queueCount = Billing::whereNull('cancelled_at')
            ->whereIn('payment_process_status', ['bukti_sedang_diperiksa', 'perlu_pemeriksaan_selisih'])
            ->count();

        return view('pemilik.verifikasi', compact('billings', 'reviewAttempts', 'viewMode', 'queueCount'));
    }

    public function proses(Request $request, Billing $billing)
    {
        $validated = $request->validate([
            'aksi' => 'required|in:terima,tolak',
            'mode' => 'nullable|in:proof,manual',
            'payment_attempt_id' => 'nullable|integer',
            'locked_version' => 'nullable|integer',
            'bank_mutation_ref' => 'nullable|string|max:120',
            'catatan' => 'nullable|string|max:400',
        ]);

        $catatan = $request->filled('catatan') ? trim((string) $request->catatan) : null;
        $mutationRef = $request->filled('bank_mutation_ref') ? trim((string) $request->bank_mutation_ref) : null;
        $mode = $validated['mode'] ?? 'proof';
        $submittedAttemptId = isset($validated['payment_attempt_id']) ? (int) $validated['payment_attempt_id'] : null;
        $submittedVersion = isset($validated['locked_version']) ? (int) $validated['locked_version'] : null;

        // Pre-validate locked row state before settling or rejecting (RBA-07).
        $guard = DB::transaction(function () use ($billing, $validated, $mode, $submittedAttemptId, $submittedVersion, $mutationRef, $catatan) {
            $locked = Billing::lockForUpdate()->findOrFail($billing->id);

            if ($locked->isLunas()) {
                return ['ok' => false, 'message' => "Tagihan {$locked->kode_tagihan} sudah berstatus Lunas ({$locked->receipt_number}). Keputusan baru diabaikan agar histori tetap utuh."];
            }

            if ($locked->isCancelled()) {
                return ['ok' => false, 'message' => "Tagihan {$locked->kode_tagihan} sudah dibatalkan dan tidak dapat diproses."];
            }

            if ($submittedVersion !== null && (int) $locked->locked_version !== $submittedVersion) {
                return ['ok' => false, 'message' => 'Status tagihan sudah berubah di tab atau sesi lain. Muat ulang halaman sebelum memutuskan.'];
            }

            $latestTransfer = $locked->paymentAttempts()
                ->where('method', 'transfer_bank')
                ->where('status', 'pending')
                ->first();

            if ($submittedAttemptId !== null && (!$latestTransfer || (int) $latestTransfer->id !== $submittedAttemptId)) {
                return ['ok' => false, 'message' => 'Bukti transfer yang dibuka sudah digantikan bukti baru atau telah diputuskan. Muat ulang halaman.'];
            }

            if ($validated['aksi'] === 'terima') {
                if ($mode === 'manual' && empty($mutationRef)) {
                    return ['ok' => false, 'message' => 'Referensi mutasi bank wajib diisi untuk pencatatan pelunasan manual tanpa berkas bukti.'];
                }
                if ($mode === 'proof' && !$latestTransfer && empty($mutationRef)) {
                    return ['ok' => false, 'message' => 'Tidak ada berkas bukti menunggu pemeriksaan. Masukkan referensi mutasi bank untuk pencatatan manual.'];
                }
                return ['ok' => true, 'billing' => $locked, 'attempt' => $latestTransfer];
            }

            // Rejecting proof requires an explicit reason and must not target non-pending proofs.
            if (!$catatan) {
                return ['ok' => false, 'message' => 'Alasan penolakan bukti wajib diisi (misalnya bukti buram atau nominal selisih).'];
            }
            if (!$latestTransfer && $locked->payment_process_status !== 'bukti_sedang_diperiksa') {
                return ['ok' => false, 'message' => 'Tidak ada bukti transfer aktif yang sedang menunggu untuk ditolak.'];
            }

            if ($latestTransfer) {
                $latestTransfer->update([
                    'status' => 'rejected',
                    'rejection_reason' => $catatan,
                    'verified_by' => Auth::id(),
                ]);
            }

            $locked->update([
                'status' => 'belum_lunas',
                'payment_process_status' => 'bukti_ditolak',
                'locked_version' => ((int) $locked->locked_version) + 1,
                'verified_by' => Auth::id(),
                'rejection_reason' => $catatan,
                'catatan' => $catatan,
            ]);

            AuditLog::record(Auth::id(), 'transfer_proof_rejected', 'Billing', $locked->id, $catatan);

            return ['ok' => true, 'rejected' => true, 'billing' => $locked->fresh(['student.wali', 'program'])];
        });

        if (!$guard['ok']) {
            return back()->with('error', $guard['message']);
        }

        if (!empty($guard['rejected'])) {
            $bill = $guard['billing'];
            $wali = $bill->student?->wali;
            if ($wali) {
                $this->emailService->send(
                    eventKey: 'transfer_proof_rejected',
                    recipientEmail: $wali->email,
                    subject: "Bukti Transfer Perlu Diperbaiki ({$bill->kode_tagihan})",
                    bodySummary: "Bukti transfer untuk tagihan {$bill->kode_tagihan} ({$bill->student->nama_siswa}) ditolak oleh Pemilik.\nAlasan: {$catatan}.\nSilakan unggah ulang bukti yang jelas melalui tombol Perbaiki Bukti (berkas tidak dilampirkan di email).",
                    actionUrl: route('wali.tagihan.transfer', $bill),
                    actionLabel: 'Perbaiki Bukti',
                    recipientUser: $wali
                );
            }

            return back()->with('error', "Bukti pembayaran {$bill->kode_tagihan} ditolak dengan alasan tercatat dan email pemberitahuan telah dikirim.");
        }

        $settled = $this->settlementService->settle(
            billing: $guard['billing'],
            method: 'transfer_bank',
            attempt: $guard['attempt'],
            verifiedBy: Auth::id(),
            mutationRef: $mutationRef ?: 'MUTASI-TERVERIFIKASI',
            note: $catatan ?: 'Pembayaran telah diverifikasi sesuai mutasi rekening oleh pemilik.'
        );

        if (!$settled->isLunas()) {
            return back()->with('error', "Tagihan {$settled->kode_tagihan} tidak dapat langsung diaktifkan karena batas reservasi terlewati atau status konflik. Kasus masuk antrean Perlu Pemeriksaan Selisih.");
        }

        return back()->with('success', "Tagihan {$settled->kode_tagihan} terkonfirmasi Lunas. Kuitansi {$settled->receipt_number} telah diterbitkan dan dikirim ke email wali.");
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
