<?php

namespace App\Http\Controllers;

use App\Models\Program;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
