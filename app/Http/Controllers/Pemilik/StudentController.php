<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Program;
use App\Models\ProgressReport;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\EmailNotificationService;
use App\Services\EnrollmentEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StudentController extends Controller
{
    public function __construct(
        private EnrollmentEligibilityService $eligibilityService,
        private EmailNotificationService $emailService
    ) {}

    public function index(Request $request)
    {
        $query = Student::with(['wali', 'enrollments.studyClass', 'activeUnpaidBillings']);

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('nama_siswa', 'like', "%{$s}%")
                  ->orWhere('nis', 'like', "%{$s}%")
                  ->orWhere('nama_ortu', 'like', "%{$s}%")
                  ->orWhereHas('wali', fn ($wq) => $wq->where('email', 'like', "%{$s}%"));
            });
        }

        if ($request->filled('jenjang')) {
            $query->where('jenjang', $request->jenjang);
        }

        $students = $query->latest()->get();
        $walis = User::where('role', 'wali')->orderBy('name')->get();
        $programs = Program::where('status_aktif', true)->with(['studyClasses' => fn ($q) => $q->where('status_terbit', 'dibuka')])->get();
        $classes = StudyClass::with('program')->where('status_terbit', 'dibuka')->orderBy('nama_kelas')->get();

        return view('pemilik.students.index', compact('students', 'walis', 'programs', 'classes'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'nama_siswa' => 'required|string|max:255',
            'tanggal_lahir' => 'nullable|date|before_or_equal:today',
            'jenjang' => 'required|in:Bimba,SD,SMP,SMA',
            'asal_sekolah' => 'nullable|string|max:255',
            'nama_ortu' => 'required|string|max:255',
            'no_wa_ortu' => 'required|string|max:20',
            'tanggal_gajian_ortu' => 'required|in:25,28,1,5',
            'alamat' => 'nullable|string',
        ], [
            'nama_siswa.required' => 'Nama siswa wajib diisi.',
            'tanggal_lahir.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
            'nama_ortu.required' => 'Nama orang tua wajib diisi.',
            'no_wa_ortu.required' => 'Nomor WhatsApp orang tua wajib diisi.',
        ]);

        // Prevent duplicate child profile within the same linked family (FR-02).
        if (!empty($validated['user_id']) && !empty($validated['tanggal_lahir'])) {
            $similar = Student::where('user_id', $validated['user_id'])
                ->whereRaw('LOWER(nama_siswa) = ?', [strtolower(trim($validated['nama_siswa']))])
                ->whereDate('tanggal_lahir', $validated['tanggal_lahir'])
                ->first();
            if ($similar) {
                return back()->with('error', "Profil siswa serupa sudah ada pada keluarga tersebut ({$similar->nama_siswa}, {$similar->nis}).");
            }
        }

        $validated['nis'] = $this->generateNis();
        $validated['status_aktif'] = true;

        $student = Student::create($validated);
        AuditLog::record(Auth::id(), 'student_created', 'Student', $student->id);

        return back()->with('success', "Data siswa {$student->nama_siswa} ({$student->nis}) berhasil ditambahkan.");
    }

    // Owner-assisted registration for existing or invited new families; always enters approval queue without auto-approving (FR-02, U04).
    public function assistEnroll(Request $request)
    {
        $request->merge([
            'email_wali' => strtolower(trim((string) $request->input('email_wali'))),
        ]);

        $validated = $request->validate([
            'email_wali' => 'required|email|max:255',
            'nama_wali' => 'required|string|max:255',
            'no_wa_wali' => 'required|string|max:20',
            'student_id' => 'nullable|exists:students,id',
            'nama_siswa' => 'nullable|string|max:255',
            'tanggal_lahir' => 'nullable|date|before_or_equal:today',
            'jenjang' => 'nullable|in:Bimba,SD,SMP,SMA',
            'asal_sekolah' => 'nullable|string|max:255',
            'program_id' => 'required|exists:programs,id',
            'study_class_id' => 'nullable|exists:study_classes,id',
            'periode_bulan' => 'nullable|date_format:Y-m',
            'catatan_wali' => 'nullable|string|max:500',
        ], [
            'email_wali.required' => 'Email wali wajib diisi untuk mencari akun atau mengirim undangan.',
            'program_id.required' => 'Program belajar wajib dipilih.',
            'tanggal_lahir.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
        ]);

        $wali = User::where('email', $validated['email_wali'])->first();
        $invitedNewAccount = false;
        $invitationUrl = null;

        if ($wali && $wali->isPemilik()) {
            return back()->with('error', 'Email tersebut terdaftar sebagai akun Pemilik, bukan akun keluarga Wali.');
        }

        if (!$wali) {
            $rawToken = Str::random(64);
            $wali = User::create([
                'name' => trim($validated['nama_wali']),
                'email' => $validated['email_wali'],
                'no_hp' => trim($validated['no_wa_wali']),
                'password' => Hash::make(Str::random(24)),
                'role' => 'wali',
                'email_verified_at' => null,
                'activation_token' => hash('sha256', $rawToken),
                'activation_expires_at' => now()->addHours(48),
                'is_invited' => true,
            ]);

            $invitationUrl = route('invitation.show', ['token' => $rawToken]);
            $this->emailService->send(
                eventKey: 'family_invitation',
                recipientEmail: $wali->email,
                subject: 'Undangan Aktivasi Akun Keluarga Rumah Belajar Anakku',
                bodySummary: "Pemilik RBA telah membantu menyiapkan pendaftaran keluarga Anda. Klik tautan sekali pakai berikut untuk membuat kata sandi (minimal 8 karakter), menyetujui ketentuan layanan, dan meneruskan pengajuan kelas ke antrean persetujuan.",
                actionUrl: $invitationUrl,
                actionLabel: 'Aktifkan Akun Keluarga',
                recipientUser: $wali
            );
            $invitedNewAccount = true;
        }

        $student = null;
        if (!empty($validated['student_id'])) {
            $student = Student::where('id', $validated['student_id'])
                ->where('user_id', $wali->id)
                ->first();
        }

        if (!$student) {
            if (empty($validated['nama_siswa']) || empty($validated['jenjang'])) {
                return back()->with('error', 'Pilih siswa yang sudah terdaftar atau isi nama lengkap dan jenjang anak baru.');
            }

            $existingSimilar = Student::where('user_id', $wali->id)
                ->whereRaw('LOWER(nama_siswa) = ?', [strtolower(trim($validated['nama_siswa']))])
                ->when(!empty($validated['tanggal_lahir']), fn ($q) => $q->whereDate('tanggal_lahir', $validated['tanggal_lahir']))
                ->first();

            $student = $existingSimilar ?: Student::create([
                'user_id' => $wali->id,
                'nis' => $this->generateNis(),
                'nama_siswa' => trim($validated['nama_siswa']),
                'tanggal_lahir' => $validated['tanggal_lahir'] ?? null,
                'jenjang' => $validated['jenjang'],
                'asal_sekolah' => !empty($validated['asal_sekolah']) ? trim((string) $validated['asal_sekolah']) : null,
                'nama_ortu' => $wali->name,
                'no_wa_ortu' => $wali->no_hp ?: trim($validated['no_wa_wali']),
                'tanggal_gajian_ortu' => '1',
                'status_aktif' => true,
            ]);
        }

        $program = Program::findOrFail($validated['program_id']);
        $studyClass = !empty($validated['study_class_id']) ? StudyClass::find($validated['study_class_id']) : null;
        $periode = ($validated['periode_bulan'] ?? null) ?: ($studyClass?->periode_bulan ?: now()->addMonth()->format('Y-m'));

        // Invited unactivated accounts stay as draf (no capacity deducted) until Wali activates & accepts terms (FR-02).
        $initialStatus = $wali->isActivated() ? 'menunggu_persetujuan' : 'draf';

        $res = $this->eligibilityService->submitRequest(
            actor: Auth::user(),
            student: $student,
            program: $program,
            studyClass: $studyClass,
            periodeBulan: $periode,
            pilihModul: false,
            catatanWali: $validated['catatan_wali'] ?? 'Didaftarkan atas persetujuan wali melalui bantuan Pemilik.',
            jalur: 'bantuan_pemilik',
            initialStatus: $initialStatus
        );

        if (!$res['ok']) {
            return back()->with('error', $res['message'])->withInput();
        }

        $msg = $invitedNewAccount
            ? "Undangan aktivasi dikirim ke {$wali->email}. Pilihan kelas disimpan sebagai Draf ({$res['enrollment']->kode_pendaftaran}) hingga wali mengaktifkan akun."
            : "Pengajuan {$res['enrollment']->kode_pendaftaran} untuk {$student->nama_siswa} berhasil masuk antrean persetujuan (tidak otomatis disetujui).";

        if ($invitationUrl && in_array(config('mail.default'), ['log', 'array'], true)) {
            $request->session()->flash('demo_invitation_url', $invitationUrl);
        }

        return back()->with('success', $msg);
    }

    public function markStopped(Request $request, Student $student)
    {
        $validated = $request->validate([
            'berhenti_at' => 'required|date',
            'alasan_berhenti' => 'required|string|max:400',
        ], [
            'alasan_berhenti.required' => 'Alasan berhenti wajib dicatat.',
        ]);

        DB::transaction(function () use ($student, $validated) {
            $student->update([
                'status_aktif' => false,
                'berhenti_at' => $validated['berhenti_at'],
                'alasan_berhenti' => $validated['alasan_berhenti'],
            ]);

            $activeEnrollments = $student->enrollments()->whereIn('status', ['aktif', 'disetujui'])->get();
            foreach ($activeEnrollments as $enr) {
                $enr->update([
                    'status' => 'berhenti',
                    'berhenti_at' => $validated['berhenti_at'],
                    'alasan_berhenti' => $validated['alasan_berhenti'],
                ]);
                if ($enr->study_class_id) {
                    StudyClass::lockForUpdate()->find($enr->study_class_id)?->syncRemainingQuota();
                }
            }

            AuditLog::record(Auth::id(), 'student_stopped', 'Student', $student->id, $validated['alasan_berhenti']);
        });

        return back()->with('success', "Status {$student->nama_siswa} dicatat berhenti mulai {$validated['berhenti_at']}. Penerbitan SPP berikutnya dihentikan otomatis.");
    }

    public function reactivate(Student $student)
    {
        $student->update([
            'status_aktif' => true,
            'berhenti_at' => null,
            'alasan_berhenti' => null,
        ]);

        AuditLog::record(Auth::id(), 'student_reactivated', 'Student', $student->id, 'Siswa diaktifkan kembali');

        return back()->with('success', "Status {$student->nama_siswa} berhasil diaktifkan kembali.");
    }

    public function storeProgressReport(Request $request, Student $student)
    {
        $validated = $request->validate([
            'study_class_id' => 'nullable|exists:study_classes,id',
            'periode_bulan' => 'required|date_format:Y-m',
            'nilai_rata' => 'nullable|integer|min:0|max:100',
            'pemahaman' => 'required|in:Sangat Baik,Baik,Cukup,Perlu Pendampingan',
            'catatan_tentor' => 'required|string|max:1000',
            'rekomendasi_rumah' => 'nullable|string|max:500',
        ]);

        $report = ProgressReport::create($validated + [
            'student_id' => $student->id,
            'created_by' => Auth::id(),
        ]);

        $wali = $student->wali;
        if ($wali) {
            $this->emailService->send(
                eventKey: 'progress_report_published',
                recipientEmail: $wali->email,
                subject: "Rapor Perkembangan Belajar {$student->nama_siswa} ({$report->periode_bulan})",
                bodySummary: "Pemahaman: {$report->pemahaman}" . ($report->nilai_rata !== null ? " (Skor: {$report->nilai_rata}/100)" : '') . ". Catatan tentor: {$report->catatan_tentor}",
                actionUrl: route('wali.jadwal', ['student_id' => $student->id]),
                actionLabel: 'Lihat Rapor',
                recipientUser: $wali,
                dedupeKey: "rapor:{$report->id}"
            );
        }

        return back()->with('success', "Rapor perkembangan {$student->nama_siswa} periode {$report->periode_bulan} tersimpan.");
    }

    public function storeCertificate(Request $request, Student $student)
    {
        $validated = $request->validate([
            'program_id' => 'nullable|exists:programs,id',
            'judul_pencapaian' => 'required|string|max:160',
            'periode_label' => 'required|string|max:60',
        ]);

        $prefix = 'CERT-' . now()->format('Ym') . '-';
        $last = Certificate::where('nomor_sertifikat', 'like', $prefix . '%')
            ->pluck('nomor_sertifikat')
            ->map(fn (string $n) => (int) substr($n, strlen($prefix)))
            ->max() ?? 0;
        $nomor = $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);

        $cert = Certificate::create([
            'student_id' => $student->id,
            'program_id' => $validated['program_id'] ?? null,
            'nomor_sertifikat' => $nomor,
            'judul_pencapaian' => trim($validated['judul_pencapaian']),
            'periode_label' => trim($validated['periode_label']),
            'tanggal_terbit' => now()->toDateString(),
            'issued_by' => Auth::id(),
        ]);

        $wali = $student->wali;
        if ($wali) {
            $this->emailService->send(
                eventKey: 'certificate_issued',
                recipientEmail: $wali->email,
                subject: "Sertifikat Baru untuk {$student->nama_siswa} ({$cert->nomor_sertifikat})",
                bodySummary: "Selamat! {$student->nama_siswa} meraih sertifikat \"{$cert->judul_pencapaian}\" ({$cert->periode_label}).",
                actionUrl: route('wali.certificate.show', $cert),
                actionLabel: 'Lihat & Cetak Sertifikat',
                recipientUser: $wali,
                dedupeKey: "cert:{$cert->id}"
            );
        }

        return back()->with('success', "Sertifikat {$cert->nomor_sertifikat} berhasil diterbitkan untuk {$student->nama_siswa}.");
    }

    public function showCertificate(Certificate $certificate)
    {
        $certificate->load(['student', 'program', 'issuer']);
        return view('shared.certificate', compact('certificate'));
    }

    public function update(Request $request, Student $student)
    {
        $validated = $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'nama_siswa' => 'required|string|max:255',
            'tanggal_lahir' => 'nullable|date|before_or_equal:today',
            'jenjang' => 'required|in:Bimba,SD,SMP,SMA',
            'asal_sekolah' => 'nullable|string|max:255',
            'nama_ortu' => 'required|string|max:255',
            'no_wa_ortu' => 'required|string|max:20',
            'tanggal_gajian_ortu' => 'required|in:25,28,1,5',
            'alamat' => 'nullable|string',
            'status_aktif' => 'required|boolean',
        ]);

        $student->update($validated);
        AuditLog::record(Auth::id(), 'student_updated', 'Student', $student->id);

        return back()->with('success', 'Data siswa berhasil diperbarui.');
    }

    public function destroy(Student $student)
    {
        if ($student->billings()->exists()) {
            return back()->with('error', 'Siswa tidak dapat dihapus karena sudah memiliki riwayat tagihan. Gunakan fitur Tandai Berhenti.');
        }

        DB::transaction(function () use ($student) {
            $classIds = $student->enrollments()->whereNotNull('study_class_id')->pluck('study_class_id')->unique();
            $student->delete();
            foreach ($classIds as $classId) {
                StudyClass::lockForUpdate()->find($classId)?->syncRemainingQuota();
            }
        });

        return back()->with('success', 'Data siswa berhasil dihapus.');
    }

    private function generateNis(): string
    {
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

        return $nis;
    }
}
