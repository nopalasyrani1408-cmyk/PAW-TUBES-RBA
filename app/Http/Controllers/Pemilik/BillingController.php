<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BillingController extends Controller
{
    public function index(Request $request)
    {
        $query = Billing::with(['student', 'program']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('kode_tagihan', 'like', "%{$search}%")
                  ->orWhereHas('student', function ($qs) use ($search) {
                      $qs->where('nama_siswa', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('program_id')) {
            $query->where('program_id', $request->program_id);
        }

        $sort = $request->get('sort', 'terbaru');
        match ($sort) {
            'terlama'          => $query->oldest(),
            'nominal_terbesar' => $query->orderBy('total_bayar', 'desc'),
            'nominal_terkecil' => $query->orderBy('total_bayar', 'asc'),
            default            => $query->latest(),
        };

        $billings = $query->paginate(10)->withQueryString();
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
            'student_id'    => 'required|exists:students,id',
            'program_id'    => 'required|exists:programs,id',
            'periode_bulan' => 'required|date_format:Y-m',
            'biaya_modul'   => 'nullable|numeric|min:0',
            'diskon'        => 'nullable|numeric|min:0',
            'catatan'       => 'nullable|string|max:500',
        ], [
            'student_id.required'    => 'Siswa wajib dipilih.',
            'program_id.required'    => 'Program wajib dipilih.',
            'periode_bulan.required' => 'Periode bulan tagihan wajib diisi.',
            'biaya_modul.numeric'    => 'Biaya modul harus berupa angka.',
            'diskon.numeric'         => 'Diskon harus berupa angka.',
        ]);

        $exists = Billing::where('student_id', $validated['student_id'])
            ->where('program_id', $validated['program_id'])
            ->where('periode_bulan', $validated['periode_bulan'])
            ->exists();

        if ($exists) {
            return back()
                ->withErrors(['periode_bulan' => 'Gagal! Tagihan ganda terdeteksi: siswa ini sudah memiliki tagihan untuk program dan bulan tersebut.'])
                ->withInput();
        }

        $program      = Program::findOrFail($validated['program_id']);
        $hargaProgram = $program->tarif;
        $biayaModul   = (int) ($validated['biaya_modul'] ?? 0);
        $diskon       = (int) ($validated['diskon'] ?? 0);
        $totalBayar   = max(0, ($hargaProgram + $biayaModul) - $diskon);

        $prefix = 'INV-' . str_replace('-', '', $validated['periode_bulan']) . '-';
        $lastNumber = Billing::where('kode_tagihan', 'like', $prefix . '%')
            ->pluck('kode_tagihan')
            ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        $next = $lastNumber + 1;
        do {
            $kodeTagihan = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (Billing::where('kode_tagihan', $kodeTagihan)->exists());

        $enrollmentId = Enrollment::where('student_id', $validated['student_id'])
            ->where('program_id', $validated['program_id'])
            ->latest()
            ->value('id');

        Billing::create([
            'kode_tagihan'   => $kodeTagihan,
            'student_id'     => $validated['student_id'],
            'program_id'     => $validated['program_id'],
            'enrollment_id'  => $enrollmentId,
            'created_by'     => Auth::id(),
            'periode_bulan'  => $validated['periode_bulan'],
            'tanggal_terbit' => now()->toDateString(),
            'harga_program'  => $hargaProgram,
            'biaya_modul'    => $biayaModul,
            'diskon'         => $diskon,
            'total_bayar'    => $totalBayar,
            'status'         => 'belum_lunas',
            'catatan'        => $validated['catatan'] ?? null,
        ]);

        return redirect()->route('pemilik.billings.index')
            ->with('success', "Tagihan {$kodeTagihan} berhasil diterbitkan sebesar Rp " . number_format($totalBayar, 0, ',', '.'));
    }
}
