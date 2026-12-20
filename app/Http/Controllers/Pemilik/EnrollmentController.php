<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\StudyClass;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EnrollmentController extends Controller
{
    public function index()
    {
        $enrollments = Enrollment::with(['student', 'program', 'studyClass'])->latest()->get();
        $classes = StudyClass::with('program')->orderBy('nama_kelas')->get();

        return view('pemilik.enrollments.index', compact('enrollments', 'classes'));
    }

    public function assignClass(Request $request, Enrollment $enrollment)
    {
        $request->validate([
            'study_class_id' => 'required|exists:study_classes,id',
        ], [
            'study_class_id.required' => 'Silakan pilih kelas tujuan.',
        ]);

        $targetClass = StudyClass::findOrFail($request->study_class_id);

        if ($targetClass->program_id !== $enrollment->program_id) {
            return back()->with('error', 'Kelas tujuan tidak sesuai dengan program yang didaftarkan siswa.');
        }

        if ($enrollment->study_class_id === $targetClass->id) {
            if ($enrollment->status !== 'aktif') {
                $enrollment->update(['status' => 'aktif']);
            }
            return back()->with('success', "Siswa {$enrollment->student->nama_siswa} sudah terdaftar di kelas {$targetClass->nama_kelas}.");
        }

        $assigned = DB::transaction(function () use ($enrollment, $targetClass) {
            $lockedTarget = StudyClass::lockForUpdate()->find($targetClass->id);
            if (!$lockedTarget || $lockedTarget->sisa_kuota <= 0) {
                return false;
            }

            if ($enrollment->study_class_id) {
                $oldClass = StudyClass::lockForUpdate()->find($enrollment->study_class_id);
                if ($oldClass && $oldClass->sisa_kuota < $oldClass->kuota_maks) {
                    $oldClass->increment('sisa_kuota');
                }
            }

            $lockedTarget->decrement('sisa_kuota');

            $enrollment->update([
                'study_class_id' => $lockedTarget->id,
                'status'         => 'aktif',
            ]);

            return true;
        });

        if (!$assigned) {
            return back()->with('error', 'Kuota kelas tujuan sudah penuh!');
        }

        return back()->with('success', "Siswa {$enrollment->student->nama_siswa} berhasil ditempatkan di kelas {$targetClass->nama_kelas}.");
    }
}
