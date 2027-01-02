<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClassWaitlist;
use App\Models\Student;
use App\Models\StudyClass;
use App\Support\RbaPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class StudentLifecycleService
{
    /**
     * Unified stop/deactivate logic shared by both Wali and Pemilik portals (RBA-19).
     * Future effective dates keep the student active until that date and only skip subsequent SPP.
     */
    public function stop(Student $student, string $effectiveDateStr, string $reason, int $actorId, string $source): array
    {
        $effectiveDate = Carbon::parse($effectiveDateStr, RbaPeriod::TIMEZONE)->startOfDay();
        $isImmediate = $effectiveDate->lte(RbaPeriod::now()->startOfDay());

        return DB::transaction(function () use ($student, $effectiveDate, $isImmediate, $reason, $actorId, $source) {
            $lockedStudent = Student::lockForUpdate()->findOrFail($student->id);

            $lockedStudent->update([
                'status_aktif' => !$isImmediate,
                'berhenti_at' => $effectiveDate->toDateString(),
                'alasan_berhenti' => trim($reason),
            ]);

            if ($isImmediate) {
                $affectedEnrollments = $lockedStudent->enrollments()
                    ->whereIn('status', ['draf', 'menunggu_persetujuan', 'menunggu_respons_wali', 'disetujui', 'aktif'])
                    ->get();

                $eligibilityService = app(EnrollmentEligibilityService::class);
                foreach ($affectedEnrollments as $enr) {
                    $oldStatus = $enr->status;
                    $enr->update([
                        'status' => in_array($oldStatus, ['aktif', 'disetujui'], true) ? 'berhenti' : 'dibatalkan',
                        'berhenti_at' => $effectiveDate->toDateString(),
                        'alasan_berhenti' => trim($reason),
                    ]);

                    if (in_array($oldStatus, ['draf', 'menunggu_persetujuan', 'menunggu_respons_wali'], true)) {
                        $eligibilityService->releasePromoAndCredit($enr, $actorId);
                    }

                    if ($enr->study_class_id) {
                        StudyClass::lockForUpdate()->find($enr->study_class_id)?->syncRemainingQuota();
                    }
                }

                ClassWaitlist::where('student_id', $lockedStudent->id)
                    ->where('status', 'menunggu')
                    ->update(['status' => 'dibatalkan']);
            }

            AuditLog::record(
                $actorId,
                'student_stopped',
                'Student',
                $lockedStudent->id,
                trim($reason) . " (sumber: {$source}, efektif: {$effectiveDate->toDateString()}, langsung: " . ($isImmediate ? 'ya' : 'terjadwal') . ')'
            );

            return [
                'immediate' => $isImmediate,
                'effective_date' => $effectiveDate->toDateString(),
                'message' => $isImmediate
                    ? "Status {$lockedStudent->nama_siswa} dicatat berhenti mulai {$effectiveDate->toDateString()}. Kursi kelas dilepaskan dan penerbitan SPP berikutnya dihentikan."
                    : "Status berhenti {$lockedStudent->nama_siswa} dijadwalkan mulai {$effectiveDate->toDateString()}. Kelas tetap aktif hingga tanggal tersebut dan SPP setelahnya akan dilewati otomatis.",
            ];
        });
    }

    public function reactivate(Student $student, int $actorId): void
    {
        $student->update([
            'status_aktif' => true,
            'berhenti_at' => null,
            'alasan_berhenti' => null,
        ]);

        AuditLog::record($actorId, 'student_reactivated', 'Student', $student->id, 'Profil siswa diaktifkan kembali tanpa mengambil ulang kursi lama.');
    }
}
