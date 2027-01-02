<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk · Rumah Belajar Anakku (RBA)</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=12">
</head>
<body>
<div class="login-shell">
    <div class="login-left">
        <div class="login-left-top">
            <a href="{{ route('beranda') }}">
                <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" width="80" height="52" style="height: 52px; width: auto;">
            </a>
            <a href="{{ route('beranda') }}" class="btn btn-outline btn-sm">Kembali ke Beranda</a>
        </div>

        <div style="text-align: center; margin: 24px 0;">
            <img src="{{ asset('images/login-illustration.svg') }}" alt="Ilustrasi siswa belajar bersama" width="360" height="270" style="width: 100%; max-width: 360px; height: auto; margin: 0 auto 24px;">
            <h1 style="font-size: 30px; font-weight: 800; color: var(--rba-text-heading); letter-spacing: -0.02em; margin-bottom: 10px;">
                Masuk ke Akun RBA
            </h1>
            <p style="font-size: 14.5px; color: var(--rba-text-secondary); max-width: 420px; margin: 0 auto;">
                Akses Portal Keluarga untuk memilih jadwal, memantau persetujuan kelas, dan membayar tagihan, atau masuk sebagai Pemilik untuk mengelola operasional.
            </p>
        </div>

        <div style="font-size: 12.5px; color: var(--rba-text-muted); text-align: center;">
            Rumah Belajar Anakku &middot; Sawangan Permai, Depok
        </div>
    </div>

    <div class="login-right">
        <div class="login-card">
            <div style="margin-bottom: 18px;">
                <h2 style="font-size: 26px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 4px;">Masuk ke akun Anda</h2>
                <p style="font-size: 14px; color: var(--rba-text-muted);">Pilih tab sesuai peran akun Anda, lalu masukkan email dan kata sandi terdaftar.</p>
            </div>

            @if(!empty($selectedProgram))
                <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 12px; padding: 12px 14px; margin-bottom: 16px;">
                    <div style="font-size: 12.5px; font-weight: 700; color: var(--rba-text-heading);">Program yang Anda pilih: {{ $selectedProgram->nama_program }}</div>
                    @if(!empty($selectedStudyClass))
                        <div style="font-size: 12px; color: var(--rba-text-heading); margin-top: 2px;">Kelas: {{ $selectedStudyClass->nama_kelas }} ({{ str_replace(':', '.', $selectedStudyClass->jam_mulai) }}-{{ str_replace(':', '.', $selectedStudyClass->jam_selesai) }} WIB)</div>
                    @endif
                    @if(!empty($selectedPeriode))
                        <div style="font-size: 12px; color: var(--rba-text-heading);">Periode: {{ \App\Support\RbaPeriod::formatLabel($selectedPeriode) }}</div>
                    @endif
                    <div style="font-size: 12.5px; color: var(--rba-text-secondary); margin-top: 4px; margin-bottom: 10px;">
                        Baru pertama kali mendaftar di RBA? Buat akun Wali Murid terlebih dahulu agar bisa langsung memilih jadwal kelas.
                    </div>
                    <a href="{{ route('register') }}" class="btn btn-primary btn-sm">Buat Akun Wali Murid</a>
                </div>
            @endif

            @if(session('success'))
                <div class="alert alert-success" role="status">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger" role="alert">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            @php
                $selectedRole = old('role', 'wali');
                $isDemoMode = (bool) config('app.demo_mode');
                $defaultDemoEmail = $selectedRole === 'pemilik' ? 'pemilik@rba.com' : 'wali1@rba.com';
                $emailValue = old('email', $isDemoMode ? $defaultDemoEmail : '');
                $passValue = $isDemoMode && !$errors->any() ? 'password123' : '';
            @endphp

            <div style="margin-bottom: 6px; font-size: 13px; font-weight: 600; color: var(--rba-text-primary);">Masuk sebagai</div>
            <div class="role-tabs" role="tablist" aria-label="Masuk sebagai">
                <button type="button" role="tab" aria-selected="{{ $selectedRole === 'wali' ? 'true' : 'false' }}" class="role-tab {{ $selectedRole === 'wali' ? 'active' : '' }}" onclick="selectRole('wali', 'wali1@rba.com', this)">Wali Murid</button>
                <button type="button" role="tab" aria-selected="{{ $selectedRole === 'pemilik' ? 'true' : 'false' }}" class="role-tab {{ $selectedRole === 'pemilik' ? 'active' : '' }}" onclick="selectRole('pemilik', 'pemilik@rba.com', this)">Pemilik</button>
            </div>

            <form method="POST" action="{{ route('login.post') }}">
                @csrf
                <input type="hidden" id="roleInput" name="role" value="{{ $selectedRole }}">

                <div class="form-group">
                    <label for="emailInput">Email</label>
                    <input type="email" id="emailInput" name="email" value="{{ $emailValue }}" placeholder="{{ $selectedRole === 'pemilik' ? 'contoh: pemilik@rba.com' : 'contoh: wali1@rba.com' }}" autocomplete="email" required autofocus>
                </div>

                <div class="form-group">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <label for="passInput" style="margin-bottom: 0;">Kata Sandi</label>
                        <a href="{{ route('password.request') }}" style="font-size: 12.5px; font-weight: 600; color: var(--rba-brand-primary);">Lupa Kata Sandi?</a>
                    </div>
                    <div style="position: relative;">
                        <input type="password" id="passInput" name="password" value="{{ $passValue }}" placeholder="Masukkan kata sandi" autocomplete="current-password" required style="padding-right: 78px;">
                        <button type="button" onclick="togglePass()" id="toggleBtn" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: var(--rba-bg-banner); color: var(--rba-brand-primary); border: none; padding: 5px 10px; border-radius: 6px; font-size: 12px; font-weight: 600;">Lihat</button>
                    </div>
                </div>

                <button type="submit" class="btn btn-amber btn-lg btn-block" style="margin-top: 6px;">Masuk</button>
            </form>

            <div id="waliRegisterPrompt" class="auth-switch-prompt" style="display: {{ $selectedRole === 'wali' ? 'block' : 'none' }};">
                Belum punya akun Wali Murid? <a href="{{ route('register') }}">Daftar sekarang</a>
            </div>

            @if($isDemoMode)
                <details style="margin-top: 14px; font-size: 12px; color: var(--rba-text-muted); text-align: center;">
                    <summary style="cursor: pointer; font-weight: 600;">Cara Mencoba Akun Demo</summary>
                    <div style="margin-top: 8px; padding: 10px 12px; background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px;">
                        Wali: <code style="color: var(--rba-text-heading); font-weight: 700;">wali1@rba.com</code> &middot; Pemilik: <code style="color: var(--rba-text-heading); font-weight: 700;">pemilik@rba.com</code> &middot; Sandi: <code style="color: var(--rba-text-heading); font-weight: 700;">password123</code> (klik tab peran untuk mengisi otomatis)
                    </div>
                </details>
            @endif
        </div>
    </div>
