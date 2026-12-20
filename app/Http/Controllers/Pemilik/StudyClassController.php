<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\StudyClass;
use Illuminate\Http\Request;

class StudyClassController extends Controller
{
    public function index()
    {
        $classes = StudyClass::with('program')->latest()->get();
        $programs = Program::where('status_aktif', true)->get();
        return view('pemilik.classes.index', compact('classes', 'programs'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'program_id'  => 'required|exists:programs,id',
            'nama_kelas'  => 'required|string|max:255',
            'nama_tentor' => 'required|string|max:255',
            'jadwal_sesi' => 'required|in:Pagi (09.30-12.00),Sore Sesi 1 (16.30-18.00),Malam Sesi 2 (18.30-20.00),Fleksibel',
            'hari'        => 'required|string|max:100',
            'kuota_maks'  => 'required|integer|min:1|max:50',
        ], [
            'nama_kelas.required'  => 'Nama kelas wajib diisi.',
            'nama_tentor.required' => 'Nama tentor wajib diisi.',
            'kuota_maks.min'       => 'Kuota maksimal minimal 1 siswa.',
        ]);

        $validated['sisa_kuota'] = $validated['kuota_maks'];
        StudyClass::create($validated);

        return back()->with('success', 'Kelas belajar baru berhasil dibuat.');
    }

    public function destroy(StudyClass $class)
    {
        if ($class->enrollments()->exists()) {
            return back()->with('error', 'Kelas tidak dapat dihapus karena masih memiliki siswa terdaftar.');
        }
        $class->delete();
        return back()->with('success', 'Kelas berhasil dihapus.');
    }
}
