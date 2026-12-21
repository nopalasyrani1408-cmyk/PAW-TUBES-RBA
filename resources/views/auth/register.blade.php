<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun Wali Murid · Rumah Belajar Anakku (RBA)</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=10">
</head>
<body>
<div class="login-shell">
    <div class="login-left">
        <div class="login-left-top">
            <a href="{{ route('beranda') }}">
                <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" width="80" height="52" style="height: 52px; width: auto;">
            </a>
            <a href="{{ route('beranda') }}" class="btn btn-outline btn-sm">&larr; Kembali ke Beranda</a>
        </div>

        <div style="text-align: center; margin: 24px 0;">
            <img src="{{ asset('images/login-illustration.svg') }}" alt="Ilustrasi siswa belajar bersama" width="380" height="280" style="width: 100%; max-width: 380px; height: auto; margin: 0 auto 24px;">
            <h1 style="font-size: 30px; font-weight: 800; color: var(--rba-text-heading); letter-spacing: -0.02em; margin-bottom: 10px;">
                Bergabung Bersama RBA
            </h1>
            <p style="font-size: 14.5px; color: var(--rba-text-secondary); max-width: 420px; margin: 0 auto;">
                Buat akun Wali Murid untuk memantau jadwal kelas anak, mendaftar program belajar, dan mengelola tagihan SPP secara transparan.
            </p>
        </div>

        <div style="font-size: 12.5px; color: var(--rba-text-muted); text-align: center;">
            Belajar bersama, tumbuh lebih percaya diri &middot; Sawangan Permai, Depok
        </div>
    </div>

    <div class="login-right">
        <div class="login-card">
            <div style="margin-bottom: 20px;">
                <span class="badge badge-info" style="margin-bottom: 10px;">Khusus Wali Murid</span>
                <h2 style="font-size: 26px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 4px;">Daftar akun baru</h2>
                <p style="font-size: 14px; color: var(--rba-text-muted);">Lengkapi data orang tua / wali untuk mengakses Portal Wali Murid.</p>
            </div>

            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    @if($errors->count() === 1)
                        <span>{{ $errors->first() }}</span>
                    @else
                        <ul style="margin-left: 16px;">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            <form method="POST" action="{{ route('register.post') }}">
                @csrf
                <div class="form-group">
                    <label for="nameInput">Nama Lengkap *</label>
                    <input type="text" id="nameInput" name="name" value="{{ old('name') }}" placeholder="Contoh: Ibu Siti Aminah" autocomplete="name" required autofocus>
                </div>

                <div class="form-group">
                    <label for="emailInput">Email *</label>
                    <input type="email" id="emailInput" name="email" value="{{ old('email') }}" placeholder="contoh: ibu.siti@email.com" autocomplete="email" required>
                </div>

                <div class="form-group">
                    <label for="phoneInput">No. HP / WhatsApp *</label>
                    <input type="tel" id="phoneInput" name="no_hp" value="{{ old('no_hp') }}" placeholder="0812xxxxxxxx" autocomplete="tel" maxlength="20" required>
                </div>

                <div class="form-group">
                    <label for="passInput">Password *</label>
                    <div style="position: relative;">
                        <input type="password" id="passInput" name="password" placeholder="Minimal 6 karakter" autocomplete="new-password" minlength="6" required style="padding-right: 78px;">
                        <button type="button" onclick="togglePassword('passInput', 'togglePassBtn')" id="togglePassBtn" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: var(--rba-bg-banner); color: var(--rba-brand-primary); border: none; padding: 5px 10px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer;">Lihat</button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="passConfirmInput">Konfirmasi Password *</label>
                    <div style="position: relative;">
                        <input type="password" id="passConfirmInput" name="password_confirmation" placeholder="Ulangi password" autocomplete="new-password" minlength="6" required style="padding-right: 78px;">
                        <button type="button" onclick="togglePassword('passConfirmInput', 'toggleConfirmBtn')" id="toggleConfirmBtn" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: var(--rba-bg-banner); color: var(--rba-brand-primary); border: none; padding: 5px 10px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer;">Lihat</button>
                    </div>
                </div>

                <button type="submit" class="btn btn-amber btn-lg btn-block" style="margin-top: 6px;">Daftar sebagai Wali Murid</button>
            </form>

            <div class="auth-switch-prompt">
                Sudah punya akun? <a href="{{ route('login') }}">Masuk di sini</a>
            </div>
        </div>
    </div>
</div>

<script>
function togglePassword(inputId, btnId) {
    const input = document.getElementById(inputId);
    const btn = document.getElementById(btnId);
    const showing = input.type === 'text';
    input.type = showing ? 'password' : 'text';
    btn.textContent = showing ? 'Lihat' : 'Tutup';
}
</script>
</body>
</html>
