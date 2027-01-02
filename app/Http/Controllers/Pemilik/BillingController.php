<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Services\BillingObligationService;
use App\Services\BillingSettlementService;
use App\Services\EmailNotificationService;
use App\Services\EnrollmentEligibilityService;
use App\Services\SppGenerationService;
use App\Support\RbaPeriod;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BillingController extends Controller
{
    public function __construct(
        private EnrollmentEligibilityService $eligibilityService,
        private BillingObligationService $obligationService,
        private BillingSettlementService $settlementService,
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
        $activeEnrollments = Enrollment::with(['student', 'program', 'studyClass'])
            ->where('status', 'aktif')
            ->orderByDesc('id')
            ->get();

        return view('pemilik.billings.create', compact('students', 'programs', 'activeEnrollments'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'program_id' => 'required|exists:programs,id',
            'enrollment_id' => 'nullable|exists:enrollments,id',
            'periode_bulan' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'biaya_modul' => 'nullable|numeric|min:0',
            'diskon' => 'nullable|numeric|min:0',
            'jatuh_tempo' => 'nullable|date',
            'catatan' => 'nullable|string|max:500',
        ], [
            'student_id.required' => 'Siswa wajib dipilih.',
            'program_id.required' => 'Program wajib dipilih.',
            'periode_bulan.required' => 'Periode bulan tagihan wajib diisi.',
            'periode_bulan.regex' => 'Format periode bulan tidak valid (gunakan YYYY-MM dengan bulan 01-12).',
        ]);

        $periode = $validated['periode_bulan'];
        $covered = $this->obligationService->isMonthCovered(
            (int) $validated['student_id'],
            (int) $validated['program_id'],
            $periode
        );

        if ($covered !== null) {
            return back()
                ->withErrors(['periode_bulan' => 'Tagihan ganda terdeteksi: ' . $covered['reason']])
                ->withInput();
        }

        $student = Student::with('wali')->findOrFail($validated['student_id']);
        $program = Program::findOrFail($validated['program_id']);

        // Match ONLY active enrollments (never unactivated approved reservations, RBA-04).
        $enrollment = null;
        if (!empty($validated['enrollment_id'])) {
            $enrollment = Enrollment::where('id', (int) $validated['enrollment_id'])
                ->where('student_id', $student->id)
                ->where('program_id', $program->id)
                ->where('status', 'aktif')
                ->first();

            if (!$enrollment) {
                return back()
                    ->withErrors(['enrollment_id' => 'Kepesertaan aktif tidak cocok dengan siswa dan program yang dipilih.'])
                    ->withInput();
            }
        } else {
            $periodEnd = RbaPeriod::parseMonth($periode)?->endOfMonth();
            $matches = Enrollment::where('student_id', $student->id)
                ->where('program_id', $program->id)
                ->where('status', 'aktif')
                ->get()
                ->filter(function (Enrollment $e) use ($periode, $periodEnd) {
                    $start = $this->obligationService->effectiveStartPeriod($e);
                    if ($start !== null && $periode < $start) {
                        return false;
                    }
                    if ($e->berhenti_at !== null && $periodEnd && $e->berhenti_at->lte($periodEnd)) {
                        return false;
                    }
                    return true;
                })
                ->values();

            if ($matches->count() > 1) {
                return back()
                    ->withErrors(['enrollment_id' => 'Ditemukan lebih dari satu kepesertaan aktif yang cocok. Pilih ID kepesertaan secara eksplisit agar tagihan tepat sasaran.'])
                    ->withInput();
            }

            $enrollment = $matches->first();
        }

        // Use agreed enrollment tariff when linked, not blindly overwriting with current catalog tariff (RBA-04).
        $hargaProgram = $enrollment
            ? $this->obligationService->agreedMonthlyTariff($enrollment)
            : (int) $program->tarif;
        $biayaModul = (int) ($validated['biaya_modul'] ?? 0);
        $diskon = (int) ($validated['diskon'] ?? 0);
        $totalBayar = max(0, ($hargaProgram + $biayaModul) - $diskon);

        $dueDate = !empty($validated['jatuh_tempo'])
            ? $validated['jatuh_tempo']
            : RbaPeriod::dueDateForPeriod($periode, (int) ($student->tanggal_gajian_ortu ?: 1))->toDateString();

        try {
            $billing = DB::transaction(function () use ($student, $program, $enrollment, $periode, $dueDate, $hargaProgram, $biayaModul, $diskon, $totalBayar, $validated) {
                $kodeTagihan = $this->eligibilityService->generateInvoiceCode($periode);
                $created = Billing::create([
                    'kode_tagihan' => $kodeTagihan,
                    'student_id' => $student->id,
                    'program_id' => $program->id,
                    'enrollment_id' => $enrollment?->id,
                    'created_by' => Auth::id(),
                    'periode_bulan' => $periode,
                    'jenis_tagihan' => 'spp_bulanan',
                    'tanggal_terbit' => RbaPeriod::now()->toDateString(),
                    'jatuh_tempo' => $dueDate,
                    'harga_program' => $hargaProgram,
                    'biaya_modul' => $biayaModul,
                    'diskon' => $diskon,
                    'total_bayar' => $totalBayar,
                    'status' => 'belum_lunas',
                    'payment_process_status' => 'belum_bayar',
                    'catatan' => $validated['catatan'] ?? null,
                ]);

                $this->obligationService->reserveAllocationsForBilling($created, $periode, 1);

                return $created;
            });
        } catch (QueryException) {
            return back()
                ->withErrors(['periode_bulan' => 'Tagihan ganda terdeteksi pada penyimpanan bersamaan.'])
                ->withInput();
        }

        if ($student->wali) {
            $nominal = 'Rp ' . number_format($totalBayar, 0, ',', '.');
            $this->emailService->send(
                eventKey: 'spp_published',
                recipientEmail: $student->wali->email,
                subject: "Tagihan SPP {$periode} Terbit ({$student->nama_siswa})",
                bodySummary: "Tagihan {$billing->kode_tagihan} untuk {$student->nama_siswa} sebesar {$nominal} telah terbit. Status: Belum Lunas. Batas bayar: {$dueDate}.",
                actionUrl: route('wali.tagihan.show', $billing),
                actionLabel: 'Buka Tagihan',
                recipientUser: $student->wali,
                dedupeKey: "spp_manual:{$billing->id}"
            );
        }

        return redirect()->route('pemilik.billings.index')
            ->with('success', "Tagihan {$billing->kode_tagihan} berhasil diterbitkan sebesar Rp " . number_format($totalBayar, 0, ',', '.'));
    }

    public function sppPreview(Request $request)
    {
        $raw = (string) $request->query('periode_bulan', RbaPeriod::nextMonth());
        $parsed = RbaPeriod::parseMonth($raw);
        $periode = $parsed ? $parsed->format('Y-m') : RbaPeriod::nextMonth();

        $preview = $this->sppService->preview($periode);

        return view('pemilik.billings.spp-preview', compact('preview', 'periode'));
    }

    public function sppPublish(Request $request)
    {
        $validated = $request->validate([
            'periode_bulan' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'snapshot_hash' => 'nullable|string|max:128',
        ], [
            'periode_bulan.regex' => 'Format periode bulan tidak valid.',
        ]);

        $res = $this->sppService->publish(
            $validated['periode_bulan'],
            Auth::user(),
            $validated['snapshot_hash'] ?? null
        );

        if (!$res['ok']) {
            return redirect()->route('pemilik.billings.spp.preview', ['periode_bulan' => $validated['periode_bulan']])
                ->with('error', $res['message']);
        }

        $msg = "Penerbitan SPP {$validated['periode_bulan']} selesai: {$res['created_count']} tagihan diterbitkan, {$res['skipped_count']} dilewati otomatis.";
        if (($res['review_count'] ?? 0) > 0) {
            $msg .= " {$res['review_count']} baris ditahan untuk tinjauan manual.";
        }

        return redirect()->route('pemilik.billings.index')->with('success', $msg);
    }

    public function sendH5Reminders(Request $request)
    {
        $asOf = $request->filled('tanggal_uji') ? Carbon::parse($request->input('tanggal_uji'), RbaPeriod::TIMEZONE) : null;
        $count = $this->sppService->sendH5Reminders($asOf);

        return back()->with('success', "Pemeriksaan pengingat H-5 selesai: {$count} email pengingat dikirim (tagihan Lunas, dibatalkan, atau sedang diperiksa dilewati otomatis).");
    }

    // Delegates to the exact same unified cancellation service used by Wali portal (RBA-06).
    public function cancel(Request $request, Billing $billing)
    {
        $validated = $request->validate([
            'cancel_reason' => 'required|string|max:400',
        ], [
            'cancel_reason.required' => 'Alasan pembatalan tagihan wajib diisi agar dapat ditelusuri.',
        ]);

        $result = $this->settlementService->cancelBilling($billing, Auth::id(), $validated['cancel_reason'], isOwner: true);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }
}
