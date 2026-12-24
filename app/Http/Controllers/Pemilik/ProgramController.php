<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Program;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProgramController extends Controller
{
    public function index()
    {
        $programs = Program::withCount('studyClasses')->orderBy('id')->get();

        return view('pemilik.programs.index', compact('programs'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_program' => 'required|string|max:255',
            'jenis_program' => 'required|in:Reguler,Private,Private Online,Home Visit,Bimba',
            'tarif' => 'required|numeric|min:0',
            'tarif_min' => 'nullable|numeric|min:0',
            'tarif_max' => 'nullable|numeric|min:0',
            'satuan_tarif' => 'required|in:per_bulan,per_pertemuan',
            'jumlah_pertemuan' => 'nullable|integer|min:1|max:31',
            'biaya_modul_opsional' => 'nullable|numeric|min:0',
            'butuh_penawaran' => 'nullable|boolean',
            'butuh_alamat' => 'nullable|boolean',
            'deskripsi' => 'nullable|string',
            'aturan_ganti_hari' => 'nullable|string',
        ], [
            'nama_program.required' => 'Nama program wajib diisi.',
            'tarif.required' => 'Tarif program wajib diisi.',
        ]);

        $validated['status_aktif'] = true;
        $validated['jumlah_pertemuan'] = $validated['jumlah_pertemuan'] ?? 8;
        $validated['biaya_modul_opsional'] = (int) ($validated['biaya_modul_opsional'] ?? 0);
        $validated['butuh_penawaran'] = (bool) ($validated['butuh_penawaran'] ?? false);
        $validated['butuh_alamat'] = (bool) ($validated['butuh_alamat'] ?? false);

        $program = Program::create($validated);
        AuditLog::record(Auth::id(), 'program_created', 'Program', $program->id);

        return back()->with('success', 'Program belajar baru berhasil ditambahkan.');
    }

    public function update(Request $request, Program $program)
    {
        $validated = $request->validate([
            'nama_program' => 'required|string|max:255',
            'jenis_program' => 'required|in:Reguler,Private,Private Online,Home Visit,Bimba',
            'tarif' => 'required|numeric|min:0',
            'satuan_tarif' => 'required|in:per_bulan,per_pertemuan',
            'biaya_modul_opsional' => 'nullable|numeric|min:0',
            'deskripsi' => 'nullable|string',
            'aturan_ganti_hari' => 'nullable|string',
            'status_aktif' => 'required|boolean',
        ]);

        $old = ['tarif' => $program->tarif, 'status_aktif' => $program->status_aktif];
        $program->update($validated);
        AuditLog::record(Auth::id(), 'program_updated', 'Program', $program->id, null, $old, [
            'tarif' => $program->tarif,
            'status_aktif' => $program->status_aktif,
        ]);

        return back()->with('success', 'Data program berhasil diperbarui.');
    }

    public function destroy(Program $program)
    {
        if ($program->billings()->exists() || $program->enrollments()->exists()) {
            return back()->with('error', 'Program tidak dapat dihapus karena terhubung ke transaksi. Nonaktifkan saja bila tidak lagi dibuka.');
        }

        $program->delete();

        return back()->with('success', 'Program berhasil dihapus.');
    }
}
