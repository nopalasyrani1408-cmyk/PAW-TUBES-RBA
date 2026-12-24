<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ClassMaterial;
use App\Models\Enrollment;
use App\Models\StudyClass;
use App\Models\Tutor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class AcademicResourceController extends Controller
{
    public function index()
    {
        $tutors = Tutor::orderByDesc('status_aktif')->orderBy('nama')->get();
        $classes = StudyClass::with('program')->orderBy('nama_kelas')->get();
        $materials = ClassMaterial::with(['studyClass.program', 'uploader'])->latest()->get();

        return view('pemilik.resources.index', compact('tutors', 'classes', 'materials'));
    }

    public function storeTutor(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:120',
            'spesialisasi' => 'nullable|string|max:120',
            'no_hp' => 'nullable|string|max:30',
            'tarif_default' => 'required|integer|min:0',
        ]);

        $tutor = Tutor::create($validated + ['status_aktif' => true]);
        AuditLog::record(Auth::id(), 'tutor_created', 'Tutor', $tutor->id, $tutor->nama);

        return back()->with('success', "Data tentor {$tutor->nama} berhasil ditambahkan.");
    }

    public function updateTutor(Request $request, Tutor $tutor)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:120',
            'spesialisasi' => 'nullable|string|max:120',
            'no_hp' => 'nullable|string|max:30',
            'tarif_default' => 'required|integer|min:0',
            'status_aktif' => 'required|boolean',
        ]);

        $tutor->update($validated);
        AuditLog::record(Auth::id(), 'tutor_updated', 'Tutor', $tutor->id, $tutor->nama);

        return back()->with('success', "Data tentor {$tutor->nama} berhasil diperbarui.");
    }

    public function destroyTutor(Tutor $tutor)
    {
        $tutor->delete();

        return back()->with('success', 'Data tentor berhasil dihapus.');
    }

    public function storeMaterial(Request $request)
    {
        $validated = $request->validate([
            'study_class_id' => 'required|exists:study_classes,id',
            'judul' => 'required|string|max:160',
            'deskripsi' => 'nullable|string|max:500',
            'file_materi' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:5120',
            'tautan_url' => 'nullable|url|max:255',
        ], [
            'file_materi.mimes' => 'Berkas materi harus berformat PDF, DOC, DOCX, JPG, atau PNG.',
            'file_materi.max' => 'Ukuran berkas materi maksimal 5 MB.',
        ]);

        if (!$request->hasFile('file_materi') && empty($validated['tautan_url'])) {
            return back()->withErrors(['tautan_url' => 'Unggah berkas materi atau isi tautan URL materi.'])->withInput();
        }

        $filePath = null;
        if ($request->hasFile('file_materi')) {
            $filePath = $request->file('file_materi')->store('class-materials', 'local');
        }

        $material = ClassMaterial::create([
            'study_class_id' => $validated['study_class_id'],
            'judul' => trim($validated['judul']),
            'deskripsi' => $validated['deskripsi'] ?? null,
            'file_path' => $filePath,
            'tautan_url' => $validated['tautan_url'] ?? null,
            'uploaded_by' => Auth::id(),
        ]);

        AuditLog::record(Auth::id(), 'material_uploaded', 'ClassMaterial', $material->id, $material->judul);

        return back()->with('success', "Materi \"{$material->judul}\" berhasil ditambahkan ke kelas.");
    }

    public function destroyMaterial(ClassMaterial $material)
    {
        if ($material->file_path && Storage::disk('local')->exists($material->file_path)) {
            Storage::disk('local')->delete($material->file_path);
        }
        $material->delete();

        return back()->with('success', 'Materi kelas berhasil dihapus.');
    }

    public function downloadMaterial(ClassMaterial $material)
    {
        $user = Auth::user();
        if (!$user) {
            abort(403);
        }

        // Only Pemilik or Wali with an active (paid) student in this class may download materials.
        if (!$user->isPemilik()) {
            $hasPaidAccess = Enrollment::where('study_class_id', $material->study_class_id)
                ->where('status', 'aktif')
                ->whereHas('student', fn ($q) => $q->where('user_id', $user->id))
                ->exists();

            if (!$hasPaidAccess) {
                abort(403, 'Materi hanya dapat diunduh oleh peserta aktif yang sudah Lunas.');
            }
        }

        if ($material->file_path && Storage::disk('local')->exists($material->file_path)) {
            return Storage::disk('local')->download($material->file_path);
        }

        if ($material->tautan_url) {
            return redirect()->away($material->tautan_url);
        }

        abort(404, 'Berkas materi tidak ditemukan.');
    }
}
