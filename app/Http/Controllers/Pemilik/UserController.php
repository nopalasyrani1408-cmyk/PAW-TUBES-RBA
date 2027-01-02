<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\Certificate;
use App\Models\ClassMaterial;
use App\Models\Expense;
use App\Models\ProgressReport;
use App\Models\User;
use App\Support\RbaPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index()
    {
        $users = User::withCount('students')->latest()->get();

        return view('pemilik.users.index', compact('users'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'name' => preg_replace('/\s+/', ' ', trim((string) $request->input('name'))),
            'email' => strtolower(trim((string) $request->input('email'))),
            'no_hp' => $request->filled('no_hp') ? RbaPeriod::normalizePhone($request->input('no_hp')) : null,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => 'required|in:pemilik,wali',
            'no_hp' => ['nullable', 'string', 'max:20', 'regex:/^0[0-9]{8,14}$/'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'role.in' => 'Peran hanya boleh Pemilik atau Wali Murid.',
            'no_hp.regex' => 'Format nomor WhatsApp tidak valid (gunakan 08xx atau +62xx).',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'no_hp' => $validated['no_hp'] ?? null,
            'email_verified_at' => now(),
            'terms_version' => 'v2.0',
            'terms_accepted_at' => now(),
        ]);

        AuditLog::record(Auth::id(), 'user_created', 'User', $user->id, "Role: {$user->role}");

        return back()->with('success', 'Akun pengguna baru berhasil ditambahkan.');
    }

    public function update(Request $request, User $user)
    {
        $request->merge([
            'name' => preg_replace('/\s+/', ' ', trim((string) $request->input('name'))),
            'email' => strtolower(trim((string) $request->input('email'))),
            'no_hp' => $request->filled('no_hp') ? RbaPeriod::normalizePhone($request->input('no_hp')) : null,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'role' => 'required|in:pemilik,wali',
            'no_hp' => ['nullable', 'string', 'max:20', 'regex:/^0[0-9]{8,14}$/'],
            'password' => 'nullable|string|min:8',
        ], [
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'no_hp.regex' => 'Format nomor WhatsApp tidak valid (gunakan 08xx atau +62xx).',
        ]);

        if ($user->isPemilik() && $validated['role'] !== 'pemilik' && User::where('role', 'pemilik')->count() <= 1) {
            return back()->with('error', 'Peran Pemilik terakhir tidak dapat diubah menjadi Wali Murid.');
        }

        $updates = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'no_hp' => $validated['no_hp'] ?? null,
        ];
        if (!empty($validated['password'])) {
            $updates['password'] = Hash::make($validated['password']);
        }
        $user->update($updates);

        AuditLog::record(Auth::id(), 'user_updated', 'User', $user->id, !empty($validated['password']) ? 'Profil dan kata sandi diperbarui' : 'Profil diperbarui');

        return back()->with('success', "Data akun {$user->name} berhasil diperbarui.");
    }

    public function destroy(User $user)
    {
        if ($user->id === Auth::id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        if ($user->isPemilik() && User::where('role', 'pemilik')->count() <= 1) {
            return back()->with('error', 'Akun Pemilik terakhir tidak dapat dihapus.');
        }

        // Prevent breaking historical references across students, billings, expenses, materials, certificates, announcements (RBA-20).
        if (
            $user->students()->exists()
            || Billing::where('created_by', $user->id)->orWhere('verified_by', $user->id)->orWhere('cancelled_by', $user->id)->exists()
            || Expense::where('created_by', $user->id)->exists()
            || ProgressReport::where('created_by', $user->id)->exists()
            || ClassMaterial::where('uploaded_by', $user->id)->exists()
            || Certificate::where('issued_by', $user->id)->exists()
            || Announcement::where('created_by', $user->id)->exists()
        ) {
            return back()->with('error', 'Akun tidak dapat dihapus karena masih terhubung dengan data anak, tagihan, materi, rapor, sertifikat, atau catatan kas.');
        }

        $user->delete();

        return back()->with('success', 'Akun pengguna berhasil dihapus.');
    }
}
