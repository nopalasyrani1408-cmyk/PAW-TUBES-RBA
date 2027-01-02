<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\PromoCode;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\Testimonial;
use App\Models\TrialRequest;
use App\Models\Tutor;
use App\Models\User;
use App\Services\EmailNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        private EmailNotificationService $emailService
    ) {}

    public function beranda()
    {
        $programs = Program::where('status_aktif', true)
            ->with(['studyClasses' => function ($q) {
                $q->where('status_terbit', 'dibuka')->with('sessions');
            }])
            ->orderBy('id')
            ->get();

        $activeStudentsCount = Student::where('status_aktif', true)->count();
        $openClassesCount = $programs->sum(fn ($p) => $p->studyClasses->count());
        $termsText = AppSetting::termsText();
        $testimonials = Testimonial::with(['user', 'student'])
            ->where('is_published', true)
            ->latest()
            ->take(6)
            ->get();
        $tutors = Tutor::where('status_aktif', true)
            ->orderBy('id')
            ->take(6)
            ->get();
        $activePromos = PromoCode::where('status_aktif', true)
            ->where(function ($q) {
                $q->whereNull('berlaku_hingga')->orWhereDate('berlaku_hingga', '>=', now()->toDateString());
            })
            ->latest()
            ->take(3)
            ->get();

        $rbaSettings = [
            'name' => AppSetting::getValue('rba_name', 'Rumah Belajar Anakku (RBA)'),
            'address' => AppSetting::getValue('rba_address', 'Perumahan Sawangan Permai, Depok'),
            'whatsapp' => AppSetting::getValue('rba_whatsapp', '0812-3456-7890'),
            'email' => AppSetting::getValue('rba_email', 'halo@rumahbelajaranakku.id'),
            'wa_hours' => AppSetting::getValue('rba_wa_hours', 'Senin - Sabtu, 08.00 - 20.00 WIB'),
        ];

        return view('beranda', compact('programs', 'activeStudentsCount', 'openClassesCount', 'termsText', 'testimonials', 'tutors', 'activePromos', 'rbaSettings'));
    }

    public function storeTrialRequest(Request $request)
    {
        $request->merge([
            'no_wa' => \App\Support\RbaPeriod::normalizePhone($request->input('no_wa')),
        ]);

        $validated = $request->validate([
            'nama_wali' => 'required|string|max:120',
            'no_wa' => ['required', 'string', 'max:30', 'regex:/^0[0-9]{8,14}$/'],
            'email' => 'nullable|email|max:160',
            'nama_anak' => 'required|string|max:120',
            'jenjang' => 'required|in:Bimba,SD,SMP,SMA',
            'program_id' => 'nullable|exists:programs,id',
            'jadwal_pilihan' => 'nullable|string|max:120',
            'catatan' => 'nullable|string|max:400',
        ], [
            'no_wa.regex' => 'Format nomor WhatsApp tidak valid (gunakan 08xx atau +62xx).',
        ]);

        $trial = TrialRequest::create($validated + ['status' => 'menunggu']);

        $this->emailService->notifyPemilik(
            eventKey: 'trial_request_new',
            subject: "Permintaan Kelas Percobaan: {$trial->nama_anak} ({$trial->jenjang})",
            bodySummary: "Wali: {$trial->nama_wali} ({$trial->no_wa}). Jadwal pilihan: " . ($trial->jadwal_pilihan ?: '-') . ". Segera hubungi melalui menu Pendaftaran.",
            actionUrl: route('pemilik.enrollments.index'),
            actionLabel: 'Buka Pendaftaran',
            dedupeSuffix: "trial:{$trial->id}"
        );

        return redirect()->to(route('beranda') . '#program')
            ->with('success', "Permintaan kelas percobaan untuk {$trial->nama_anak} berhasil dikirim. Pemilik RBA akan segera menghubungi Anda via WhatsApp.");
    }

    public function verifyReceipt(string $receiptNumber)
    {
        $billing = Billing::with(['student', 'program', 'enrollment.studyClass'])
            ->where('receipt_number', $receiptNumber)
            ->where('status', 'lunas')
            ->whereNull('cancelled_at')
            ->first();

        $maskedStudent = null;
        if ($billing && $billing->student) {
            $parts = preg_split('/\s+/', trim($billing->student->nama_siswa));
            $maskedStudent = collect($parts)->map(function (string $w) {
                if (strlen($w) <= 2) {
                    return substr($w, 0, 1) . '*';
                }
                return substr($w, 0, 2) . str_repeat('*', min(4, strlen($w) - 2));
            })->join(' ');
        }

        return view('receipt-verify', compact('billing', 'receiptNumber', 'maskedStudent'));
    }

    // Preserves chosen program, class, and period across auth and activation.
    public function selectProgram(Request $request, Program $program)
    {
        if (!$program->status_aktif) {
            return redirect()->route('beranda')->with('error', 'Program ini belum tersedia. Silakan pilih program lain.');
        }

        $request->session()->put('selected_program_id', $program->id);

        $studyClassId = $request->query('study_class_id');
        if ($studyClassId && StudyClass::where('id', (int) $studyClassId)->where('program_id', $program->id)->exists()) {
            $request->session()->put('selected_study_class_id', (int) $studyClassId);
        } else {
            $request->session()->forget('selected_study_class_id');
        }

        $periode = (string) $request->query('periode', '');
        if (preg_match('/^\d{4}-\d{2}$/', $periode)) {
            $request->session()->put('selected_periode_bulan', $periode);
        } else {
            $request->session()->forget('selected_periode_bulan');
        }

        if (Auth::check()) {
            if (Auth::user()->isWali()) {
                return redirect()->route('wali.daftar', $this->selectedProgramParams($program->id));
            }
            return redirect()->route('pemilik.enrollments.index');
        }

        return redirect()->route('login');
    }

    public function showLogin()
    {
        if (Auth::check()) {
            return $this->redirectAfterAuth(Auth::user());
        }

        $selectedProgram = session('selected_program_id')
            ? Program::find(session('selected_program_id'))
            : null;
        $selectedStudyClass = session('selected_study_class_id')
            ? StudyClass::find(session('selected_study_class_id'))
            : null;
        $selectedPeriode = session('selected_periode_bulan');

        return view('auth.login', compact('selectedProgram', 'selectedStudyClass', 'selectedPeriode'));
    }

    public function login(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'role' => 'nullable|in:pemilik,wali',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
            'role.in' => 'Peran masuk tidak valid.',
        ]);

        $throttleKey = 'login:' . sha1($validated['email'] . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()->withErrors([
                'email' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.",
            ])->onlyInput('email', 'role');
        }

        $credentials = [
            'email' => $validated['email'],
            'password' => $validated['password'],
        ];

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::clear($throttleKey);
            $user = Auth::user();

            if (!$user->isActivated()) {
                Auth::logout();
                $request->session()->put('pending_activation_email', $user->email);

                return redirect()->route('activation.notice')
                    ->with('error', 'Buka tautan di email untuk mengaktifkan akun. Jika email belum masuk, minta tautan baru.');
            }

            $selectedRole = $validated['role'] ?? null;
            if ($selectedRole && $user->role !== $selectedRole) {
                $actualRoleLabel = $user->isPemilik() ? 'Pemilik' : 'Wali Murid';
                Auth::logout();

                return back()->withErrors([
                    'email' => "Akun ini terdaftar sebagai {$actualRoleLabel}. Silakan pilih peran {$actualRoleLabel} pada tab Masuk sebagai.",
                ])->onlyInput('email', 'role');
            }

            $request->session()->regenerate();
            return $this->redirectAfterAuth($user);
        }

        RateLimiter::hit($throttleKey, 60);

        return back()->withErrors([
            'email' => 'Email atau kata sandi yang Anda masukkan salah.',
        ])->onlyInput('email', 'role');
    }

    public function showRegister()
    {
        if (Auth::check()) {
            return $this->redirectAfterAuth(Auth::user());
        }

        $termsText = AppSetting::termsText();
        $privacyText = AppSetting::privacyText();
        $selectedProgram = session('selected_program_id')
            ? Program::find(session('selected_program_id'))
            : null;
        $selectedStudyClass = session('selected_study_class_id')
            ? StudyClass::find(session('selected_study_class_id'))
            : null;
        $selectedPeriode = session('selected_periode_bulan');

        return view('auth.register', compact('termsText', 'privacyText', 'selectedProgram', 'selectedStudyClass', 'selectedPeriode'));
    }

    public function register(Request $request)
    {
        $request->merge([
            'name' => preg_replace('/\s+/', ' ', trim((string) $request->input('name'))),
            'email' => strtolower(trim((string) $request->input('email'))),
            'no_hp' => \App\Support\RbaPeriod::normalizePhone($request->input('no_hp')),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'no_hp' => ['required', 'string', 'max:20', 'regex:/^0[0-9]{8,14}$/'],
            'password' => 'required|string|min:8|confirmed',
            'accept_terms' => 'accepted',
        ], [
            'name.required' => 'Nama lengkap wali wajib diisi.',
            'email.required' => 'Email aktif wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar. Silakan masuk menggunakan akun Anda.',
            'no_hp.required' => 'Nomor WhatsApp wajib diisi.',
            'no_hp.regex' => 'Format nomor WhatsApp tidak valid (gunakan 08xx atau +62xx, minimal 9 digit).',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Kata sandi belum sama.',
            'accept_terms.accepted' => 'Anda wajib menyetujui Ketentuan Layanan RBA (v2.0) sebelum mendaftar.',
        ]);

        $rawToken = Str::random(64);
        $referredByUserId = null;
        $initialCredit = 0;

        $inputRef = strtoupper(trim((string) $request->input('referral_code', '')));
        if ($inputRef !== '') {
            $referrer = User::where('referral_code', $inputRef)->first();
            if ($referrer) {
                $referredByUserId = $referrer->id;
                $initialCredit = 25000;
            }
        }

        // Public registration always creates a Wali account regardless of request payload (FR-01, U03).
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'no_hp' => $validated['no_hp'],
            'referral_code' => User::generateReferralCode($validated['name']),
            'referred_by_user_id' => $referredByUserId,
            'referral_credit' => $initialCredit,
            'password' => Hash::make($validated['password']),
            'role' => 'wali',
            'email_verified_at' => null,
            'activation_token' => hash('sha256', $rawToken),
            'activation_expires_at' => now()->addHours(24),
            'terms_version' => 'v2.0',
            'terms_accepted_at' => now(),
            'is_invited' => false,
        ]);

        $activationUrl = route('activation.verify', ['token' => $rawToken]);
        $this->emailService->send(
            eventKey: 'account_activation',
            recipientEmail: $user->email,
            subject: 'Aktivasi Akun Keluarga Rumah Belajar Anakku',
            bodySummary: "Klik tautan aktivasi sekali pakai berikut untuk mengaktifkan akun keluarga Anda (berlaku 24 jam). Setelah aktif, pilihan program sebelumnya akan dilanjutkan otomatis.",
            actionUrl: $activationUrl,
            actionLabel: 'Aktifkan Akun',
            recipientUser: $user
        );

        AuditLog::record($user->id, 'wali_registered', 'User', $user->id, 'Pendaftaran mandiri, ketentuan v2.0 disetujui');

        $request->session()->put('pending_activation_email', $user->email);
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $request->session()->flash('demo_activation_url', $activationUrl);
        }

        return redirect()->route('activation.notice')
            ->with('success', 'Akun sudah dibuat. Buka email Anda untuk mengaktifkannya. Tautan hanya bisa digunakan sekali.');
    }

    public function activationNotice(Request $request)
    {
        $email = $request->session()->get('pending_activation_email');
        $demoUrl = $request->session()->get('demo_activation_url');

        return view('auth.activation-notice', compact('email', 'demoUrl'));
    }

    public function activate(Request $request, string $token)
    {
        $hashed = hash('sha256', $token);
        $user = User::where('activation_token', $hashed)->first();

        if (!$user || $user->isActivated()) {
            return redirect()->route('activation.notice')
                ->with('error', 'Tautan aktivasi ini sudah tidak bisa digunakan. Silakan minta tautan baru.');
        }

        if ($user->activation_expires_at && $user->activation_expires_at->isPast()) {
            $request->session()->put('pending_activation_email', $user->email);
            return redirect()->route('activation.notice')
                ->with('error', 'Tautan aktivasi telah kedaluwarsa. Klik Kirim Ulang untuk mendapatkan tautan baru.');
        }

        $user->update([
            'email_verified_at' => now(),
            'activation_token' => null,
            'activation_expires_at' => null,
        ]);

        $this->promoteDraftEnrollments($user);

        AuditLog::record($user->id, 'account_activated', 'User', $user->id);

        Auth::login($user);
        $request->session()->regenerate();

        return $this->redirectAfterAuth($user, 'Akun keluarga berhasil diaktifkan. Silakan lengkapi profil anak atau lanjutkan pengajuan kelas.');
    }

    public function resendActivation(Request $request)
    {
        $email = strtolower(trim((string) ($request->input('email') ?: $request->session()->get('pending_activation_email'))));
        if ($email === '') {
            return back()->with('error', 'Masukkan alamat email yang digunakan saat mendaftar.');
        }

        $user = User::where('email', $email)->whereNull('email_verified_at')->first();
        if (!$user) {
            return back()->with('success', 'Jika email terdaftar dan belum aktif, tautan aktivasi baru telah dikirim.');
        }

        $rawToken = Str::random(64);
        $user->update([
            'activation_token' => hash('sha256', $rawToken),
            'activation_expires_at' => now()->addHours(24),
        ]);

        $activationUrl = $user->is_invited
            ? route('invitation.show', ['token' => $rawToken])
            : route('activation.verify', ['token' => $rawToken]);

        $this->emailService->send(
            eventKey: 'account_activation_resend',
            recipientEmail: $user->email,
            subject: 'Tautan Aktivasi Baru Akun Rumah Belajar Anakku',
            bodySummary: 'Gunakan tautan aktivasi sekali pakai baru ini (berlaku 24 jam). Tautan sebelumnya sudah tidak berlaku.',
            actionUrl: $activationUrl,
            actionLabel: 'Aktifkan Akun',
            recipientUser: $user
        );

        $request->session()->put('pending_activation_email', $user->email);
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $request->session()->flash('demo_activation_url', $activationUrl);
        }

        return back()->with('success', 'Tautan aktivasi baru telah dikirim ke email Anda.');
    }

    public function showInvitation(string $token)
    {
        $hashed = hash('sha256', $token);
        $user = User::where('activation_token', $hashed)->first();

        if (!$user || $user->isActivated() || ($user->activation_expires_at && $user->activation_expires_at->isPast())) {
            return redirect()->route('activation.notice')
                ->with('error', 'Tautan undangan sudah dipakai atau kedaluwarsa. Minta Pemilik RBA atau klik Kirim Ulang.');
        }

        $termsText = AppSetting::termsText();

        return view('auth.invitation', compact('user', 'token', 'termsText'));
    }

    public function acceptInvitation(Request $request, string $token)
    {
        $hashed = hash('sha256', $token);
        $user = User::where('activation_token', $hashed)->first();

        if (!$user || $user->isActivated() || ($user->activation_expires_at && $user->activation_expires_at->isPast())) {
            return redirect()->route('activation.notice')
                ->with('error', 'Tautan undangan tidak valid atau kedaluwarsa.');
        }

        $validated = $request->validate([
            'password' => 'required|string|min:8|confirmed',
            'accept_terms' => 'accepted',
        ], [
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Kata sandi belum sama.',
            'accept_terms.accepted' => 'Anda wajib menyetujui Ketentuan Layanan RBA (v2.0).',
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
            'activation_token' => null,
            'activation_expires_at' => null,
            'terms_version' => 'v2.0',
            'terms_accepted_at' => now(),
        ]);

        $this->promoteDraftEnrollments($user);
        AuditLog::record($user->id, 'invitation_accepted', 'User', $user->id);

        Auth::login($user);
        $request->session()->regenerate();

        return $this->redirectAfterAuth($user, 'Undangan akun aktif. Pengajuan kelas draf Anda kini diteruskan ke antrean persetujuan Pemilik.');
    }

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'email' => 'required|email',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $user = User::where('email', $validated['email'])->first();

        if ($user) {
            $rawToken = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                [
                    'token' => hash('sha256', $rawToken),
                    'created_at' => now(),
                ]
            );

            $resetUrl = route('password.reset', ['token' => $rawToken, 'email' => $user->email]);
            $this->emailService->send(
                eventKey: 'password_reset',
                recipientEmail: $user->email,
                subject: 'Atur Ulang Kata Sandi Rumah Belajar Anakku',
                bodySummary: 'Klik tautan sekali pakai berikut untuk mengatur ulang kata sandi (minimal 8 karakter). Berlaku selama 60 menit. Semua sesi lama akan diakhiri setelah kata sandi berubah.',
                actionUrl: $resetUrl,
                actionLabel: 'Atur Ulang Kata Sandi',
                recipientUser: $user
            );

            if (in_array(config('mail.default'), ['log', 'array'], true)) {
                $request->session()->flash('demo_reset_url', $resetUrl);
            }
        }

        return back()->with('success', 'Jika alamat email terdaftar di RBA, tautan pemulihan kata sandi telah dikirim.');
    }

    public function showResetPassword(Request $request, string $token)
    {
        $email = strtolower(trim((string) $request->query('email', '')));

        return view('auth.reset-password', compact('token', 'email'));
    }

    public function resetPassword(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'email.required' => 'Email wajib diisi.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Kata sandi belum sama.',
        ]);

        $record = DB::table('password_reset_tokens')
            ->where('email', $validated['email'])
            ->first();

        if (!$record || !hash_equals((string) $record->token, hash('sha256', $validated['token']))) {
            return back()->withErrors(['email' => 'Tautan pemulihan sudah dipakai atau tidak valid. Silakan ajukan permintaan baru.'])
                ->onlyInput('email');
        }

        if ($record->created_at && now()->diffInMinutes(\Carbon\Carbon::parse($record->created_at), true) > 60) {
            DB::table('password_reset_tokens')->where('email', $validated['email'])->delete();
            return back()->withErrors(['email' => 'Tautan pemulihan sudah kedaluwarsa. Silakan minta tautan baru.'])
                ->onlyInput('email');
        }

        $user = User::where('email', $validated['email'])->first();
        if (!$user) {
            return back()->withErrors(['email' => 'Akun tidak ditemukan.']);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        // Single-use token deleted and prior database sessions invalidated (FR-01, U02).
        DB::table('password_reset_tokens')->where('email', $validated['email'])->delete();
        try {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        } catch (\Throwable) {
            // Sessions table may not be used when SESSION_DRIVER=cookie/array.
        }

        AuditLog::record($user->id, 'password_reset_completed', 'User', $user->id);

        return redirect()->route('login')
            ->with('success', 'Kata sandi sudah diganti. Anda telah keluar dari perangkat sebelumnya. Silakan masuk lagi dengan kata sandi baru.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('beranda')->with('success', 'Anda telah keluar dari sistem.');
    }

    private function promoteDraftEnrollments(User $user): void
    {
        $studentIds = $user->students()->pluck('id');
        if ($studentIds->isEmpty()) {
            return;
        }

        $drafts = Enrollment::whereIn('student_id', $studentIds)
            ->where('status', 'draf')
            ->with(['student', 'program', 'studyClass'])
            ->get();

        foreach ($drafts as $draft) {
            $note = 'Draf aktif setelah wali menyetujui ketentuan.';
            if ($draft->studyClass && $draft->studyClass->availableSeatsCount() <= 0) {
                $note = 'Perhatian: kursi kelas pilihan awal sudah penuh saat aktivasi. Tawarkan jadwal alternatif kepada wali.';
            }
            $draft->update([
                'status' => 'menunggu_persetujuan',
                'alasan_keputusan' => $note,
            ]);
            $this->emailService->notifyPemilik(
                eventKey: 'draft_activated_owner',
                subject: "Pengajuan Draf Aktif {$draft->kode_pendaftaran} ({$draft->student->nama_siswa})",
                bodySummary: "Wali telah mengaktifkan akun dan menyetujui ketentuan. Pengajuan {$draft->kode_pendaftaran} kini masuk antrean persetujuan kelas. {$note}",
                actionUrl: route('pemilik.enrollments.index'),
                actionLabel: 'Tinjau Antrean'
            );
        }
    }

    private function redirectAfterAuth(User $user, ?string $flashSuccess = null)
    {
        if ($user->isPemilik()) {
            $resp = redirect()->route('pemilik.dashboard');
            return $flashSuccess ? $resp->with('success', $flashSuccess) : $resp;
        }

        $selectedProgramId = session('selected_program_id');
        if ($selectedProgramId) {
            $resp = redirect()->route('wali.daftar', $this->selectedProgramParams((int) $selectedProgramId));
            return $flashSuccess ? $resp->with('success', $flashSuccess) : $resp;
        }

        if ($user->students()->count() === 0) {
            $resp = redirect()->route('wali.daftar');
            return $flashSuccess
                ? $resp->with('success', $flashSuccess)
                : $resp->with('success', 'Langkah 1: Tambahkan profil anak pertama Anda untuk mulai memilih jadwal kelas.');
        }

        $resp = redirect()->route('wali.dashboard');
        return $flashSuccess ? $resp->with('success', $flashSuccess) : $resp;
    }

    private function selectedProgramParams(int $programId): array
    {
        $params = ['program_id' => $programId];
        if (session('selected_study_class_id')) {
            $params['study_class_id'] = session('selected_study_class_id');
        }
        if (session('selected_periode_bulan')) {
            $params['periode'] = session('selected_periode_bulan');
        }
        return $params;
    }
}
