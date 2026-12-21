<?php

namespace App\Http\Controllers;

use App\Models\Program;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function beranda()
    {
        $programs = Program::where('status_aktif', true)->with('studyClasses')->get();
        return view('beranda', compact('programs'));
    }

    public function showLogin()
    {
        if (Auth::check()) {
            return $this->redirectByRole(Auth::user()->role);
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
            'role'     => 'nullable|in:pemilik,wali',
        ], [
            'email.required'    => 'Email wajib diisi.',
            'email.email'       => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
            'role.in'           => 'Peran masuk tidak valid.',
        ]);

        $credentials = [
            'email'    => $validated['email'],
            'password' => $validated['password'],
        ];

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::user();
            $selectedRole = $validated['role'] ?? null;

            if ($selectedRole && $user->role !== $selectedRole) {
                $actualRoleLabel = $user->isPemilik() ? 'Pemilik' : 'Wali Murid';
                Auth::logout();

                return back()->withErrors([
                    'email' => "Akun ini terdaftar sebagai {$actualRoleLabel}. Silakan pilih peran {$actualRoleLabel} pada tab Masuk sebagai.",
                ])->onlyInput('email', 'role');
            }

            $request->session()->regenerate();
            return $this->redirectByRole($user->role);
        }

        return back()->withErrors([
            'email' => 'Email atau password yang Anda masukkan salah.',
        ])->onlyInput('email', 'role');
    }

    public function showRegister()
    {
        if (Auth::check()) {
            return $this->redirectByRole(Auth::user()->role);
        }
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $request->merge([
            'name'  => trim((string) $request->input('name')),
            'email' => strtolower(trim((string) $request->input('email'))),
            'no_hp' => trim((string) $request->input('no_hp')),
        ]);

        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|max:255|unique:users,email',
            'no_hp'    => 'required|string|max:20',
            'password' => 'required|string|min:6|confirmed',
        ], [
            'name.required'      => 'Nama lengkap wajib diisi.',
            'email.required'     => 'Email wajib diisi.',
            'email.email'        => 'Format email tidak valid.',
            'email.unique'       => 'Email ini sudah terdaftar. Silakan masuk menggunakan akun Anda.',
            'no_hp.required'     => 'Nomor HP / WhatsApp wajib diisi.',
            'no_hp.max'          => 'Nomor HP maksimal 20 karakter.',
            'password.required'  => 'Password wajib diisi.',
            'password.min'       => 'Password minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        // Public self-registration is strictly scoped to Wali Murid accounts.
        $user = User::create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'no_hp'    => $validated['no_hp'],
            'password' => Hash::make($validated['password']),
            'role'     => 'wali',
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('wali.dashboard')
            ->with('success', 'Akun Wali Murid berhasil dibuat. Selamat datang di Portal Wali Murid!');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('beranda')->with('success', 'Anda telah keluar dari sistem.');
    }

    private function redirectByRole(string $role)
    {
        return match ($role) {
            'pemilik' => redirect()->route('pemilik.dashboard'),
            'wali'    => redirect()->route('wali.dashboard'),
            default   => redirect()->route('beranda'),
        };
    }
}
