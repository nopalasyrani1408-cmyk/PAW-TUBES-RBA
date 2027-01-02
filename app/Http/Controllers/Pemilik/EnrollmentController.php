<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\ClassWaitlist;
use App\Models\Enrollment;
use App\Models\StudyClass;
use App\Models\TrialRequest;
use App\Services\EnrollmentEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EnrollmentController extends Controller
{
    public function __construct(
        private EnrollmentEligibilityService $eligibilityService
    ) {}

    public function index(Request $request)
    {
        $query = Enrollment::with(['student.wali', 'student.activeUnpaidBillings', 'program', 'studyClass', 'offeredStudyClass', 'billings']);

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('kode_pendaftaran', 'like', "%{$s}%")
                  ->orWhere('periode_bulan', 'like', "%{$s}%")
                  ->orWhereHas('student', fn ($sq) => $sq->where('nama_siswa', 'like', "%{$s}%"))
                  ->orWhereHas('studyClass', fn ($cq) => $cq->where('nama_kelas', 'like', "%{$s}%"));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Queue sorted oldest waiting first so longest-waiting families are reviewed first (FR-06).
        $enrollments = $query->orderByRaw("CASE WHEN status = 'menunggu_persetujuan' THEN 0 WHEN status = 'menunggu_respons_wali' THEN 1 ELSE 2 END")
            ->oldest()
            ->get();

        $classes = StudyClass::with('program')->where('status_terbit', 'dibuka')->orderBy('nama_kelas')->get();
        $trialRequests = TrialRequest::with('program')->orderByRaw("CASE WHEN status = 'menunggu' THEN 0 ELSE 1 END")->latest()->get();
        $waitlists = ClassWaitlist::with(['studyClass.program', 'student', 'user'])->orderByRaw("CASE WHEN status = 'menunggu' THEN 0 ELSE 1 END")->oldest()->get();

        $pendingCounts = [
            'pengajuan' => Enrollment::where('status', 'menunggu_persetujuan')->count(),
            'trial' => TrialRequest::where('status', 'menunggu')->count(),
            'waitlist' => ClassWaitlist::where('status', 'menunggu')->count(),
        ];

        return view('pemilik.enrollments.index', compact('enrollments', 'classes', 'trialRequests', 'waitlists', 'pendingCounts'));
    }

    public function updateTrialStatus(Request $request, TrialRequest $trialRequest)
    {
        $validated = $request->validate([
            'status' => 'required|in:menunggu,dijadwalkan,selesai,dibatalkan',
            'catatan_pemilik' => 'nullable|string|max:400',
        ]);

        $trialRequest->update($validated);

        return back()->with('success', "Status kelas percobaan {$trialRequest->nama_anak} diperbarui.");
    }

    public function updateWaitlistStatus(Request $request, ClassWaitlist $waitlist)
    {
        $validated = $request->validate([
            'status' => 'required|in:menunggu,dihubungi,terdaftar,dibatalkan',
        ]);

        $waitlist->update($validated);

        return back()->with('success', 'Status daftar tunggu berhasil diperbarui.');
    }

    public function approve(Request $request, Enrollment $enrollment)
    {
        $validated = $request->validate([
            'study_class_id' => 'nullable|exists:study_classes,id',
            'alasan_keputusan' => 'nullable|string|max:400',
        ]);

        $res = $this->eligibilityService->approve(
            owner: Auth::user(),
            enrollment: $enrollment,
            overrideClassId: !empty($validated['study_class_id']) ? (int) $validated['study_class_id'] : null,
            note: $validated['alasan_keputusan'] ?? null
        );

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function offerAlternative(Request $request, Enrollment $enrollment)
    {
        $validated = $request->validate([
            'offered_study_class_id' => 'nullable|exists:study_classes,id',
            'offered_tarif' => 'nullable|numeric|min:0',
            'offered_periode_bulan' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'jumlah_kunjungan' => 'nullable|integer|min:1|max:20',
            'offered_note' => 'required|string|max:400',
        ], [
            'offered_note.required' => 'Catatan alasan atau rincian tawaran alternatif wajib diisi.',
        ]);

        $altClass = !empty($validated['offered_study_class_id'])
            ? StudyClass::with('sessions')->findOrFail($validated['offered_study_class_id'])
            : null;

        $res = $this->eligibilityService->offerAlternative(
            owner: Auth::user(),
            enrollment: $enrollment,
            alternativeClass: $altClass,
            offeredTarif: isset($validated['offered_tarif']) ? (int) $validated['offered_tarif'] : null,
            note: $validated['offered_note'],
            offeredPeriode: $validated['offered_periode_bulan'] ?? null,
            jumlahKunjungan: isset($validated['jumlah_kunjungan']) ? (int) $validated['jumlah_kunjungan'] : null
        );

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function reject(Request $request, Enrollment $enrollment)
    {
        $validated = $request->validate([
            'alasan_keputusan' => 'required|string|max:400',
        ], [
            'alasan_keputusan.required' => 'Alasan penolakan wajib diisi agar keluarga dapat memilih kelas lain.',
        ]);

        $res = $this->eligibilityService->reject(Auth::user(), $enrollment, $validated['alasan_keputusan']);

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    // Moves an already-active student between classes using full eligibility validation (RBA-16).
    public function assignClass(Request $request, Enrollment $enrollment)
    {
        $request->validate([
            'study_class_id' => 'required|exists:study_classes,id',
        ], [
            'study_class_id.required' => 'Silakan pilih kelas tujuan.',
        ]);

        if ($enrollment->status === 'menunggu_persetujuan') {
            $res = $this->eligibilityService->approve(Auth::user(), $enrollment, (int) $request->study_class_id);
            return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
        }

        $targetClass = StudyClass::with('sessions')->findOrFail($request->study_class_id);
        if ((int) $enrollment->study_class_id === (int) $targetClass->id) {
            return back()->with('success', "Siswa {$enrollment->student->nama_siswa} sudah terdaftar di kelas {$targetClass->nama_kelas}.");
        }

        $moveResult = DB::transaction(function () use ($enrollment, $targetClass) {
            $lockedEnr = Enrollment::lockForUpdate()->with(['student', 'program'])->findOrFail($enrollment->id);
            $lockedTarget = StudyClass::lockForUpdate()->with('sessions')->findOrFail($targetClass->id);

            $err = $this->eligibilityService->validateClassCandidate($lockedEnr->student, $lockedEnr->program, $lockedTarget, $lockedEnr->id);
            if ($err !== null) {
                return $err;
            }

            $oldClassId = $lockedEnr->study_class_id;
            $lockedEnr->update([
                'study_class_id' => $lockedTarget->id,
            ]);

            if ($oldClassId) {
                StudyClass::lockForUpdate()->find($oldClassId)?->syncRemainingQuota();
            }
            $lockedTarget->syncRemainingQuota();

            return ['ok' => true, 'message' => "Siswa {$lockedEnr->student->nama_siswa} berhasil dipindahkan ke kelas {$lockedTarget->nama_kelas}."];
        });

        return back()->with($moveResult['ok'] ? 'success' : 'error', $moveResult['message']);
    }
}
