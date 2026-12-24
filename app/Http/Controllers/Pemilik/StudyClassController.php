<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\Program;
use App\Models\SessionAttendance;
use App\Models\SessionRequest;
use App\Models\StudyClass;
use App\Models\Tutor;
use App\Services\EmailNotificationService;
use App\Services\EnrollmentEligibilityService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudyClassController extends Controller
{
    public function __construct(
        private EnrollmentEligibilityService $eligibilityService,
        private EmailNotificationService $emailService
    ) {}

    public function index(Request $request)
    {
        $classes = StudyClass::with(['program', 'sessions', 'enrollments' => fn ($q) => $q->where('status', 'aktif')->with('student')])
            ->latest()
            ->get();

        $programs = Program::where('status_aktif', true)->orderBy('id')->get();
        $tutors = Tutor::where('status_aktif', true)->orderBy('nama')->get();

        $agendaQuery = ClassSession::with(['studyClass.program', 'studyClass.enrollments' => fn ($q) => $q->where('status', 'aktif')->with('student'), 'requests.student', 'attendances'])
            ->orderBy('tanggal')
            ->orderBy('jam_mulai');

        if ($request->filled('tanggal')) {
            $agendaQuery->whereDate('tanggal', $request->tanggal);
        }
        if ($request->filled('study_class_id')) {
            $agendaQuery->where('study_class_id', $request->study_class_id);
        }
        if ($request->filled('tentor')) {
            $agendaQuery->where('nama_tentor', 'like', '%' . trim((string) $request->tentor) . '%');
        }

        $sessions = $agendaQuery->take(40)->get();

        $pendingRequests = SessionRequest::with(['student', 'classSession.studyClass'])
            ->where('status', 'menunggu')
            ->oldest()
            ->get();

        return view('pemilik.classes.index', compact('classes', 'programs', 'tutors', 'sessions', 'pendingRequests'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'program_id' => 'required|exists:programs,id',
            'nama_kelas' => 'required|string|max:255',
            'jenjang' => 'nullable|in:Bimba,SD,SMP,SMA,Semua',
            'periode_bulan' => 'nullable|date_format:Y-m',
            'moda' => 'nullable|in:tatap_muka,online,home_visit',
            'ruang' => 'nullable|string|max:80',
            'nama_tentor' => 'required|string|max:255',
            'jadwal_sesi' => 'required|in:Pagi (09.30-12.00),Sore Sesi 1 (16.30-18.00),Malam Sesi 2 (18.30-20.00),Fleksibel',
            'jam_mulai' => 'nullable|date_format:H:i',
            'jam_selesai' => 'nullable|date_format:H:i|after:jam_mulai',
            'hari' => 'required|string|max:100',
            'kuota_maks' => 'required|integer|min:1|max:50',
            'status_terbit' => 'nullable|in:draf,dibuka,diarsipkan',
            'tautan_kelas' => 'nullable|string|max:255',
        ], [
            'nama_kelas.required' => 'Nama kelas wajib diisi.',
            'nama_tentor.required' => 'Nama tentor wajib diisi.',
            'jam_selesai.after' => 'Jam selesai harus setelah jam mulai.',
            'kuota_maks.min' => 'Kuota maksimal minimal 1 siswa.',
        ]);

        [$defaultStart, $defaultEnd] = match ($validated['jadwal_sesi']) {
            'Pagi (09.30-12.00)' => ['09:30', '12:00'],
            'Malam Sesi 2 (18.30-20.00)' => ['18:30', '20:00'],
            default => ['16:30', '18:00'],
        };

        $validated['jenjang'] = $validated['jenjang'] ?? 'SMP';
        $validated['periode_bulan'] = $validated['periode_bulan'] ?? now()->addMonth()->format('Y-m');
        $validated['moda'] = $validated['moda'] ?? 'tatap_muka';
        $validated['ruang'] = $validated['ruang'] ?? ($validated['moda'] === 'online' ? 'Online' : 'Ruang 1 RBA');
        $validated['jam_mulai'] = $validated['jam_mulai'] ?? $defaultStart;
        $validated['jam_selesai'] = $validated['jam_selesai'] ?? $defaultEnd;
        $validated['status_terbit'] = $validated['status_terbit'] ?? 'dibuka';
        $validated['sisa_kuota'] = $validated['kuota_maks'];

        $cls = StudyClass::create($validated);
        AuditLog::record(Auth::id(), 'class_created', 'StudyClass', $cls->id);

        return back()->with('success', "Kelas {$cls->nama_kelas} berhasil dibuat. Tambahkan tanggal sesi pertemuan agar tampil di pemilihan jadwal wali.");
    }

    public function update(Request $request, StudyClass $class)
    {
        $validated = $request->validate([
            'kuota_maks' => 'required|integer|min:1|max:50',
            'status_terbit' => 'required|in:draf,dibuka,diarsipkan',
            'nama_tentor' => 'nullable|string|max:255',
            'ruang' => 'nullable|string|max:80',
            'tautan_kelas' => 'nullable|string|max:255',
        ]);

        $occupied = $class->occupiedSeatsCount();
        if ((int) $validated['kuota_maks'] < $occupied) {
            return back()->with('error', "Kapasitas tidak boleh lebih kecil dari kursi aktif + reservasi sah ({$occupied} kursi).");
        }

        $class->update($validated);
        $class->syncRemainingQuota();
        AuditLog::record(Auth::id(), 'class_updated', 'StudyClass', $class->id);

        return back()->with('success', "Kelas {$class->nama_kelas} berhasil diperbarui.");
    }

    // Generates concrete meeting dates for a class and rejects room or tentor conflicts (FR-04, U06).
    public function generateSessions(Request $request, StudyClass $class)
    {
        $validated = $request->validate([
            'tanggal' => 'required|date',
            'jam_mulai' => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
            'mata_pelajaran' => 'required|string|max:120',
            'nama_tentor' => 'nullable|string|max:120',
            'ruang_atau_moda' => 'nullable|string|max:100',
            'jumlah_minggu' => 'nullable|integer|min:1|max:8',
            'honor_tentor' => 'nullable|integer|min:0',
        ], [
            'jam_selesai.after' => 'Jam selesai harus setelah jam mulai.',
        ]);

        $tentor = trim((string) (($validated['nama_tentor'] ?? null) ?: $class->nama_tentor));
        $ruang = trim((string) (($validated['ruang_atau_moda'] ?? null) ?: ($class->ruang ?: 'Ruang RBA')));
        $weeks = (int) ($validated['jumlah_minggu'] ?? 1);
        $honor = (int) ($validated['honor_tentor'] ?? 75000);
        $baseDate = Carbon::parse($validated['tanggal']);

        $datesToCreate = [];
        for ($i = 0; $i < $weeks; $i++) {
            $dateStr = $baseDate->copy()->addWeeks($i)->toDateString();
            $conflict = $this->eligibilityService->hasRoomOrTentorConflict(
                $dateStr,
                $validated['jam_mulai'],
                $validated['jam_selesai'],
                $tentor,
                $ruang
            );
            if ($conflict) {
                return back()->with('error', $conflict);
            }
            $datesToCreate[] = $dateStr;
        }

        foreach ($datesToCreate as $dateStr) {
            ClassSession::create([
                'study_class_id' => $class->id,
                'tanggal' => $dateStr,
                'jam_mulai' => $validated['jam_mulai'],
                'jam_selesai' => $validated['jam_selesai'],
                'mata_pelajaran' => $validated['mata_pelajaran'],
                'nama_tentor' => $tentor,
                'ruang_atau_moda' => $ruang,
                'status' => 'terjadwal',
                'honor_tentor' => $honor,
            ]);
        }

        return back()->with('success', count($datesToCreate) . " sesi pertemuan berhasil ditambahkan ke kelas {$class->nama_kelas}.");
    }

    // Handles unavailable tentor replacement or session date change with conflict prevention and targeted emails (FR-13, U22).
    public function replaceTentor(Request $request, ClassSession $session)
    {
        $validated = $request->validate([
            'nama_tentor_baru' => 'required|string|max:120',
            'tanggal_baru' => 'nullable|date',
            'jam_mulai_baru' => 'nullable|date_format:H:i',
            'jam_selesai_baru' => 'nullable|date_format:H:i|after:jam_mulai_baru',
            'catatan_perubahan' => 'required|string|max:400',
        ], [
            'nama_tentor_baru.required' => 'Nama tentor pengganti wajib diisi.',
            'catatan_perubahan.required' => 'Catatan alasan perubahan sesi wajib diisi.',
        ]);

        $newDate = ($validated['tanggal_baru'] ?? null) ?: $session->tanggal->toDateString();
        $newStart = ($validated['jam_mulai_baru'] ?? null) ?: $session->jam_mulai;
        $newEnd = ($validated['jam_selesai_baru'] ?? null) ?: $session->jam_selesai;
        $newTentor = trim($validated['nama_tentor_baru']);

        $conflict = $this->eligibilityService->hasRoomOrTentorConflict(
            $newDate,
            $newStart,
            $newEnd,
            $newTentor,
            $session->ruang_atau_moda,
            $session->id
        );

        if ($conflict) {
            return back()->with('error', $conflict);
        }

        $oldValues = [
            'tanggal' => $session->tanggal->toDateString(),
            'jam' => $session->jamRangeWib(),
            'nama_tentor' => $session->nama_tentor,
        ];

        $session->update([
            'tanggal' => $newDate,
            'jam_mulai' => $newStart,
            'jam_selesai' => $newEnd,
            'nama_tentor' => $newTentor,
            'status' => 'terjadwal',
            'catatan_perubahan' => $validated['catatan_perubahan'],
        ]);

        AuditLog::record(Auth::id(), 'session_updated', 'ClassSession', $session->id, $validated['catatan_perubahan'], $oldValues, [
            'tanggal' => $newDate,
            'jam' => $session->jamRangeWib(),
            'nama_tentor' => $newTentor,
        ]);

        // Notify only families with active/approved students in this exact class (FR-12, U22).
        $affectedEnrollments = Enrollment::with('student.wali')
            ->where('study_class_id', $session->study_class_id)
            ->whereIn('status', ['aktif', 'disetujui'])
            ->get();

        $notifiedUsers = [];
        foreach ($affectedEnrollments as $enr) {
            $wali = $enr->student?->wali;
            if (!$wali || in_array($wali->id, $notifiedUsers, true)) {
                continue;
            }
            $notifiedUsers[] = $wali->id;

            $this->emailService->send(
                eventKey: 'schedule_changed',
                recipientEmail: $wali->email,
                subject: "Perubahan Jadwal / Tentor ({$session->studyClass->nama_kelas})",
                bodySummary: "Sesi sebelumnya: {$oldValues['tanggal']} ({$oldValues['jam']}, {$oldValues['nama_tentor']}).\nSesi terbaru: {$newDate} ({$session->jamRangeWib()}, {$newTentor}).\nCatatan: {$validated['catatan_perubahan']}.",
                actionUrl: route('wali.jadwal'),
                actionLabel: 'Lihat Jadwal Kelas',
                recipientUser: $wali,
                dedupeKey: "schedchg:{$session->id}:{$wali->id}:" . now()->format('YmdHi')
            );
        }

        return back()->with('success', 'Perubahan sesi & tentor pengganti disimpan dan email dikirim hanya ke keluarga terdampak.');
    }

    public function cancelSession(Request $request, ClassSession $session)
    {
        $validated = $request->validate([
            'catatan_perubahan' => 'required|string|max:400',
        ], [
            'catatan_perubahan.required' => 'Alasan pembatalan sesi (misal libur nasional) wajib diisi.',
        ]);

        $session->update([
            'status' => 'dibatalkan',
            'sesi_dihitung' => false,
            'catatan_perubahan' => 'Sesi dibatalkan: ' . trim($validated['catatan_perubahan']),
        ]);

        $session->loadMissing('studyClass.enrollments.student.wali');
        $affectedWalis = $session->studyClass->enrollments
            ->whereIn('status', ['aktif', 'disetujui'])
            ->map(fn ($e) => $e->student?->wali)
            ->filter()
            ->unique('id');

        foreach ($affectedWalis as $wali) {
            $this->emailService->send(
                eventKey: 'session_cancelled',
                recipientEmail: $wali->email,
                subject: "Pembatalan Sesi {$session->studyClass->nama_kelas} ({$session->tanggal->translatedFormat('d M Y')})",
                bodySummary: "Pertemuan {$session->studyClass->nama_kelas} tanggal {$session->tanggal->translatedFormat('l, d F Y')} pukul {$session->jamRangeWib()} dibatalkan. Alasan: {$validated['catatan_perubahan']}.",
                actionUrl: route('wali.jadwal'),
                actionLabel: 'Lihat Jadwal',
                recipientUser: $wali,
                dedupeKey: "sesscancel:{$session->id}:{$wali->id}"
            );
        }

        AuditLog::record(Auth::id(), 'session_cancelled', 'ClassSession', $session->id, $validated['catatan_perubahan']);

        return back()->with('success', 'Sesi dibatalkan dan pemberitahuan email dikirim ke keluarga peserta.');
    }

    // Closes a meeting, logs attendance, and records tutor honor once (no double honor on replaced sessions, FR-13, U26).
    public function closeSession(Request $request, ClassSession $session)
    {
        $validated = $request->validate([
            'tentor_bertugas' => 'required|string|max:120',
            'sesi_dihitung' => 'required|boolean',
            'catat_honor' => 'nullable|boolean',
            'materi_harian' => 'nullable|string|max:500',
            'tautan_materi' => 'nullable|url|max:255',
            'attendance' => 'nullable|array',
        ]);

        $session->update([
            'status' => 'selesai',
            'tentor_bertugas' => trim($validated['tentor_bertugas']),
            'sesi_dihitung' => (bool) $validated['sesi_dihitung'],
            'materi_harian' => $validated['materi_harian'] ?? $session->materi_harian,
            'tautan_materi' => $validated['tautan_materi'] ?? $session->tautan_materi,
        ]);

        if (!empty($validated['attendance']) && is_array($validated['attendance'])) {
            foreach ($validated['attendance'] as $studentId => $statusHadir) {
                if (!in_array($statusHadir, ['hadir', 'izin', 'alpha'], true)) {
                    continue;
                }
                SessionAttendance::updateOrCreate(
                    ['class_session_id' => $session->id, 'student_id' => (int) $studentId],
                    ['status_kehadiran' => $statusHadir]
                );
            }
        }

        $honorPaidAlready = $session->honor_dibayar
            || ($session->replaced_session_id && ClassSession::where('id', $session->replaced_session_id)->where('honor_dibayar', true)->exists());

        if (!empty($validated['catat_honor']) && $session->sesi_dihitung && !$honorPaidAlready && $session->honor_tentor > 0) {
            Expense::create([
                'tanggal_bayar' => now()->toDateString(),
                'kategori' => 'honor',
                'nominal' => $session->honor_tentor,
                'uraian' => "Honor sesi {$session->studyClass->nama_kelas} ({$session->tanggal->format('d/m/Y')} {$session->jamRangeWib()})",
                'nama_tentor' => $session->tentor_bertugas,
                'jumlah_sesi' => 1,
                'tarif_per_sesi' => $session->honor_tentor,
                'created_by' => Auth::id(),
            ]);
            $session->update(['honor_dibayar' => true]);
        }

        AuditLog::record(Auth::id(), 'session_closed', 'ClassSession', $session->id);

        return back()->with('success', 'Pertemuan ditutup dan kehadiran tersimpan.');
    }

    public function decideRequest(Request $request, SessionRequest $sessionRequest)
    {
        $validated = $request->validate([
            'keputusan' => 'required|in:disetujui,ditolak,tentor_tiba',
            'catatan_pemilik' => 'required|string|max:400',
            'tanggal_baru' => 'nullable|date',
            'jam_mulai_baru' => 'nullable|date_format:H:i',
            'jam_selesai_baru' => 'nullable|date_format:H:i|after:jam_mulai_baru',
        ]);

        $session = $sessionRequest->classSession()->with('studyClass')->firstOrFail();

        if ($validated['keputusan'] === 'tentor_tiba') {
            $sessionRequest->update([
                'tentor_sudah_tiba' => true,
                'status' => 'dicatat',
                'catatan_pemilik' => $validated['catatan_pemilik'],
                'decided_by' => Auth::id(),
                'decided_at' => now(),
            ]);
            $session->update([
                'status' => 'selesai',
                'sesi_dihitung' => true,
                'tentor_bertugas' => $session->nama_tentor,
                'catatan_perubahan' => 'Siswa batal setelah tentor tiba; sesi dan honor tetap dihitung sekali tanpa biaya tambahan.',
            ]);
            return back()->with('success', 'Status tentor sudah tiba dicatat. Sesi dan honor dihitung sekali tanpa biaya tambahan.');
        }

        if ($validated['keputusan'] === 'disetujui') {
            $newDate = ($validated['tanggal_baru'] ?? null) ?: ($sessionRequest->tanggal_usulan?->toDateString() ?? $session->tanggal->toDateString());
            $newStart = ($validated['jam_mulai_baru'] ?? null) ?: ($sessionRequest->jam_mulai_usulan ?: $session->jam_mulai);
            $newEnd = ($validated['jam_selesai_baru'] ?? null) ?: ($sessionRequest->jam_selesai_usulan ?: $session->jam_selesai);

            $conflict = $this->eligibilityService->hasRoomOrTentorConflict(
                $newDate,
                $newStart,
                $newEnd,
                $session->nama_tentor,
                $session->ruang_atau_moda,
                $session->id
            );

            if ($conflict) {
                return back()->with('error', $conflict);
            }

            // Replacement session links to original session ID so attendance and honor are counted once (FR-13).
            $session->update(['status' => 'diganti', 'sesi_dihitung' => false]);
            ClassSession::create([
                'study_class_id' => $session->study_class_id,
                'tanggal' => $newDate,
                'jam_mulai' => $newStart,
                'jam_selesai' => $newEnd,
                'mata_pelajaran' => $session->mata_pelajaran,
                'nama_tentor' => $session->nama_tentor,
                'ruang_atau_moda' => $session->ruang_atau_moda,
                'status' => 'terjadwal',
                'sesi_dihitung' => true,
                'honor_tentor' => $session->honor_tentor,
                'replaced_session_id' => $session->id,
                'catatan_perubahan' => "Jadwal pengganti disetujui Pemilik: {$validated['catatan_pemilik']}",
            ]);
        }

        $sessionRequest->update([
            'status' => $validated['keputusan'],
            'catatan_pemilik' => $validated['catatan_pemilik'],
            'decided_by' => Auth::id(),
            'decided_at' => now(),
        ]);

        $wali = $sessionRequest->student?->wali;
        if ($wali) {
            $this->emailService->send(
                eventKey: 'reschedule_decided',
                recipientEmail: $wali->email,
                subject: "Keputusan Ganti Jadwal ({$sessionRequest->student->nama_siswa})",
                bodySummary: "Permintaan ganti jadwal untuk {$session->studyClass->nama_kelas} berstatus: {$validated['keputusan']}. Catatan Pemilik: {$validated['catatan_pemilik']}.",
                actionUrl: route('wali.jadwal'),
                actionLabel: 'Lihat Jadwal',
                recipientUser: $wali
            );
        }

        return back()->with('success', 'Keputusan permintaan ganti jadwal telah disimpan dan diberitahukan ke keluarga.');
    }

    public function destroy(StudyClass $class)
    {
        if ($class->enrollments()->exists()) {
            return back()->with('error', 'Kelas tidak dapat dihapus karena masih memiliki siswa terdaftar. Ubah status menjadi Diarsipkan.');
        }

        $class->delete();

        return back()->with('success', 'Kelas berhasil dihapus.');
    }
}
