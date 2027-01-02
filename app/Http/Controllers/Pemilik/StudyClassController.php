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
use App\Support\RbaPeriod;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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

        $scope = $request->query('scope', $request->filled('tanggal') ? 'semua' : 'mendatang');
        if (!in_array($scope, ['mendatang', 'riwayat', 'semua'], true)) {
            $scope = 'mendatang';
        }

        $todayStr = RbaPeriod::now()->toDateString();
        $agendaQuery = ClassSession::with([
            'studyClass.program',
            'studyClass.enrollments' => fn ($q) => $q->where('status', 'aktif')->with('student'),
            'requests.student',
            'attendances',
        ]);

        if ($request->filled('tanggal')) {
            $agendaQuery->whereDate('tanggal', $request->tanggal);
        } elseif ($scope === 'mendatang') {
            $agendaQuery->whereDate('tanggal', '>=', $todayStr);
        } elseif ($scope === 'riwayat') {
            $agendaQuery->whereDate('tanggal', '<', $todayStr);
        }

        if ($request->filled('study_class_id')) {
            $agendaQuery->where('study_class_id', $request->study_class_id);
        }
        if ($request->filled('tentor')) {
            $agendaQuery->where('nama_tentor', 'like', '%' . trim((string) $request->tentor) . '%');
        }

        $direction = $scope === 'riwayat' ? 'desc' : 'asc';
        $sessions = $agendaQuery
            ->orderBy('tanggal', $direction)
            ->orderBy('jam_mulai', $direction)
            ->orderBy('id', $direction)
            ->paginate(20)
            ->withQueryString();

        $pendingRequests = SessionRequest::with(['student', 'classSession.studyClass'])
            ->where('status', 'menunggu')
            ->oldest()
            ->get();

        return view('pemilik.classes.index', compact('classes', 'programs', 'tutors', 'sessions', 'pendingRequests', 'scope'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'program_id' => 'required|exists:programs,id',
            'nama_kelas' => 'required|string|max:255',
            'jenjang' => 'nullable|in:Bimba,SD,SMP,SMA,Semua',
            'periode_bulan' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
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

        $program = Program::findOrFail($validated['program_id']);

        // Enforce service-specific seat caps without constraining Private Online (RBA-15).
        if ($program->jenis_program === 'Private' && (int) $validated['kuota_maks'] !== 1) {
            return back()->withErrors(['kuota_maks' => 'Kelas Privat 1-on-1 hanya boleh memiliki kuota 1 siswa per slot.'])->withInput();
        }
        if ($program->jenis_program === 'Reguler' && (int) $validated['kuota_maks'] > 5) {
            return back()->withErrors(['kuota_maks' => 'Kelas Reguler maksimal memiliki kuota 5 siswa.'])->withInput();
        }

        // Fixed-schedule classes start as draf until at least one future session exists (RBA-14).
        $requestedStatus = $validated['status_terbit'] ?? ($program->butuh_penawaran ? 'dibuka' : 'draf');
        if ($requestedStatus === 'dibuka' && !$program->butuh_penawaran) {
            return back()->withErrors(['status_terbit' => 'Simpan kelas sebagai Draf terlebih dahulu, lalu tambahkan minimal satu tanggal sesi mendatang sebelum membuka kelas.'])->withInput();
        }

        [$defaultStart, $defaultEnd] = match ($validated['jadwal_sesi']) {
            'Pagi (09.30-12.00)' => ['09:30', '12:00'],
            'Malam Sesi 2 (18.30-20.00)' => ['18:30', '20:00'],
            default => ['16:30', '18:00'],
        };

        $validated['jenjang'] = $validated['jenjang'] ?? 'SMP';
        $validated['periode_bulan'] = $validated['periode_bulan'] ?? RbaPeriod::nextMonth();
        $validated['moda'] = $validated['moda'] ?? ($program->jenis_program === 'Private Online' ? 'online' : ($program->jenis_program === 'Home Visit' ? 'home_visit' : 'tatap_muka'));
        $validated['ruang'] = $validated['ruang'] ?? ($validated['moda'] === 'online' ? 'Online (Google Meet)' : ($validated['moda'] === 'home_visit' ? 'Rumah Siswa' : 'Ruang 1 RBA'));
        $validated['jam_mulai'] = $validated['jam_mulai'] ?? $defaultStart;
        $validated['jam_selesai'] = $validated['jam_selesai'] ?? $defaultEnd;
        $validated['status_terbit'] = $requestedStatus;
        $validated['sisa_kuota'] = $validated['kuota_maks'];

        $cls = StudyClass::create($validated);
        AuditLog::record(Auth::id(), 'class_created', 'StudyClass', $cls->id);

        return back()->with('success', "Kelas {$cls->nama_kelas} disimpan sebagai " . ucfirst($cls->status_terbit) . '. Tambahkan tanggal sesi pertemuan lalu ubah status ke Dibuka.');
    }

    public function update(Request $request, StudyClass $class)
    {
        $class->loadMissing('program');
        $validated = $request->validate([
            'nama_kelas' => 'nullable|string|max:255',
            'kuota_maks' => 'required|integer|min:1|max:50',
            'status_terbit' => 'required|in:draf,dibuka,diarsipkan',
            'nama_tentor' => 'nullable|string|max:255',
            'ruang' => 'nullable|string|max:80',
            'periode_bulan' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'tautan_kelas' => 'nullable|string|max:255',
        ]);

        if ($class->program?->jenis_program === 'Private' && (int) $validated['kuota_maks'] !== 1) {
            return back()->with('error', 'Kelas Privat 1-on-1 hanya boleh memiliki kuota 1 siswa per slot.');
        }
        if ($class->program?->jenis_program === 'Reguler' && (int) $validated['kuota_maks'] > 5) {
            return back()->with('error', 'Kelas Reguler maksimal memiliki kuota 5 siswa.');
        }

        $occupied = $class->occupiedSeatsCount();
        if ((int) $validated['kuota_maks'] < $occupied) {
            return back()->with('error', "Sudah ada {$occupied} tempat yang terisi atau dipesan. Kapasitas kelas tidak boleh kurang dari jumlah itu.");
        }

        if ($validated['status_terbit'] === 'dibuka' && !$class->program?->butuh_penawaran && !$class->hasBookableSessions()) {
            return back()->with('error', 'Tambahkan setidaknya satu tanggal pertemuan yang akan datang agar pendaftaran bisa dibuka.');
        }

        $updates = array_filter([
            'nama_kelas' => !empty($validated['nama_kelas']) ? trim($validated['nama_kelas']) : null,
            'kuota_maks' => $validated['kuota_maks'],
            'status_terbit' => $validated['status_terbit'],
            'nama_tentor' => !empty($validated['nama_tentor']) ? trim($validated['nama_tentor']) : null,
            'ruang' => !empty($validated['ruang']) ? trim($validated['ruang']) : null,
            'periode_bulan' => $validated['periode_bulan'] ?? null,
            'tautan_kelas' => $validated['tautan_kelas'] ?? $class->tautan_kelas,
        ], fn ($v) => $v !== null);

        $class->update($updates);
        $class->syncRemainingQuota();
        AuditLog::record(Auth::id(), 'class_updated', 'StudyClass', $class->id);

        return back()->with('success', "Kelas {$class->nama_kelas} berhasil diperbarui.");
    }

    // Generates concrete meeting dates atomically after checking tentor, room, and enrolled student conflicts (RBA-21).
    public function generateSessions(Request $request, StudyClass $class)
    {
        $class->loadMissing('program');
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
        $ruang = trim((string) (($validated['ruang_atau_moda'] ?? null) ?: ($class->ruang ?: ($class->moda === 'online' ? 'Online (Google Meet)' : 'Ruang RBA'))));
        $weeks = (int) ($validated['jumlah_minggu'] ?? 1);
        $honor = (int) ($validated['honor_tentor'] ?? 75000);
        $baseDate = Carbon::parse($validated['tanggal'], RbaPeriod::TIMEZONE);

        $datesToCreate = [];
        for ($i = 0; $i < $weeks; $i++) {
            $dateStr = $baseDate->copy()->addWeeks($i)->toDateString();
            $conflict = $this->eligibilityService->hasRoomOrTentorConflict(
                $dateStr,
                $validated['jam_mulai'],
                $validated['jam_selesai'],
                $tentor,
                $ruang,
                null,
                $class->moda
            );
            if ($conflict) {
                return back()->with('error', $conflict);
            }

            $studentConflict = $this->eligibilityService->hasClassStudentConflict(
                $class,
                $dateStr,
                $validated['jam_mulai'],
                $validated['jam_selesai']
            );
            if ($studentConflict) {
                return back()->with('error', $studentConflict);
            }

            $datesToCreate[] = $dateStr;
        }

        DB::transaction(function () use ($class, $datesToCreate, $validated, $tentor, $ruang, $honor) {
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
        });

        return back()->with('success', count($datesToCreate) . " sesi pertemuan berhasil ditambahkan ke kelas {$class->nama_kelas}.");
    }

    // Handles unavailable tentor replacement or session date change with full conflict prevention (RBA-21, U22).
    public function replaceTentor(Request $request, ClassSession $session)
    {
        $session->loadMissing('studyClass');
        $validated = $request->validate([
            'nama_tentor_baru' => 'required|string|max:120',
            'tanggal_baru' => 'nullable|date',
            'jam_mulai_baru' => 'nullable|date_format:H:i',
            'jam_selesai_baru' => 'nullable|date_format:H:i',
            'catatan_perubahan' => 'required|string|max:400',
        ], [
            'nama_tentor_baru.required' => 'Nama tentor pengganti wajib diisi.',
            'catatan_perubahan.required' => 'Catatan alasan perubahan sesi wajib diisi.',
        ]);

        $newDate = ($validated['tanggal_baru'] ?? null) ?: $session->tanggal->toDateString();
        $newStart = ($validated['jam_mulai_baru'] ?? null) ?: $session->jam_mulai;
        $newEnd = ($validated['jam_selesai_baru'] ?? null) ?: $session->jam_selesai;
        $newTentor = trim($validated['nama_tentor_baru']);

        if ($newEnd <= $newStart) {
            return back()->with('error', 'Jam selesai harus setelah jam mulai.');
        }

        $conflict = $this->eligibilityService->hasRoomOrTentorConflict(
            $newDate,
            $newStart,
            $newEnd,
            $newTentor,
            $session->ruang_atau_moda,
            $session->id,
            $session->studyClass?->moda
        );
        if ($conflict) {
            return back()->with('error', $conflict);
        }

        if ($session->studyClass) {
            $studentConflict = $this->eligibilityService->hasClassStudentConflict(
                $session->studyClass,
                $newDate,
                $newStart,
                $newEnd,
                $session->id
            );
            if ($studentConflict) {
                return back()->with('error', $studentConflict);
            }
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

        return back()->with('success', 'Perubahan jadwal dan tentor pengganti sudah disimpan. Email hanya dikirim kepada keluarga yang terdampak.');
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
            'honor_terutang' => false,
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

        return back()->with('success', 'Pertemuan dibatalkan. Keluarga peserta sudah diberi tahu lewat email.');
    }

    // Atomic session close: locks row, validates enrolled attendance, and records tutor honor once per chain (RBA-25).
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

        $result = DB::transaction(function () use ($session, $validated) {
            $locked = ClassSession::lockForUpdate()->with('studyClass')->findOrFail($session->id);
            if ($locked->status === 'selesai') {
                return ['ok' => false, 'message' => 'Pertemuan ini sudah ditutup sebelumnya.'];
            }

            $counted = (bool) $validated['sesi_dihitung'];
            $locked->update([
                'status' => 'selesai',
                'tentor_bertugas' => trim($validated['tentor_bertugas']),
                'sesi_dihitung' => $counted,
                'materi_harian' => $validated['materi_harian'] ?? $locked->materi_harian,
                'tautan_materi' => $validated['tautan_materi'] ?? $locked->tautan_materi,
            ]);

            // Record attendance only for students actively enrolled in this class.
            if (!empty($validated['attendance']) && is_array($validated['attendance'])) {
                $validStudentIds = Enrollment::where('study_class_id', $locked->study_class_id)
                    ->whereIn('status', ['aktif', 'berhenti'])
                    ->pluck('student_id')
                    ->all();

                foreach ($validated['attendance'] as $studentId => $statusHadir) {
                    $sid = (int) $studentId;
                    if (!in_array($sid, $validStudentIds, true)) {
                        continue;
                    }
                    if (!in_array($statusHadir, ['hadir', 'izin', 'alpha'], true)) {
                        continue;
                    }
                    SessionAttendance::updateOrCreate(
                        ['class_session_id' => $locked->id, 'student_id' => $sid],
                        ['status_kehadiran' => $statusHadir]
                    );
                }
            }

            $chainPaid = $this->isHonorPaidInChain($locked);
            if ($counted && !$chainPaid && (int) $locked->honor_tentor > 0) {
                if (!empty($validated['catat_honor'])) {
                    $exp = Expense::create([
                        'tanggal_bayar' => RbaPeriod::now()->toDateString(),
                        'kategori' => 'honor',
                        'nominal' => $locked->honor_tentor,
                        'uraian' => "Honor sesi {$locked->studyClass->nama_kelas} ({$locked->tanggal->format('d/m/Y')} {$locked->jamRangeWib()})",
                        'nama_tentor' => $locked->tentor_bertugas,
                        'jumlah_sesi' => 1,
                        'tarif_per_sesi' => $locked->honor_tentor,
                        'class_session_id' => $locked->id,
                        'created_by' => Auth::id(),
                    ]);
                    $locked->update([
                        'honor_dibayar' => true,
                        'honor_terutang' => false,
                        'honor_expense_id' => $exp->id,
                    ]);
                } else {
                    $locked->update(['honor_terutang' => true]);
                }
            }

            AuditLog::record(Auth::id(), 'session_closed', 'ClassSession', $locked->id);

            return ['ok' => true, 'message' => 'Pertemuan ditutup dan kehadiran tersimpan.'];
        });

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    // Records cash payment for an owed session honor (e.g. after tentor_tiba or deferred honor, RBA-24).
    public function paySessionHonor(ClassSession $session)
    {
        $result = DB::transaction(function () use ($session) {
            $locked = ClassSession::lockForUpdate()->with('studyClass')->findOrFail($session->id);
            if ($this->isHonorPaidInChain($locked)) {
                return ['ok' => false, 'message' => 'Honor untuk seri sesi ini sudah tercatat dibayar.'];
            }
            if ((int) $locked->honor_tentor <= 0) {
                return ['ok' => false, 'message' => 'Nominal honor sesi ini Rp 0.'];
            }

            $exp = Expense::create([
                'tanggal_bayar' => RbaPeriod::now()->toDateString(),
                'kategori' => 'honor',
                'nominal' => $locked->honor_tentor,
                'uraian' => "Honor sesi {$locked->studyClass->nama_kelas} ({$locked->tanggal->format('d/m/Y')} {$locked->jamRangeWib()})",
                'nama_tentor' => $locked->tentor_bertugas ?: $locked->nama_tentor,
                'jumlah_sesi' => 1,
                'tarif_per_sesi' => $locked->honor_tentor,
                'class_session_id' => $locked->id,
                'created_by' => Auth::id(),
            ]);

            $locked->update([
                'honor_dibayar' => true,
                'honor_terutang' => false,
                'honor_expense_id' => $exp->id,
            ]);

            AuditLog::record(Auth::id(), 'session_honor_paid', 'ClassSession', $locked->id, "Expense #{$exp->id}");

            return ['ok' => true, 'message' => 'Pembayaran honor tentor sebesar Rp ' . number_format((int) $locked->honor_tentor, 0, ',', '.') . ' berhasil dicatat ke laporan kas.'];
        });

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function decideRequest(Request $request, SessionRequest $sessionRequest)
    {
        $validated = $request->validate([
            'keputusan' => 'required|in:disetujui,ditolak,tentor_tiba',
            'catatan_pemilik' => 'required|string|max:400',
            'tanggal_baru' => 'nullable|date',
            'jam_mulai_baru' => 'nullable|date_format:H:i',
            'jam_selesai_baru' => 'nullable|date_format:H:i',
        ]);

        $res = DB::transaction(function () use ($sessionRequest, $validated) {
            $lockedReq = SessionRequest::lockForUpdate()->with(['student.wali', 'classSession.studyClass.program'])->findOrFail($sessionRequest->id);
            if ($lockedReq->status !== 'menunggu') {
                return ['ok' => false, 'message' => 'Permintaan ini sudah diputuskan sebelumnya.'];
            }

            $session = ClassSession::lockForUpdate()->with('studyClass.program')->findOrFail($lockedReq->class_session_id);

            if ($validated['keputusan'] === 'tentor_tiba') {
                $lockedReq->update([
                    'tentor_sudah_tiba' => true,
                    'status' => 'dicatat',
                    'catatan_pemilik' => $validated['catatan_pemilik'],
                    'decided_by' => Auth::id(),
                    'decided_at' => RbaPeriod::now(),
                ]);
                $session->update([
                    'status' => 'selesai',
                    'sesi_dihitung' => true,
                    'honor_terutang' => !$this->isHonorPaidInChain($session),
                    'tentor_bertugas' => $session->nama_tentor,
                    'catatan_perubahan' => 'Siswa batal setelah tentor tiba; hak sesi dan kewajiban honor tercatat (klik Catat Bayar Honor saat uang dibayarkan).',
                ]);
                return ['ok' => true, 'notify' => false, 'message' => 'Status tentor sudah tiba dicatat. Sesi dihitung sekali dan honor ditandai terutang (kas berkurang saat dibayar).'];
            }

            if ($validated['keputusan'] === 'disetujui') {
                // Prevent a single student from moving a group Reguler session (RBA-26).
                $jenisProgram = $session->studyClass?->program?->jenis_program;
                $activeStudentsInClass = Enrollment::where('study_class_id', $session->study_class_id)
                    ->where('status', 'aktif')
                    ->count();
                if ($jenisProgram === 'Reguler' || $activeStudentsInClass > 1) {
                    return ['ok' => false, 'message' => 'Permintaan satu siswa tidak dapat memindahkan sesi kelas kelompok. Gunakan Ubah / Ganti Tentor untuk seluruh kelas.'];
                }

                $newDate = ($validated['tanggal_baru'] ?? null) ?: ($lockedReq->tanggal_usulan?->toDateString() ?? $session->tanggal->toDateString());
                $newStart = ($validated['jam_mulai_baru'] ?? null) ?: ($lockedReq->jam_mulai_usulan ?: $session->jam_mulai);
                $newEnd = ($validated['jam_selesai_baru'] ?? null) ?: ($lockedReq->jam_selesai_usulan ?: $session->jam_selesai);

                if ($newEnd <= $newStart) {
                    return ['ok' => false, 'message' => 'Jam selesai usulan harus setelah jam mulai.'];
                }

                $conflict = $this->eligibilityService->hasRoomOrTentorConflict(
                    $newDate,
                    $newStart,
                    $newEnd,
                    $session->nama_tentor,
                    $session->ruang_atau_moda,
                    $session->id,
                    $session->studyClass?->moda
                );
                if ($conflict) {
                    return ['ok' => false, 'message' => $conflict];
                }

                $studentConflict = $this->eligibilityService->hasClassStudentConflict(
                    $session->studyClass,
                    $newDate,
                    $newStart,
                    $newEnd,
                    $session->id
                );
                if ($studentConflict) {
                    return ['ok' => false, 'message' => $studentConflict];
                }

                // Replacement session links to original session ID so attendance and honor are counted once (FR-13).
                $session->update(['status' => 'diganti', 'sesi_dihitung' => false, 'honor_terutang' => false]);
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

            $lockedReq->update([
                'status' => $validated['keputusan'],
                'catatan_pemilik' => $validated['catatan_pemilik'],
                'decided_by' => Auth::id(),
                'decided_at' => RbaPeriod::now(),
            ]);

            return ['ok' => true, 'notify' => true, 'req' => $lockedReq, 'session' => $session, 'message' => 'Keputusan permintaan ganti jadwal telah disimpan dan diberitahukan ke keluarga.'];
        });

        if (!$res['ok']) {
            return back()->with('error', $res['message']);
        }

        if (!empty($res['notify']) && isset($res['req'])) {
            $wali = $res['req']->student?->wali;
            if ($wali) {
                $this->emailService->send(
                    eventKey: 'reschedule_decided',
                    recipientEmail: $wali->email,
                    subject: "Keputusan Ganti Jadwal ({$res['req']->student->nama_siswa})",
                    bodySummary: "Permintaan ganti jadwal untuk {$res['session']->studyClass->nama_kelas} berstatus: {$validated['keputusan']}. Catatan Pemilik: {$validated['catatan_pemilik']}.",
                    actionUrl: route('wali.jadwal'),
                    actionLabel: 'Lihat Jadwal',
                    recipientUser: $wali
                );
            }
        }

        return back()->with('success', $res['message']);
    }

    public function destroy(StudyClass $class)
    {
        if (
            $class->enrollments()->exists()
            || $class->sessions()->exists()
            || $class->materials()->exists()
            || $class->waitlists()->exists()
            || \App\Models\ProgressReport::where('study_class_id', $class->id)->exists()
        ) {
            return back()->with('error', 'Kelas tidak dapat dihapus karena masih memiliki siswa, sesi, materi, rapor, atau daftar tunggu. Ubah status menjadi Diarsipkan.');
        }

        $class->delete();

        return back()->with('success', 'Kelas berhasil dihapus.');
    }

    private function isHonorPaidInChain(ClassSession $session): bool
    {
        $visited = [];
        $current = $session;
        while ($current && !in_array($current->id, $visited, true)) {
            $visited[] = $current->id;
            if ($current->honor_dibayar) {
                return true;
            }
            $current = $current->replaced_session_id ? ClassSession::find($current->replaced_session_id) : null;
        }

        $childIds = [$session->id];
        while ($childIds !== []) {
            $children = ClassSession::whereIn('replaced_session_id', $childIds)->get();
            $childIds = [];
            foreach ($children as $child) {
                if (in_array($child->id, $visited, true)) {
                    continue;
                }
                $visited[] = $child->id;
                if ($child->honor_dibayar) {
                    return true;
                }
                $childIds[] = $child->id;
            }
        }

        return false;
    }
}
