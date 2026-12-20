<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $query = Student::with('wali');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('nama_siswa', 'like', "%{$s}%")
                  ->orWhere('nis', 'like', "%{$s}%")
                  ->orWhere('nama_ortu', 'like', "%{$s}%");
            });
        }

        if ($request->filled('jenjang')) {
            $query->where('jenjang', $request->jenjang);
        }

        $students = $query->latest()->get();
        $walis = User::where('role', 'wali')->orderBy('name')->get();

        return view('pemilik.students.index', compact('students', 'walis'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id'             => 'nullable|exists:users,id',
            'nama_siswa'          => 'required|string|max:255',
            'jenjang'             => 'required|in:Bimba,SD,SMP,SMA',
            'asal_sekolah'        => 'nullable|string|max:255',
            'nama_ortu'           => 'required|string|max:255',
            'no_wa_ortu'          => 'required|string|max:20',
            'tanggal_gajian_ortu' => 'required|in:25,28,1,5',
            'alamat'              => 'nullable|string',
        ], [
            'nama_siswa.required' => 'Nama siswa wajib diisi.',
            'nama_ortu.required'  => 'Nama orang tua wajib diisi.',
            'no_wa_ortu.required' => 'Nomor WhatsApp orang tua wajib diisi.',
        ]);

        $prefix = 'RBA-' . date('Y') . '-';
        $lastNumber = Student::where('nis', 'like', $prefix . '%')
            ->pluck('nis')
            ->map(fn (string $nis) => (int) substr($nis, strlen($prefix)))
            ->max() ?? 0;

        $next = $lastNumber + 1;
        do {
            $nis = $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $next++;
        } while (Student::where('nis', $nis)->exists());

        $validated['nis'] = $nis;
        $validated['status_aktif'] = true;

        Student::create($validated);

        return back()->with('success', 'Data siswa baru berhasil ditambahkan.');
    }

    public function update(Request $request, Student $student)
    {
        $validated = $request->validate([
            'user_id'             => 'nullable|exists:users,id',
            'nama_siswa'          => 'required|string|max:255',
            'jenjang'             => 'required|in:Bimba,SD,SMP,SMA',
            'asal_sekolah'        => 'nullable|string|max:255',
            'nama_ortu'           => 'required|string|max:255',
            'no_wa_ortu'          => 'required|string|max:20',
            'tanggal_gajian_ortu' => 'required|in:25,28,1,5',
            'alamat'              => 'nullable|string',
            'status_aktif'        => 'required|boolean',
        ]);

        $student->update($validated);

        return back()->with('success', 'Data siswa berhasil diperbarui.');
    }

    public function destroy(Student $student)
    {
        if ($student->billings()->exists()) {
            return back()->with('error', 'Siswa tidak dapat dihapus karena sudah memiliki riwayat tagihan.');
        }

        // Release assigned class seats before cascade-deleting the student's enrollments.
        DB::transaction(function () use ($student) {
            $classIds = $student->enrollments()->whereNotNull('study_class_id')->pluck('study_class_id');
            foreach ($classIds as $classId) {
                $studyClass = StudyClass::lockForUpdate()->find($classId);
                if ($studyClass && $studyClass->sisa_kuota < $studyClass->kuota_maks) {
                    $studyClass->increment('sisa_kuota');
                }
            }

            $student->delete();
        });

        return back()->with('success', 'Data siswa berhasil dihapus.');
    }
}
