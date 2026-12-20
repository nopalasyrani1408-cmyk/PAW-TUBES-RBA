<?php

namespace App\Http\Controllers\Wali;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class PortalWaliController extends Controller
{
    public function dashboard()
    {
        $students = Student::where('user_id', Auth::id())
            ->with(['enrollments.program', 'enrollments.studyClass'])
            ->get();

        $studentIds = $students->pluck('id');
        $billings = Billing::whereIn('student_id', $studentIds)
            ->with(['student', 'program'])
            ->latest()
            ->get();

        return view('wali.dashboard', compact('students', 'billings'));
    }

    public function formDaftar()
    {
        $students = Student::where('user_id', Auth::id())->where('status_aktif', true)->get();
        $programs = Program::where('status_aktif', true)->get();

        return view('wali.daftar', compact('students', 'programs'));
    }

    public function storeDaftar(Request $request)
    {
        $validated = $request->validate([
            'student_id'   => 'required|exists:students,id',
            'program_id'   => 'required|exists:programs,id',
            'catatan_wali' => 'nullable|string|max:500',
        ], [
            'student_id.required' => 'Pilih nama anak Anda terlebih dahulu.',
            'program_id.required' => 'Pilih program belajar yang diinginkan.',
        ]);

        $student = Student::where('id', $validated['student_id'])
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $prefix = 'REG-' . now()->format('Ym') . '-';
        $lastNumber = Enrollment::where('kode_pendaftaran', 'like', $prefix . '%')
            ->pluck('kode_pendaftaran')
            ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
            ->max() ?? 0;

        $next = $lastNumber + 1;
        do {
            $kode = $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $next++;
        } while (Enrollment::where('kode_pendaftaran', $kode)->exists());

        Enrollment::create([
            'kode_pendaftaran' => $kode,
            'student_id'       => $student->id,
            'program_id'       => $validated['program_id'],
            'tanggal_daftar'   => now()->toDateString(),
            'status'           => 'menunggu_kelas',
            'catatan_wali'     => $validated['catatan_wali'] ?? null,
        ]);

        return redirect()->route('wali.dashboard')
            ->with('success', "Pendaftaran {$kode} berhasil dikirim! Menunggu penempatan kelas oleh Pemilik RBA.");
    }

    public function tagihan()
    {
        $studentIds = Student::where('user_id', Auth::id())->pluck('id');
        $billings = Billing::whereIn('student_id', $studentIds)
            ->with(['student', 'program'])
            ->latest()
            ->get();

        return view('wali.tagihan', compact('billings'));
    }

    public function uploadBukti(Request $request, Billing $billing)
    {
        $studentIds = Student::where('user_id', Auth::id())->pluck('id')->toArray();
        if (!in_array($billing->student_id, $studentIds)) {
            abort(403, 'Anda tidak berhak mengakses tagihan ini.');
        }

        if (!in_array($billing->status, ['belum_lunas', 'menunggak', 'ditolak'])) {
            return back()->with('error', 'Bukti transfer tidak dapat diunggah untuk status tagihan ini.');
        }

        $request->validate([
            'bukti_transfer' => 'required|image|mimes:jpg,jpeg,png|max:2048',
        ], [
            'bukti_transfer.required' => 'File foto bukti transfer wajib diunggah.',
            'bukti_transfer.image'    => 'File harus berupa gambar (JPG/PNG).',
            'bukti_transfer.max'      => 'Ukuran file maksimal 2 MB.',
        ]);

        if ($billing->bukti_transfer && Storage::disk('public')->exists($billing->bukti_transfer)) {
            Storage::disk('public')->delete($billing->bukti_transfer);
        }

        $path = $request->file('bukti_transfer')->store('bukti_transfer', 'public');

        $billing->update([
            'bukti_transfer' => $path,
            'status'         => 'menunggu_verifikasi',
        ]);

        return back()->with('success', "Bukti transfer untuk tagihan {$billing->kode_tagihan} berhasil diunggah. Menunggu verifikasi pemilik.");
    }
}