</div>

<script>
const IS_DEMO_MODE = {{ $isDemoMode ? 'true' : 'false' }};

function selectRole(role, email, tabBtn) {
    document.querySelectorAll('.role-tab').forEach(b => {
        b.classList.remove('active');
        b.setAttribute('aria-selected', 'false');
    });
    if (tabBtn) {
        tabBtn.classList.add('active');
        tabBtn.setAttribute('aria-selected', 'true');
    }
    document.getElementById('roleInput').value = role;
    const emailInput = document.getElementById('emailInput');
    emailInput.placeholder = role === 'pemilik' ? 'contoh: pemilik@rba.com' : 'contoh: wali1@rba.com';
    if (IS_DEMO_MODE) {
        emailInput.value = email;
        document.getElementById('passInput').value = 'password123';
    }

    const registerPrompt = document.getElementById('waliRegisterPrompt');
    if (registerPrompt) {
        registerPrompt.style.display = role === 'wali' ? 'block' : 'none';
    }
}

function togglePass() {
    const input = document.getElementById('passInput');
    const btn = document.getElementById('toggleBtn');
    const showing = input.type === 'text';
    input.type = showing ? 'password' : 'text';
    btn.textContent = showing ? 'Lihat' : 'Tutup';
}
</script>
</body>
</html>
