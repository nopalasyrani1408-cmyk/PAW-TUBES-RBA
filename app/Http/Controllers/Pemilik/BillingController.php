<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Services\EmailNotificationService;
use App\Services\EnrollmentEligibilityService;
use App\Services\SppGenerationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BillingController extends Controller
{
    public function __construct(
        private EnrollmentEligibilityService $eligibilityService,
        private SppGenerationService $sppService,
        private EmailNotificationService $emailService
    ) {}

    public function index(Request $request)
    {
        $query = Billing::with(['student', 'program', 'enrollment.studyClass']);

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('kode_tagihan', 'like', "%{$search}%")
                  ->orWhere('receipt_number', 'like', "%{$search}%")
                  ->orWhereHas('student', fn ($qs) => $qs->where('nama_siswa', 'like', "%{$search}%"));
            });
        }

        if (in_array($request->status, ['lunas', 'belum_lunas'], true)) {
            $query->where('status', $request->status)->whereNull('cancelled_at');
        }

        if ($request->filled('process')) {
            $query->where('payment_process_status', $request->process);
        }

        if ($request->filled('program_id')) {
            $query->where('program_id', $request->program_id);
        }

        if ($request->boolean('show_cancelled')) {
            $query->whereNotNull('cancelled_at');
        } else {
            $query->whereNull('cancelled_at');
        }

        $sort = $request->get('sort', 'terbaru');
        match ($sort) {
            'terlama' => $query->oldest(),
            'nominal_terbesar' => $query->orderBy('total_bayar', 'desc'),
            'nominal_terkecil' => $query->orderBy('total_bayar', 'asc'),
            default => $query->latest(),
        };

        $billings = $query->paginate(12)->withQueryString();
        $programs = Program::all();

        return view('pemilik.billings.index', compact('billings', 'programs'));
    }

    public function create()
    {
        $students = Student::where('status_aktif', true)->orderBy('nama_siswa')->get();
        $programs = Program::where('status_aktif', true)->get();

        return view('pemilik.billings.create', compact('students', 'programs'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'program_id' => 'required|exists:programs,id',
            'periode_bulan' => 'required|date_format:Y-m',
            'biaya_modul' => 'nullable|numeric|min:0',
            'diskon' => 'nullable|numeric|min:0',
            'jatuh_tempo' => 'nullable|date',
            'catatan' => 'nullable|string|max:500',
        ], [
            'student_id.required' => 'Siswa wajib dipilih.',
            'program_id.required' => 'Program wajib dipilih.',
            'periode_bulan.required' => 'Periode bulan tagihan wajib diisi.',
        ]);

        $exists = Billing::where('student_id', $validated['student_id'])
            ->where('program_id', $validated['program_id'])
            ->where('periode_bulan', $validated['periode_bulan'])
            ->whereNull('cancelled_at')
            ->exists();

        if ($exists) {
            return back()
                ->withErrors(['periode_bulan' => 'Tagihan ganda terdeteksi: siswa ini sudah memiliki tagihan aktif untuk program dan bulan tersebut.'])
                ->withInput();
        }

        $student = Student::with('wali')->findOrFail($validated['student_id']);
        $program = Program::findOrFail($validated['program_id']);
        $hargaProgram = (int) $program->tarif;
        $biayaModul = (int) ($validated['biaya_modul'] ?? 0);
        $diskon = (int) ($validated['diskon'] ?? 0);
        $totalBayar = max(0, ($hargaProgram + $biayaModul) - $diskon);

        $kodeTagihan = $this->eligibilityService->generateInvoiceCode($validated['periode_bulan']);

        $enrollmentId = Enrollment::where('student_id', $student->id)
            ->where('program_id', $program->id)
            ->whereIn('status', ['aktif', 'disetujui'])
            ->latest()
            ->value('id');

        $dueDate = !empty($validated['jatuh_tempo'])
            ? $validated['jatuh_tempo']
            : Carbon::createFromFormat('Y-m', $validated['periode_bulan'])->startOfMonth()->day(min((int) ($student->tanggal_gajian_ortu ?: 1), 28))->toDateString();

        $billing = Billing::create([
            'kode_tagihan' => $kodeTagihan,
            'student_id' => $student->id,
            'program_id' => $program->id,
            'enrollment_id' => $enrollmentId,
            'created_by' => Auth::id(),
            'periode_bulan' => $validated['periode_bulan'],
            'jenis_tagihan' => 'spp_bulanan',
            'tanggal_terbit' => now()->toDateString(),
            'jatuh_tempo' => $dueDate,
            'harga_program' => $hargaProgram,
            'biaya_modul' => $biayaModul,
            'diskon' => $diskon,
            'total_bayar' => $totalBayar,
            'status' => 'belum_lunas',
            'payment_process_status' => 'belum_bayar',
            'catatan' => $validated['catatan'] ?? null,
        ]);

        if ($student->wali) {
            $nominal = 'Rp ' . number_format($totalBayar, 0, ',', '.');
            $this->emailService->send(
                eventKey: 'spp_published',
                recipientEmail: $student->wali->email,
                subject: "Tagihan SPP {$validated['periode_bulan']} Terbit ({$student->nama_siswa})",
                bodySummary: "Tagihan {$kodeTagihan} untuk {$student->nama_siswa} sebesar {$nominal} telah terbit. Status: Belum Lunas. Batas bayar: {$dueDate}.",
                actionUrl: route('wali.tagihan.show', $billing),
                actionLabel: 'Buka Tagihan',
                recipientUser: $student->wali,
                dedupeKey: "spp_manual:{$billing->id}"
            );
        }

        return redirect()->route('pemilik.billings.index')
            ->with('success', "Tagihan {$kodeTagihan} berhasil diterbitkan sebesar Rp " . number_format($totalBayar, 0, ',', '.'));
    }

    public function sppPreview(Request $request)
    {
        $periode = $request->query('periode_bulan', now()->addMonth()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $periode)) {
            $periode = now()->addMonth()->format('Y-m');
        }

        $preview = $this->sppService->preview($periode);

        return view('pemilik.billings.spp-preview', compact('preview', 'periode'));
    }

    public function sppPublish(Request $request)
    {
        $validated = $request->validate([
            'periode_bulan' => 'required|date_format:Y-m',
        ]);

        $res = $this->sppService->publish($validated['periode_bulan'], Auth::user());

        return redirect()->route('pemilik.billings.index')
            ->with('success', "Penerbitan SPP {$validated['periode_bulan']} selesai: {$res['created_count']} tagihan diterbitkan, {$res['skipped_count']} dilewati otomatis (berhenti / sudah ditagih / per sesi).");
    }

    public function sendH5Reminders(Request $request)
    {
        $asOf = $request->filled('tanggal_uji') ? Carbon::parse($request->input('tanggal_uji')) : now();
        $count = $this->sppService->sendH5Reminders($asOf);

        return back()->with('success', "Pemeriksaan pengingat H-5 selesai: {$count} email pengingat dikirim (tagihan Lunas, dibatalkan, atau sedang diperiksa dilewati otomatis).");
    }

    public function cancel(Request $request, Billing $billing)
    {
        $validated = $request->validate([
            'cancel_reason' => 'required|string|max:400',
        ], [
            'cancel_reason.required' => 'Alasan pembatalan tagihan wajib diisi agar dapat ditelusuri.',
        ]);

        if ($billing->isLunas()) {
            return back()->with('error', 'Tagihan yang sudah Lunas tidak dapat dibatalkan. Gunakan fitur Koreksi / Pengembalian Dana di Laporan Keuangan.');
        }

        $billing->update([
            'cancelled_at' => now(),
            'cancel_reason' => $validated['cancel_reason'],
            'cancelled_by' => Auth::id(),
            'payment_process_status' => 'dibatalkan',
        ]);

        AuditLog::record(Auth::id(), 'billing_cancelled', 'Billing', $billing->id, $validated['cancel_reason']);

        return back()->with('success', "Tagihan {$billing->kode_tagihan} diarsipkan sebagai dibatalkan dan tidak lagi memblokir pendaftaran.");
    }
}
