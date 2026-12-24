<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aktivasi Undangan Keluarga · Rumah Belajar Anakku (RBA)</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=12">
</head>
<body>
<div class="login-right" style="min-height: 100vh;">
    <div class="login-card" style="max-width: 500px;">
        <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" width="76" height="48" style="height: 48px; width: auto; margin-bottom: 16px;">
        <span class="badge badge-info" style="margin-bottom: 8px;">Undangan Akun Keluarga</span>
        <h1 style="font-size: 24px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 6px;">Aktifkan Akun {{ $user->name }}</h1>
        <p style="font-size: 13.5px; color: var(--rba-text-secondary); margin-bottom: 18px;">
            Email: <strong>{{ $user->email }}</strong>. Buat kata sandi akun keluarga Anda lalu setujui ketentuan agar pengajuan draf diteruskan ke antrean Pemilik.
        </p>

        @if($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('invitation.accept', ['token' => $token]) }}">
            @csrf
            <div class="form-group">
                <label for="invPass">Kata Sandi Baru *</label>
                <input type="password" id="invPass" name="password" minlength="8" autocomplete="new-password" required>
                <div class="helper-text info">Minimal 8 karakter</div>
            </div>
            <div class="form-group">
                <label for="invPassConfirm">Konfirmasi Kata Sandi *</label>
                <input type="password" id="invPassConfirm" name="password_confirmation" minlength="8" autocomplete="new-password" required>
            </div>
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; padding: 12px; font-size: 12.5px; color: var(--rba-text-secondary); white-space: pre-line; max-height: 150px; overflow-y: auto; margin-bottom: 12px;">{{ $termsText }}</div>
            <label class="checkbox-row" for="invTerms">
                <input type="checkbox" id="invTerms" name="accept_terms" value="1" required>
                <span>Saya menyetujui Ketentuan Layanan RBA (v2.0).</span>
            </label>
            <button type="submit" class="btn btn-amber btn-lg btn-block">Aktifkan Akun &amp; Lanjutkan</button>
        </form>
    </div>
</div>
</body>
</html>
