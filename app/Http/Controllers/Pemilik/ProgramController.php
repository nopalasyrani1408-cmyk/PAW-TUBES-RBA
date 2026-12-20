<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Program;
use Illuminate\Http\Request;

class ProgramController extends Controller
{
    public function index()
    {
        $programs = Program::withCount('studyClasses')->latest()->get();
        return view('pemilik.programs.index', compact('programs'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_program'  => 'required|string|max:255',
            'jenis_program' => 'required|in:Reguler,Private,Private Online,Home Visit,Bimba',
            'tarif'         => 'required|numeric|min:0',
            'satuan_tarif'  => 'required|in:per_bulan,per_pertemuan',
            'deskripsi'     => 'nullable|string',
        ], [
            'nama_program.required' => 'Nama program wajib diisi.',
            'tarif.required'        => 'Tarif program wajib diisi.',
            'tarif.numeric'         => 'Tarif harus berupa angka.',
        ]);

        $validated['status_aktif'] = true;
        Program::create($validated);

        return back()->with('success', 'Program belajar baru berhasil ditambahkan.');
    }

    public function update(Request $request, Program $program)
    {
        $validated = $request->validate([
            'nama_program'  => 'required|string|max:255',
            'jenis_program' => 'required|in:Reguler,Private,Private Online,Home Visit,Bimba',
            'tarif'         => 'required|numeric|min:0',
            'satuan_tarif'  => 'required|in:per_bulan,per_pertemuan',
            'deskripsi'     => 'nullable|string',
            'status_aktif'  => 'required|boolean',
        ]);

        $program->update($validated);

        return back()->with('success', 'Data program berhasil diperbarui.');
    }

    public function destroy(Program $program)
    {
        if ($program->billings()->exists() || $program->enrollments()->exists()) {
            return back()->with('error', 'Program tidak dapat dihapus karena sedang digunakan pada transaksi.');
        }
        $program->delete();
        return back()->with('success', 'Program berhasil dihapus.');
    }
}
