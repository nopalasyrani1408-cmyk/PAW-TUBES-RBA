<?php

namespace App\Http\Controllers\Wali;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\Certificate;
use App\Models\ClassMaterial;
use App\Models\ClassSession;
use App\Models\ClassWaitlist;
use App\Models\EmailLog;
use App\Models\Enrollment;
use App\Models\PaymentAttempt;
use App\Models\Program;
use App\Models\ProgressReport;
use App\Models\PromoCode;
use App\Models\SessionAttendance;
use App\Models\SessionRequest;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\BillingSettlementService;
use App\Services\EmailNotificationService;
use App\Services\EnrollmentEligibilityService;
use App\Services\MidtransQrisService;
use App\Services\PricingCalculatorService;
use App\Services\StudentLifecycleService;
use App\Support\RbaPeriod;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PortalWaliController extends Controller
{
    public function __construct(
        private EnrollmentEligibilityService $eligibilityService,
        private MidtransQrisService $midtransService,
        private BillingSettlementService $settlementService,
        private EmailNotificationService $emailService,
        private PricingCalculatorService $pricingCalculator,
        private StudentLifecycleService $lifecycleService
    ) {}

    public function dashboard(Request $request)
    {
        $user = Auth::user();
        $students = Student::where('user_id', $user->id)
            ->with(['enrollments.program', 'enrollments.studyClass.sessions', 'enrollments.offeredStudyClass'])
            ->orderBy('id')
            ->get();

        $selectedStudent = $this->resolveSelectedStudent($request, $students);
        $studentIds = $students->pluck('id');

        $allBillings = Billing::whereIn('student_id', $studentIds)
            ->whereNull('cancelled_at')
            ->with(['student', 'program', 'enrollment.studyClass'])
            ->latest()
            ->get();

        $selectedBillings = $selectedStudent
            ? $allBillings->where('student_id', $selectedStudent->id)->values()
            : $allBillings;

        $upcomingSessions = collect();
        if ($selectedStudent) {
            $classIds = $selectedStudent->enrollments
                ->whereIn('status', ['aktif', 'disetujui'])
                ->pluck('study_class_id')
                ->filter()
                ->unique();

            $upcomingSessions = ClassSession::with('studyClass.program')
                ->whereIn('study_class_id', $classIds)
                ->upcomingActive()
                ->orderBy('tanggal')
                ->orderBy('jam_mulai')
                ->take(5)
                ->get();
        }

        $latestEnrollment = $selectedStudent
            ? $selectedStudent->enrollments()->with(['program', 'studyClass', 'offeredStudyClass', 'billings'])->latest()->first()
            : null;

        $approvedEnrollment = null;
        if ($selectedStudent) {
            $studentApprovedEnrollments = $selectedStudent->enrollments()
                ->with(['program', 'studyClass', 'billings'])
                ->where('status', 'disetujui')
                ->latest('decided_at')
                ->get();

            foreach ($studentApprovedEnrollments as $candEnr) {
                $hasUnpaidInitial = $candEnr->billings
                    ->where('jenis_tagihan', 'pendaftaran_awal')
                    ->where('status', 'belum_lunas')
                    ->whereNull('cancelled_at')
                    ->isNotEmpty();

                if ($hasUnpaidInitial) {
                    $approvedEnrollment = $candEnr;
                    break;
                }
            }
        }

        // Priority 1: newly approved class pop-up (FR-12, Revisi #5).
        $approvalPopup = null;
        $approvedEnrollments = Enrollment::with(['student', 'program', 'studyClass.sessions', 'billings'])
            ->whereIn('student_id', $studentIds)
            ->where('status', 'disetujui')
            ->whereNull('approval_popup_dismissed_at')
            ->latest('decided_at')
            ->get();

        foreach ($approvedEnrollments as $enr) {
            $bill = $enr->billings
                ->where('jenis_tagihan', 'pendaftaran_awal')
                ->where('status', 'belum_lunas')
                ->whereNull('cancelled_at')
                ->first();
            if ($bill && !$bill->isPaymentLocked()) {
                $approvalPopup = ['enrollment' => $enr, 'billing' => $bill];
                break;
            }
        }

        // Priority 2: monthly SPP pop-up grouped per child, ordered by nearest due date, max 1x/day (FR-12, Revisi #7).
        $sppPopupGroups = collect();
        if (!$approvalPopup) {
            $todayStr = now()->toDateString();
            $dueSpp = Billing::with(['student', 'program', 'enrollment.studyClass'])
                ->whereIn('student_id', $studentIds)
                ->where('jenis_tagihan', 'spp_bulanan')
                ->where('status', 'belum_lunas')
                ->whereNull('cancelled_at')
                ->where(function ($q) use ($todayStr) {
                    $q->whereNull('spp_popup_dismissed_on')
                      ->orWhereDate('spp_popup_dismissed_on', '<', $todayStr);
                })
                ->orderBy('jatuh_tempo')
                ->get();

            if ($dueSpp->isNotEmpty()) {
                $sppPopupGroups = $dueSpp->groupBy('student_id');
            }
        }

        $unpaidByStudent = $allBillings
            ->where('status', 'belum_lunas')
            ->groupBy('student_id')
            ->map->count();

        $paidByStudent = $allBillings
            ->where('status', 'lunas')
            ->groupBy('student_id')
            ->map->count();

        $announcements = Announcement::orderByDesc('is_pinned')->latest()->take(3)->get();

        // Session usage tracker for active classes (especially helpful for Privat / Home Visit packages).
        $sessionTrackers = collect();
        $latestReports = collect();
        $certificates = collect();
        if ($selectedStudent) {
            $activeEnrollments = $selectedStudent->enrollments
                ->where('status', 'aktif')
                ->whereNotNull('study_class_id')
                ->unique('study_class_id');
            foreach ($activeEnrollments as $enr) {
                $totalQuota = max(1, (int) ($enr->program->jumlah_pertemuan ?? 8) * max(1, (int) ($enr->paket_bulan ?? 1)));
                // Scope counted sessions strictly to this enrollment's effective start date (RBA-23).
                $effectiveStart = null;
                if ($enr->first_paid_at) {
                    $effectiveStart = $enr->first_paid_at->toDateString();
                } elseif (RbaPeriod::isValidMonth($enr->periode_bulan)) {
                    $effectiveStart = RbaPeriod::parseMonth($enr->periode_bulan)?->toDateString();
                }

                $usedQuery = ClassSession::where('study_class_id', $enr->study_class_id)
                    ->where('status', 'selesai')
                    ->where('sesi_dihitung', true);
                if ($effectiveStart !== null) {
                    $usedQuery->whereDate('tanggal', '>=', $effectiveStart);
                }
                $usedCount = $usedQuery->count();

                $sessionTrackers->push([
                    'enrollment' => $enr,
                    'class_name' => $enr->studyClass->nama_kelas ?? $enr->program->nama_program,
                    'program_name' => $enr->program->nama_program ?? '-',
                    'used' => min($usedCount, $totalQuota),
                    'total' => $totalQuota,
                    'remaining' => max(0, $totalQuota - $usedCount),
                    'percent' => min(100, (int) round((min($usedCount, $totalQuota) / $totalQuota) * 100)),
                ]);
            }
            $latestReports = $selectedStudent->progressReports()->with('studyClass')->take(2)->get();
            $certificates = $selectedStudent->certificates()->with('program')->take(3)->get();
        }

        if (!$user->referral_code) {
            $user->update(['referral_code' => User::generateReferralCode($user->name)]);
        }
        $referralCount = User::where('referred_by_user_id', $user->id)->count();

        return view('wali.dashboard', compact(
            'students',
            'selectedStudent',
            'allBillings',
            'selectedBillings',
            'upcomingSessions',
            'latestEnrollment',
            'approvedEnrollment',
            'approvalPopup',
            'sppPopupGroups',
            'unpaidByStudent',
            'paidByStudent',
            'announcements',
            'sessionTrackers',
            'latestReports',
            'certificates',
            'referralCount'
        ));
    }

    public function dismissApprovalPopup(Enrollment $enrollment)
    {
        $this->authorizeStudentOwner($enrollment->student);
        $enrollment->update(['approval_popup_dismissed_at' => now()]);

        return back();
    }

    public function dismissSppPopup()
    {
        $studentIds = Student::where('user_id', Auth::id())->pluck('id');
        Billing::whereIn('student_id', $studentIds)
            ->where('jenis_tagihan', 'spp_bulanan')
            ->where('status', 'belum_lunas')
            ->whereNull('cancelled_at')
            ->update(['spp_popup_dismissed_on' => now()->toDateString()]);

        return back();
    }

    public function formDaftar(Request $request)
    {
        $user = Auth::user();
        $students = Student::where('user_id', $user->id)
            ->where('status_aktif', true)
            ->orderBy('id')
            ->get();

        $selectedStudent = $this->resolveSelectedStudent($request, $students);
        $programs = Program::where('status_aktif', true)
            ->with(['studyClasses' => function ($q) {
                $q->where('status_terbit', 'dibuka')->with(['sessions' => function ($sq) {
                    $sq->where('status', '!=', 'dibatalkan')->orderBy('tanggal')->orderBy('jam_mulai');
                }]);
            }])
            ->orderBy('id')
            ->get();

        $selectedProgramId = (int) ($request->query('program_id') ?: old('program_id') ?: session('selected_program_id') ?: ($programs->first()?->id ?? 0));
        $selectedProgram = $programs->firstWhere('id', $selectedProgramId) ?? $programs->first();
        $selectedStudyClassId = (int) ($request->query('study_class_id') ?: old('study_class_id') ?: session('selected_study_class_id') ?: 0);
        $rawPeriode = (string) ($request->query('periode') ?: old('periode_bulan') ?: session('selected_periode_bulan') ?: '');
        $selectedPeriode = RbaPeriod::isValidMonth($rawPeriode) ? $rawPeriode : RbaPeriod::nextMonth();

        $studentIds = $students->pluck('id');
        $enrollments = Enrollment::whereIn('student_id', $studentIds)
            ->with(['student', 'program', 'studyClass.sessions', 'offeredStudyClass.sessions', 'billings'])
            ->latest()
            ->get();

        $lockedStudents = [];
        foreach ($students as $st) {
            $unpaid = $st->activeUnpaidBillings()->oldest('jatuh_tempo')->first();
            if ($unpaid) {
                $lockedStudents[$st->id] = $unpaid;
            }
        }

        $eligibleSiblingDiscount = $students->count() >= 2;
        $waitlistClassIds = $selectedStudent
            ? ClassWaitlist::where('student_id', $selectedStudent->id)->where('status', 'menunggu')->pluck('study_class_id')->all()
            : [];
        $activePromos = PromoCode::where('status_aktif', true)
            ->where(function ($q) {
                $q->whereNull('berlaku_hingga')->orWhereDate('berlaku_hingga', '>=', now()->toDateString());
            })
            ->latest()
            ->get();

        return view('wali.daftar', compact(
            'students',
            'selectedStudent',
            'programs',
            'selectedProgram',
            'selectedStudyClassId',
            'selectedPeriode',
            'enrollments',
            'lockedStudents',
            'eligibleSiblingDiscount',
            'waitlistClassIds',
            'activePromos'
        ));
    }

    public function estimateDaftar(Request $request)
    {
        $validated = $request->validate([
            'program_id' => 'required|exists:programs,id',
            'paket_bulan' => 'nullable|in:1,3,6',
            'jumlah_kunjungan' => 'nullable|integer|min:1|max:20',
            'pilih_modul' => 'nullable|boolean',
            'promo_code' => 'nullable|string|max:40',
            'use_sibling_discount' => 'nullable|boolean',
            'use_referral_credit' => 'nullable|boolean',
        ]);

        $program = Program::findOrFail($validated['program_id']);
        $calc = $this->pricingCalculator->calculate(
            program: $program,
            wali: Auth::user(),
            customTarif: null,
            paketBulan: (int) ($validated['paket_bulan'] ?? 1),
            jumlahKunjungan: isset($validated['jumlah_kunjungan']) ? (int) $validated['jumlah_kunjungan'] : null,
            pilihModul: (bool) ($validated['pilih_modul'] ?? false),
            promoCode: $validated['promo_code'] ?? null,
            useSiblingDiscount: (bool) ($validated['use_sibling_discount'] ?? false),
            useReferralCredit: (bool) ($validated['use_referral_credit'] ?? false)
        );

        return response()->json([
            'is_per_session' => $calc['is_per_session'],
            'tarif_satuan' => $calc['tarif_satuan'],
            'qty' => $calc['qty'],
            'harga_dasar' => $calc['harga_dasar'],
            'biaya_modul' => $calc['biaya_modul'],
            'diskon_paket' => $calc['diskon_paket'],
            'diskon_saudara' => $calc['diskon_saudara'],
            'diskon_promo' => $calc['diskon_promo'],
            'referral_credit_used' => $calc['referral_credit_used'],
            'diskon_total' => $calc['diskon_total'],
            'total_akhir' => $calc['total_akhir'],
            'promo_status' => $calc['promo_status'],
            'promo_message' => $calc['promo_message'],
        ]);
    }

    public function storeDaftar(Request $request)
    {
        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'program_id' => 'required|exists:programs,id',
            'study_class_id' => 'nullable|exists:study_classes,id',
            'periode_bulan' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'paket_bulan' => 'nullable|in:1,3,6',
            'jumlah_kunjungan' => 'nullable|integer|min:1|max:20',
            'promo_code' => 'nullable|string|max:40',
            'use_sibling_discount' => 'nullable|boolean',
            'use_referral_credit' => 'nullable|boolean',
            'pilih_modul' => 'nullable|boolean',
            'alamat' => 'nullable|string|max:500',
            'catatan_wali' => 'nullable|string|max:500',
        ], [
            'student_id.required' => 'Pilih nama anak terlebih dahulu.',
            'program_id.required' => 'Pilih program belajar yang diinginkan.',
            'periode_bulan.regex' => 'Format periode belajar tidak valid.',
        ]);

        $student = Student::findOrFail($validated['student_id']);
        $this->authorizeStudentOwner($student);

        $program = Program::findOrFail($validated['program_id']);
        if ($program->butuh_alamat && trim((string) ($validated['alamat'] ?? $student->alamat)) === '') {
            return back()->withErrors(['alamat' => 'Alamat lengkap rumah wajib diisi untuk layanan Home Visit.'])->withInput();
        }

        if ($program->butuh_alamat && !empty($validated['alamat'])) {
            $student->update(['alamat' => trim((string) $validated['alamat'])]);
        }

        $studyClass = !empty($validated['study_class_id'])
            ? StudyClass::with('sessions')->findOrFail($validated['study_class_id'])
            : null;

        if (!$program->butuh_penawaran && !$studyClass && $program->studyClasses()->where('status_terbit', 'dibuka')->exists()) {
            return back()->withErrors(['study_class_id' => 'Pilih salah satu jadwal kelas yang tersedia sebelum mengajukan kelas.'])->withInput();
        }

        $periode = ($validated['periode_bulan'] ?? null) ?: ($studyClass?->periode_bulan ?: RbaPeriod::nextMonth());

        $result = $this->eligibilityService->submitRequest(
            actor: Auth::user(),
            student: $student,
            program: $program,
            studyClass: $studyClass,
            periodeBulan: $periode,
            pilihModul: (bool) ($validated['pilih_modul'] ?? false),
            catatanWali: $validated['catatan_wali'] ?? null,
            jalur: 'mandiri',
            initialStatus: 'menunggu_persetujuan',
            paketBulan: (int) ($validated['paket_bulan'] ?? 1),
            promoCode: $validated['promo_code'] ?? null,
            useSiblingDiscount: (bool) ($validated['use_sibling_discount'] ?? false),
            useReferralCredit: (bool) ($validated['use_referral_credit'] ?? false),
            jumlahKunjungan: isset($validated['jumlah_kunjungan']) ? (int) $validated['jumlah_kunjungan'] : null
        );

        if (!$result['ok']) {
            return back()->with('error', $result['message'])->withInput();
        }

        $request->session()->forget(['selected_program_id', 'selected_study_class_id', 'selected_periode_bulan']);

        return redirect()->route('wali.daftar')->with('success', $result['message']);
    }

    public function storeWaitlist(Request $request)
    {
        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'study_class_id' => 'required|exists:study_classes,id',
            'catatan' => 'nullable|string|max:300',
        ]);

        $student = Student::findOrFail($validated['student_id']);
        $this->authorizeStudentOwner($student);

        $cls = StudyClass::findOrFail($validated['study_class_id']);
        if ($cls->status_terbit !== 'dibuka') {
            return back()->with('error', "Kelas {$cls->nama_kelas} sedang tidak dibuka untuk daftar tunggu.");
        }
        if ($cls->jenjang && $cls->jenjang !== 'Semua' && $cls->jenjang !== $student->jenjang) {
            return back()->with('error', "Jenjang kelas {$cls->nama_kelas} ({$cls->jenjang}) tidak sesuai dengan jenjang {$student->nama_siswa} ({$student->jenjang}).");
        }
        if ($cls->availableSeatsCount() > 0) {
            return back()->with('error', "Kelas {$cls->nama_kelas} masih memiliki {$cls->availableSeatsCount()} kursi tersedia. Silakan ajukan pendaftaran biasa.");
        }

        $exists = ClassWaitlist::where('student_id', $student->id)
            ->where('study_class_id', $cls->id)
            ->where('status', 'menunggu')
            ->exists();

        if ($exists) {
            return back()->with('error', "{$student->nama_siswa} sudah terdaftar di daftar tunggu {$cls->nama_kelas}.");
        }

        $wl = ClassWaitlist::create([
            'study_class_id' => $cls->id,
            'student_id' => $student->id,
            'user_id' => Auth::id(),
            'catatan' => $validated['catatan'] ?? null,
            'status' => 'menunggu',
        ]);

        $this->emailService->notifyPemilik(
            eventKey: 'waitlist_new',
            subject: "Daftar Tunggu Baru: {$cls->nama_kelas} ({$student->nama_siswa})",
            bodySummary: "Wali " . Auth::user()->name . " mendaftarkan {$student->nama_siswa} ke daftar tunggu kelas {$cls->nama_kelas}.",
            actionUrl: route('pemilik.enrollments.index'),
            actionLabel: 'Lihat Daftar Tunggu',
            dedupeSuffix: "wl:{$wl->id}"
        );

        return back()->with('success', "{$student->nama_siswa} berhasil masuk daftar tunggu {$cls->nama_kelas}. Pemilik akan menghubungi saat kursi tersedia.");
    }

    public function respondAlternative(Request $request, Enrollment $enrollment)
    {
        $this->authorizeStudentOwner($enrollment->student);
        $request->validate(['keputusan' => 'required|in:terima,tolak']);

        $result = $this->eligibilityService->respondAlternative(
            Auth::user(),
            $enrollment,
            $request->input('keputusan') === 'terima'
        );

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function withdrawEnrollment(Enrollment $enrollment)
    {
        $this->authorizeStudentOwner($enrollment->student);

        if (!in_array($enrollment->status, ['draf', 'menunggu_persetujuan', 'menunggu_respons_wali'], true)) {
            return back()->with('error', 'Hanya pengajuan sebelum disetujui yang dapat ditarik langsung.');
        }

        $enrollment->update([
            'status' => 'dibatalkan',
            'alasan_keputusan' => 'Ditarik oleh Wali Murid sebelum persetujuan.',
        ]);

        $this->eligibilityService->releasePromoAndCredit($enrollment, Auth::id());
        AuditLog::record(Auth::id(), 'enrollment_withdrawn', 'Enrollment', $enrollment->id);

        return back()->with('success', "Pengajuan {$enrollment->kode_pendaftaran} sudah dibatalkan. Anda tidak akan ditagih.");
    }

    public function jadwal(Request $request)
    {
        $students = Student::where('user_id', Auth::id())->orderBy('id')->get();
        $selectedStudent = $this->resolveSelectedStudent($request, $students);
        $periode = $request->query('periode', '');

        $sessions = collect();
        $enrollmentMap = collect();
        $sessionRequests = collect();
        $attendancesBySession = collect();
        $materials = collect();
        $progressReports = collect();
        $certificates = collect();

        if ($selectedStudent) {
            $enrollments = $selectedStudent->enrollments()
                ->with(['program', 'studyClass'])
                ->whereIn('status', ['aktif', 'disetujui'])
                ->whereNotNull('study_class_id')
                ->get();

            $enrollmentMap = $enrollments->keyBy('study_class_id');
            $classIds = $enrollments->pluck('study_class_id')->unique();
            $paidClassIds = $enrollments->where('status', 'aktif')->pluck('study_class_id')->unique();

            $query = ClassSession::with(['studyClass.program', 'requests' => fn ($q) => $q->where('student_id', $selectedStudent->id)])
                ->whereIn('study_class_id', $classIds)
                ->orderBy('tanggal')
                ->orderBy('jam_mulai');

            if ($periode && preg_match('/^\d{4}-\d{2}$/', $periode)) {
                $start = Carbon::createFromFormat('Y-m', $periode)->startOfMonth()->toDateString();
                $end = Carbon::createFromFormat('Y-m', $periode)->endOfMonth()->toDateString();
                $query->whereBetween('tanggal', [$start, $end]);
            }

            $sessions = $query->get();
            $attendancesBySession = SessionAttendance::where('student_id', $selectedStudent->id)
                ->whereIn('class_session_id', $sessions->pluck('id'))
                ->get()
                ->keyBy('class_session_id');

            $materials = $paidClassIds->isNotEmpty()
                ? ClassMaterial::with('studyClass')->whereIn('study_class_id', $paidClassIds)->latest()->get()
                : collect();

            $progressReports = $selectedStudent->progressReports()->with('studyClass')->get();
            $certificates = $selectedStudent->certificates()->with('program')->get();

            $sessionRequests = SessionRequest::with('classSession.studyClass')
                ->where('student_id', $selectedStudent->id)
                ->latest()
                ->take(10)
                ->get();
        }

        return view('wali.jadwal', compact(
            'students',
            'selectedStudent',
            'periode',
            'sessions',
            'enrollmentMap',
            'sessionRequests',
            'attendancesBySession',
            'materials',
            'progressReports',
            'certificates'
        ));
    }

    public function exportJadwalIcs(Request $request)
    {
        $students = Student::where('user_id', Auth::id())->orderBy('id')->get();
        $selectedStudent = $this->resolveSelectedStudent($request, $students);
        if (!$selectedStudent) {
            return redirect()->route('wali.jadwal')->with('error', 'Belum ada profil anak untuk diekspor.');
        }

        $classIds = $selectedStudent->enrollments()
            ->whereIn('status', ['aktif', 'disetujui'])
            ->whereNotNull('study_class_id')
            ->pluck('study_class_id')
            ->unique();

        $sessions = ClassSession::with('studyClass')
            ->whereIn('study_class_id', $classIds)
            ->upcomingActive()
            ->orderBy('tanggal')
            ->orderBy('jam_mulai')
            ->get();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Rumah Belajar Anakku//Jadwal Kelas//ID',
            'CALSCALE:GREGORIAN',
        ];

        foreach ($sessions as $s) {
            $dtStart = $s->tanggal->format('Ymd') . 'T' . str_replace(':', '', $s->jam_mulai) . '00';
            $dtEnd = $s->tanggal->format('Ymd') . 'T' . str_replace(':', '', $s->jam_selesai) . '00';
            $summary = "RBA: {$s->studyClass->nama_kelas} ({$selectedStudent->nama_siswa})";
            $desc = "Tentor: {$s->nama_tentor} | Materi: {$s->mata_pelajaran}";
            $loc = $s->ruang_atau_moda;

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = "UID:rba-session-{$s->id}-{$selectedStudent->id}@rumahbelajaranakku.id";
            $lines[] = "DTSTART;TZID=Asia/Jakarta:{$dtStart}";
            $lines[] = "DTEND;TZID=Asia/Jakarta:{$dtEnd}";
            $lines[] = 'SUMMARY:' . str_replace([',', ';'], [' ', ' '], $summary);
            $lines[] = 'DESCRIPTION:' . str_replace([',', ';'], [' ', ' '], $desc);
            $lines[] = 'LOCATION:' . str_replace([',', ';'], [' ', ' '], $loc);
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        $filename = 'Jadwal_RBA_' . Str::slug($selectedStudent->nama_siswa) . '.ics';

        return response(implode("\r\n", $lines) . "\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function showCertificate(Certificate $certificate)
    {
        $certificate->load(['student', 'program', 'issuer']);
        $this->authorizeStudentOwner($certificate->student);

        return view('shared.certificate', compact('certificate'));
    }

    public function storeSessionRequest(Request $request, ClassSession $session)
    {
        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'jenis' => 'required|in:izin_reguler,ganti_jadwal_privat',
            'alasan' => 'required|string|max:400',
            'tanggal_usulan' => 'nullable|date|after:today',
            'jam_mulai_usulan' => 'nullable|date_format:H:i',
            'jam_selesai_usulan' => 'nullable|date_format:H:i|after:jam_mulai_usulan',
        ], [
            'alasan.required' => 'Alasan izin atau permintaan ganti jadwal wajib diisi.',
        ]);

        $student = Student::findOrFail($validated['student_id']);
        $this->authorizeStudentOwner($student);

        $enrollment = Enrollment::where('student_id', $student->id)
            ->where('study_class_id', $session->study_class_id)
            ->where('status', 'aktif')
            ->with('program')
            ->first();

        if (!$enrollment) {
            return back()->with('error', 'Anak Anda tidak terdaftar untuk pertemuan ini. Silakan periksa jadwal kelasnya.');
        }

        $jenisProgram = $enrollment->program->jenis_program;

        // Check duplicate open/recorded request before saving either Reguler absence or Private reschedule (RBA-26).
        $openExists = SessionRequest::where('class_session_id', $session->id)
            ->where('student_id', $student->id)
            ->whereIn('status', ['menunggu', 'dicatat'])
            ->exists();

        if ($openExists) {
            return back()->with('error', 'Anda sudah mengajukan izin atau perubahan jadwal untuk pertemuan ini.');
        }

        // Reguler absence is recorded without individual makeup day (FR-13, U21).
        if ($validated['jenis'] === 'izin_reguler' || $jenisProgram === 'Reguler') {
            SessionRequest::create([
                'class_session_id' => $session->id,
                'student_id' => $student->id,
                'requested_by' => Auth::id(),
                'jenis' => 'izin_reguler',
                'alasan' => $validated['alasan'],
                'status' => 'dicatat',
                'catatan_pemilik' => 'Izin Reguler dicatat. Sesi kelompok tetap berjalan tanpa ganti hari individual.',
            ]);

            return back()->with('success', 'Izin anak Anda sudah dicatat. Kelas reguler tetap berjalan dan tidak ada jadwal pengganti per anak.');
        }

        // Private reschedule requires H-1 notice; on day H direct Wali to contact RBA (FR-13, U21).
        $sessionDate = $session->tanggal->copy()->startOfDay();
        if ($sessionDate->lte(RbaPeriod::now()->startOfDay())) {
            return back()->with('error', 'Permintaan ganti jadwal Privat hanya tersedia maksimal H-1. Untuk perubahan hari H, silakan Hubungi RBA via WhatsApp.');
        }

        $req = SessionRequest::create([
            'class_session_id' => $session->id,
            'student_id' => $student->id,
            'requested_by' => Auth::id(),
            'jenis' => 'ganti_jadwal_privat',
            'alasan' => $validated['alasan'],
            'tanggal_usulan' => $validated['tanggal_usulan'] ?? null,
            'jam_mulai_usulan' => $validated['jam_mulai_usulan'] ?? null,
            'jam_selesai_usulan' => $validated['jam_selesai_usulan'] ?? null,
            'status' => 'menunggu',
        ]);

        $this->emailService->notifyPemilik(
            eventKey: 'reschedule_requested',
            subject: "Permintaan Ganti Jadwal Privat ({$student->nama_siswa})",
            bodySummary: "{$student->nama_siswa} mengajukan ganti jadwal untuk sesi {$session->tanggal->format('d/m/Y')} ({$session->jamRangeWib()}). Alasan: {$validated['alasan']}. Jadwal lama tetap berlaku sampai Pemilik menyetujui.",
            actionUrl: route('pemilik.classes.index'),
            actionLabel: 'Tinjau Permintaan',
            dedupeSuffix: "sreq:{$req->id}"
        );

        return back()->with('success', 'Permintaan ganti jadwal privat sudah dikirim ke pemilik RBA. Gunakan jadwal lama sampai permintaan disetujui.');
    }

    public function tagihan(Request $request)
    {
        $students = Student::where('user_id', Auth::id())->orderBy('id')->get();
        $studentIds = $students->pluck('id');

        $query = Billing::whereIn('student_id', $studentIds)
            ->with(['student', 'program', 'enrollment.studyClass', 'paymentAttempts'])
            ->latest();

        if ($request->filled('student_id') && $studentIds->contains((int) $request->student_id)) {
            $query->where('student_id', (int) $request->student_id);
        }

        if ($request->filled('periode_bulan')) {
            $query->where('periode_bulan', $request->periode_bulan);
        }

        if (in_array($request->status, ['lunas', 'belum_lunas'], true)) {
            $query->where('status', $request->status)->whereNull('cancelled_at');
        }

        $billings = $query->get();

        return view('wali.tagihan', compact('students', 'billings'));
    }

    // Family-only invoice detail view: strictly no owner verification buttons (FR-09, PRD 04.4, U27).
    public function showTagihan(Billing $billing)
    {
        $this->authorizeBillingOwner($billing);
        $billing->load(['student', 'program', 'enrollment.studyClass.sessions', 'paymentAttempts']);
        $bankAccounts = AppSetting::bankAccounts();

        return view('wali.tagihan-detail', compact('billing', 'bankAccounts'));
    }

    public function showQris(Billing $billing)
    {
        $this->authorizeBillingOwner($billing);
        $billing->load(['student.wali', 'program', 'enrollment.studyClass.sessions']);

        if ($billing->isLunas()) {
            return redirect()->route('wali.tagihan.receipt', $billing);
        }

        if ($billing->isCancelled()) {
            return redirect()->route('wali.tagihan.show', $billing)
                ->with('error', 'Tagihan ini sudah dibatalkan.');
        }

        if ($billing->payment_process_status === 'bukti_sedang_diperiksa') {
            return redirect()->route('wali.tagihan.show', $billing)
                ->with('error', 'Bukti transfer sedang diperiksa. Pergantian metode pembayaran dikunci sementara.');
        }

        $attempt = $this->midtransService->getOrCreateActiveQris($billing);
        $midtransMode = $this->midtransService->mode();
        $isSandboxMode = $midtransMode === 'demo_local';
        $isMidtransSandboxKey = $midtransMode === 'sandbox';
        $qrSvg = in_array($attempt->status, ['failed', 'uncertain'], true)
            ? null
            : $this->midtransService->renderQrSvg($attempt->qris_payload ?: $attempt->order_id);

        return view('wali.bayar-qris', compact('billing', 'attempt', 'qrSvg', 'isSandboxMode', 'isMidtransSandboxKey', 'midtransMode'));
    }

    public function checkQrisStatus(Billing $billing)
    {
        $this->authorizeBillingOwner($billing);

        $attempt = $billing->paymentAttempts()->where('method', 'qris_midtrans')->first();
        if (!$attempt) {
            return redirect()->route('wali.tagihan.qris', $billing);
        }

        $res = $this->midtransService->checkStatus($attempt);
        if ($res['status'] === 'settlement') {
            return redirect()->route('wali.tagihan.receipt', $billing)->with('success', $res['message']);
        }

        $flashType = in_array($res['status'], ['expired', 'needs_review', 'failed'], true) ? 'error' : 'info';

        return redirect()->route('wali.tagihan.qris', $billing)->with($flashType, $res['message']);
    }

    public function regenerateQris(Billing $billing)
    {
        $this->authorizeBillingOwner($billing);

        if ($billing->isLunas() || $billing->isCancelled() || $billing->isPaymentLocked()) {
            return redirect()->route('wali.tagihan.show', $billing)
                ->with('error', 'Kode QR baru belum bisa dibuat. Periksa status tagihan Anda terlebih dahulu.');
        }

        $active = $billing->paymentAttempts()
            ->where('method', 'qris_midtrans')
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();

        if ($active) {
            return redirect()->route('wali.tagihan.qris', $billing)
                ->with('success', 'Kode QR sebelumnya masih bisa digunakan.');
        }

        $this->midtransService->getOrCreateActiveQris($billing);

        return redirect()->route('wali.tagihan.qris', $billing)
            ->with('success', 'Kode QRIS Midtrans baru telah dibuat.');
    }

    public function simulateQrisSettlement(Billing $billing)
    {
        $this->authorizeBillingOwner($billing);

        if ($this->midtransService->isLiveConfigured()) {
            abort(403, 'Simulasi sandbox hanya tersedia saat kunci produksi Midtrans belum aktif.');
        }

        $attempt = $this->midtransService->getOrCreateActiveQris($billing);
        $grossAmount = (string) $billing->total_bayar;
        $statusCode = '200';
        $sig = hash('sha512', $attempt->order_id . $statusCode . $grossAmount . 'rba-sandbox-key');

        $result = $this->midtransService->processNotification([
            'order_id' => $attempt->order_id,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'transaction_status' => 'settlement',
            'signature_key' => $sig,
        ]);

        if ($result['status'] === 'settlement') {
            return redirect()->route('wali.tagihan.receipt', $billing)->with('success', $result['message']);
        }

        return redirect()->route('wali.tagihan.qris', $billing)->with('error', $result['message']);
    }

    public function showTransfer(Billing $billing)
    {
        $this->authorizeBillingOwner($billing);
        $billing->load(['student', 'program', 'enrollment.studyClass.sessions', 'paymentAttempts']);

        if ($billing->isLunas()) {
            return redirect()->route('wali.tagihan.receipt', $billing);
        }

        if ($billing->isCancelled()) {
            return redirect()->route('wali.tagihan.show', $billing)
                ->with('error', 'Tagihan ini sudah dibatalkan.');
        }

        // Expire any past QRIS before allowing method switch.
        $billing->paymentAttempts()
            ->where('method', 'qris_midtrans')
            ->where('status', 'pending')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);

        $activeQris = $billing->paymentAttempts()
            ->where('method', 'qris_midtrans')
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();

        $bankAccounts = array_values(array_filter(AppSetting::bankAccounts(), fn ($acc) => !empty($acc['active'])));

        return view('wali.bayar-transfer', compact('billing', 'bankAccounts', 'activeQris'));
    }

    public function uploadBukti(Request $request, Billing $billing)
    {
        $this->authorizeBillingOwner($billing);

        if ($billing->isLunas() || $billing->isCancelled()) {
            return back()->with('error', 'Bukti transfer tidak dapat diunggah untuk tagihan yang sudah Lunas atau dibatalkan.');
        }

        if ($billing->payment_process_status === 'bukti_sedang_diperiksa') {
            return back()->with('error', 'Bukti sedang diperiksa. Anda tidak perlu membayar atau mengunggah ulang.');
        }

        $validated = $request->validate([
            'bukti_transfer' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'bank_account_label' => 'nullable|string|max:120',
        ], [
            'bukti_transfer.required' => 'Berkas bukti transfer wajib diunggah.',
            'bukti_transfer.mimes' => 'Format berkas harus JPG, PNG, atau PDF.',
            'bukti_transfer.max' => 'Ukuran berkas maksimal 5 MB.',
        ]);

        // Check live provider status before cancelling any active QRIS on switch to bank transfer (RBA-10).
        $activeQrisList = $billing->paymentAttempts()
            ->where('method', 'qris_midtrans')
            ->where('status', 'pending')
            ->get();

        foreach ($activeQrisList as $qrisAttempt) {
            if ($qrisAttempt->expires_at && $qrisAttempt->expires_at->isFuture()) {
                $statusCheck = $this->midtransService->checkStatus($qrisAttempt);
                if ($statusCheck['status'] === 'settlement') {
                    return redirect()->route('wali.tagihan.receipt', $billing)
                        ->with('success', 'Pembayaran QRIS sudah diterima. Anda tidak perlu mengunggah bukti transfer.');
                }
                if ($statusCheck['status'] === 'needs_review') {
                    return redirect()->route('wali.tagihan.show', $billing)
                        ->with('error', 'Pemilik RBA sedang memeriksa pembayaran QRIS Anda. Untuk sementara, Anda belum bisa mengunggah bukti. Jangan bayar lagi.');
                }
                $this->midtransService->cancelActiveQris($qrisAttempt);
            } else {
                $qrisAttempt->update(['status' => 'expired']);
            }
        }

        // Store uploaded proof in private storage with randomized filename (NFR-03).
        $file = $request->file('bukti_transfer');
        $storedPath = Storage::disk('local')->putFile('payment_proofs', $file);

        $orderId = 'RBA-TRF-' . $billing->id . '-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(4));
        PaymentAttempt::create([
            'billing_id' => $billing->id,
            'method' => 'transfer_bank',
            'order_id' => $orderId,
            'amount' => $billing->total_bayar,
            'status' => 'pending',
            'bank_account_label' => $validated['bank_account_label'] ?? 'Transfer Bank RBA',
            'proof_path' => $storedPath,
            'proof_original_name' => $file->getClientOriginalName(),
        ]);

        // Keep payment status strictly belum_lunas; track inspection separately (Revisi #8, FR-08, U15).
        $billing->update([
            'bukti_transfer' => $storedPath,
            'payment_method' => 'transfer_bank',
            'status' => 'belum_lunas',
            'payment_process_status' => 'bukti_sedang_diperiksa',
            'rejection_reason' => null,
        ]);

        AuditLog::record(Auth::id(), 'transfer_proof_uploaded', 'Billing', $billing->id);

        $this->emailService->notifyPemilik(
            eventKey: 'transfer_proof_uploaded',
            subject: "Bukti Transfer Baru {$billing->kode_tagihan} ({$billing->student->nama_siswa})",
            bodySummary: "Wali mengunggah bukti transfer untuk {$billing->kode_tagihan} sebesar Rp " . number_format($billing->total_bayar, 0, ',', '.') . ". Periksa mutasi rekening melalui portal Pemilik (berkas tidak dilampirkan di email).",
            actionUrl: route('pemilik.verifikasi'),
            actionLabel: 'Periksa Mutasi',
            dedupeSuffix: "trf:{$orderId}"
        );

        return redirect()->route('wali.tagihan.show', $billing)
            ->with('success', 'Bukti sedang diperiksa. Anda tidak perlu membayar lagi.');
    }

    public function cancelRegistration(Request $request, Billing $billing)
    {
        $this->authorizeBillingOwner($billing);
        $reason = trim((string) $request->input('reason', 'Dibatalkan oleh Wali sebelum pembayaran.'));

        $result = $this->settlementService->cancelInitialRegistration($billing, Auth::id(), $reason);

        return redirect()->route('wali.tagihan')->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function receipt(Billing $billing)
    {
        $this->authorizeBillingOwner($billing);
        if (!$billing->isLunas()) {
            return redirect()->route('wali.tagihan.show', $billing)
                ->with('error', 'Kuitansi hanya tersedia untuk tagihan yang sudah Lunas.');
        }

        if (empty($billing->receipt_number)) {
            $billing->forceFill([
                'receipt_number' => Billing::nextReceiptNumber($billing->periode_bulan),
                'paid_at' => $billing->paid_at ?: ($billing->tanggal_bayar ? $billing->tanggal_bayar->copy()->startOfDay() : now()),
                'payment_method' => $billing->payment_method ?: 'transfer_bank',
            ])->save();
        }

        $billing->load(['student.wali', 'program', 'enrollment.studyClass.sessions']);
        $verifyUrl = route('receipt.verify', ['receiptNumber' => $billing->receipt_number]);
        $verifyQrSvg = $this->midtransService->renderQrSvg($verifyUrl);

        return view('wali.kuitansi', compact('billing', 'verifyUrl', 'verifyQrSvg'));
    }

    public function viewProof(Billing $billing)
    {
        $this->authorizeBillingOwner($billing);

        return $this->servePrivateProof($billing);
    }

    public function profil()
    {
        $user = Auth::user();
        if (!$user->referral_code) {
            $user->update(['referral_code' => User::generateReferralCode($user->name)]);
        }

        $students = Student::where('user_id', $user->id)
            ->withCount('billings')
            ->withCount(['enrollments as active_enrollments_count' => fn ($q) => $q->whereIn('status', ['aktif', 'disetujui'])])
            ->withCount(['billings as unpaid_billings_count' => fn ($q) => $q->where('status', 'belum_lunas')->whereNull('cancelled_at')])
            ->orderBy('id')
            ->get();

        $emailLogs = EmailLog::where('recipient_user_id', $user->id)->latest()->take(10)->get();
        $myTestimonial = Testimonial::where('user_id', $user->id)->latest()->first();
        $studentIds = $students->pluck('id');
        $canWriteTestimonial = $studentIds->isNotEmpty() && (
            Billing::whereIn('student_id', $studentIds)->where('status', 'lunas')->exists()
            || Enrollment::whereIn('student_id', $studentIds)->where('status', 'aktif')->exists()
        );
        $referredUsersCount = User::where('referred_by_user_id', $user->id)->count();

        return view('wali.profil', compact(
            'user',
            'students',
            'emailLogs',
            'myTestimonial',
            'canWriteTestimonial',
            'referredUsersCount'
        ));
    }

    public function updateProfil(Request $request)
    {
        $user = Auth::user();
        $request->merge([
            'name' => preg_replace('/\s+/', ' ', trim((string) $request->input('name'))),
            'no_hp' => RbaPeriod::normalizePhone($request->input('no_hp')),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'no_hp' => ['required', 'string', 'max:20', 'regex:/^0[0-9]{8,14}$/'],
        ], [
            'no_hp.regex' => 'Format nomor WhatsApp tidak valid (gunakan 08xx atau +62xx).',
        ]);

        $user->update($validated);

        return back()->with('success', 'Profil kontak keluarga berhasil diperbarui.');
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Kata sandi belum sama.',
        ]);

        $user = Auth::user();
        if (!Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi saat ini belum cocok. Silakan coba lagi.']);
        }

        $user->update(['password' => Hash::make($validated['password'])]);
        AuditLog::record($user->id, 'password_changed', 'User', $user->id);

        return back()->with('success', 'Kata sandi berhasil diperbarui.');
    }

    public function storeChild(Request $request)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'nama_siswa' => 'required|string|max:255',
            'tanggal_lahir' => 'required|date|before_or_equal:today',
            'jenjang' => 'required|in:Bimba,SD,SMP,SMA',
            'asal_sekolah' => 'nullable|string|max:255',
            'tanggal_gajian_ortu' => 'required|in:25,28,1,5',
            'alamat' => 'nullable|string|max:500',
        ], [
            'nama_siswa.required' => 'Nama lengkap anak wajib diisi.',
            'tanggal_lahir.required' => 'Tanggal lahir anak wajib diisi.',
            'tanggal_lahir.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
        ]);

        // Guard similar child profile within the same family (FR-02).
        $similar = Student::where('user_id', $user->id)
            ->whereRaw('LOWER(nama_siswa) = ?', [strtolower(trim($validated['nama_siswa']))])
            ->whereDate('tanggal_lahir', $validated['tanggal_lahir'])
            ->first();

        if ($similar) {
            return back()->withErrors([
                'nama_siswa' => "Profil anak serupa sudah ada di akun Anda ({$similar->nama_siswa}, {$similar->nis}). Gunakan profil yang sudah tersedia.",
            ])->withInput();
        }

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

        $createdChild = Student::create([
            'user_id' => $user->id,
            'nis' => $nis,
            'nama_siswa' => trim($validated['nama_siswa']),
            'tanggal_lahir' => $validated['tanggal_lahir'],
            'jenjang' => $validated['jenjang'],
            'asal_sekolah' => !empty($validated['asal_sekolah']) ? trim((string) $validated['asal_sekolah']) : null,
            'nama_ortu' => $user->name,
            'no_wa_ortu' => $user->no_hp ?: '081200000000',
            'tanggal_gajian_ortu' => $validated['tanggal_gajian_ortu'],
            'alamat' => !empty($validated['alamat']) ? trim((string) $validated['alamat']) : null,
            'status_aktif' => true,
        ]);

        // Auto-select the newly created child across session and redirect params (RBA-27).
        $request->session()->put('wali_selected_student_id', $createdChild->id);

        $targetParams = ['student_id' => $createdChild->id];
        if (session('selected_program_id')) {
            $targetParams['program_id'] = session('selected_program_id');
        }

        return redirect()->route('wali.daftar', $targetParams)
            ->with('success', "Profil anak {$createdChild->nama_siswa} berhasil ditambahkan dan dipilih. Sekarang pilih jadwal kelas yang sesuai lalu klik Ajukan Kelas.");
    }

    public function updateChild(Request $request, Student $student)
    {
        $this->authorizeStudentOwner($student);

        $validated = $request->validate([
            'nama_siswa' => 'required|string|max:255',
            'tanggal_lahir' => 'required|date|before_or_equal:today',
            'jenjang' => 'required|in:Bimba,SD,SMP,SMA',
            'asal_sekolah' => 'nullable|string|max:255',
            'tanggal_gajian_ortu' => 'required|in:25,28,1,5',
            'alamat' => 'nullable|string|max:500',
        ]);

        $student->update([
            'nama_siswa' => trim($validated['nama_siswa']),
            'tanggal_lahir' => $validated['tanggal_lahir'],
            'jenjang' => $validated['jenjang'],
            'asal_sekolah' => !empty($validated['asal_sekolah']) ? trim((string) $validated['asal_sekolah']) : null,
            'tanggal_gajian_ortu' => $validated['tanggal_gajian_ortu'],
            'alamat' => !empty($validated['alamat']) ? trim((string) $validated['alamat']) : null,
        ]);

        AuditLog::record(Auth::id(), 'child_updated', 'Student', $student->id, 'Pembaruan profil anak oleh wali');

        return back()->with('success', "Profil anak {$student->nama_siswa} berhasil diperbarui.");
    }

    public function destroyChild(Student $student)
    {
        $this->authorizeStudentOwner($student);

        if ($student->billings()->exists()) {
            return back()->with('error', "Profil {$student->nama_siswa} tidak dapat dihapus permanen karena sudah memiliki riwayat tagihan/kuitansi. Gunakan tombol Nonaktifkan agar arsip keuangan tetap utuh.");
        }

        if ($student->enrollments()->whereIn('status', ['aktif', 'disetujui'])->exists()) {
            return back()->with('error', "Profil {$student->nama_siswa} masih memiliki kelas aktif atau disetujui. Batalkan pendaftaran terlebih dahulu sebelum menghapus.");
        }

        $name = $student->nama_siswa;
        $student->delete();
        AuditLog::record(Auth::id(), 'child_deleted', 'Student', null, "Wali menghapus profil anak {$name} (tanpa transaksi)");

        return back()->with('success', "Profil anak {$name} berhasil dihapus dari daftar.");
    }

    public function deactivateChild(Student $student)
    {
        $this->authorizeStudentOwner($student);

        if ($student->hasActiveUnpaidBilling()) {
            return back()->with('error', "Selesaikan tagihan Belum Lunas {$student->nama_siswa} terlebih dahulu sebelum menonaktifkan profil.");
        }

        $res = $this->lifecycleService->stop(
            $student,
            RbaPeriod::now()->toDateString(),
            'Dinonaktifkan oleh Wali Murid melalui halaman Profil.',
            Auth::id(),
            'wali'
        );

        return back()->with('success', $res['message']);
    }

    public function storeTestimonial(Request $request)
    {
        $user = Auth::user();
        $studentIds = Student::where('user_id', $user->id)->pluck('id');
        $eligible = $studentIds->isNotEmpty() && (
            Billing::whereIn('student_id', $studentIds)->where('status', 'lunas')->exists()
            || Enrollment::whereIn('student_id', $studentIds)->where('status', 'aktif')->exists()
        );

        if (!$eligible) {
            return back()->with('error', 'Ulasan hanya dapat ditulis setelah memiliki minimal satu kelas aktif atau tagihan Lunas.');
        }

        $validated = $request->validate([
            'student_id' => 'nullable|exists:students,id',
            'rating' => 'required|integer|min:1|max:5',
            'isi' => 'required|string|min:15|max:500',
        ], [
            'isi.min' => 'Tulis ulasan minimal 15 karakter.',
        ]);

        if (!empty($validated['student_id']) && !$studentIds->contains((int) $validated['student_id'])) {
            abort(403);
        }

        Testimonial::updateOrCreate(
            ['user_id' => $user->id],
            [
                'student_id' => $validated['student_id'] ?? null,
                'rating' => $validated['rating'],
                'isi' => trim($validated['isi']),
                'is_published' => false,
            ]
        );

        return back()->with('success', 'Terima kasih atas ulasan Anda. Pemilik RBA akan meninjau sebelum menampilkannya di halaman utama website.');
    }

    private function resolveSelectedStudent(Request $request, $students): ?Student
    {
        if ($students->isEmpty()) {
            return null;
        }

        if ($request->filled('student_id')) {
            $found = $students->firstWhere('id', (int) $request->query('student_id'));
            if ($found) {
                $request->session()->put('wali_selected_student_id', $found->id);
                return $found;
            }
        }

        $savedId = $request->session()->get('wali_selected_student_id');
        if ($savedId) {
            $found = $students->firstWhere('id', (int) $savedId);
            if ($found) {
                return $found;
            }
        }

        return $students->first();
    }

    private function authorizeStudentOwner(?Student $student): void
    {
        if (!$student || (int) $student->user_id !== (int) Auth::id()) {
            abort(403, 'Anda tidak berhak mengakses data keluarga lain.');
        }
    }

    private function authorizeBillingOwner(Billing $billing): void
    {
        $billing->loadMissing('student');
        $this->authorizeStudentOwner($billing->student);
    }

    private function servePrivateProof(Billing $billing)
    {
        $path = $billing->bukti_transfer;
        if (!$path) {
            abort(404);
        }

        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->response($path);
        }

        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->response($path);
        }

        abort(404);
    }
}
