<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Kata Sandi · Rumah Belajar Anakku (RBA)</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=12">
</head>
<body>
<div class="login-right" style="min-height: 100vh;">
    <div class="login-card" style="max-width: 480px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" width="76" height="48" style="height: 48px; width: auto;">
            <a href="{{ route('login') }}" class="btn btn-outline btn-sm">Kembali Masuk</a>
        </div>

        <h1 style="font-size: 24px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 6px;">Lupa Kata Sandi</h1>
        <p style="font-size: 13.5px; color: var(--rba-text-secondary); margin-bottom: 18px;">
            Masukkan alamat email terdaftar. Jika akun tersedia, tautan pemulihan sekali pakai (berlaku 60 menit) akan dikirim ke email Anda.
        </p>

        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        @if(session('demo_reset_url'))
            <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 12px; padding: 14px 16px; margin-bottom: 16px;">
                <div style="font-size: 12px; font-weight: 700; color: var(--rba-brand-primary); margin-bottom: 6px;">Pratinjau Tautan Reset Lokal</div>
                <a href="{{ session('demo_reset_url') }}" class="btn btn-primary btn-sm">Buka Formulir Atur Ulang Kata Sandi</a>
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}">
            @csrf
            <div class="form-group">
                <label for="forgotEmail">Email Terdaftar *</label>
                <input type="email" id="forgotEmail" name="email" value="{{ old('email') }}" placeholder="contoh: wali1@rba.com" autocomplete="email" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary btn-lg btn-block">Kirim Tautan Pemulihan</button>
        </form>
    </div>
</div>
</body>
</html>
