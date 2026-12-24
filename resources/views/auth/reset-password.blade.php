<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atur Ulang Kata Sandi · Rumah Belajar Anakku (RBA)</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=12">
</head>
<body>
<div class="login-right" style="min-height: 100vh;">
    <div class="login-card" style="max-width: 480px;">
        <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" width="76" height="48" style="height: 48px; width: auto; margin-bottom: 16px;">
        <h1 style="font-size: 24px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 6px;">Atur Ulang Kata Sandi</h1>
        <p style="font-size: 13.5px; color: var(--rba-text-secondary); margin-bottom: 18px;">
            Setelah kata sandi diperbarui, seluruh sesi lama akan diakhiri dan Anda diminta masuk kembali.
        </p>

        @if($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="form-group">
                <label for="resetEmail">Email *</label>
                <input type="email" id="resetEmail" name="email" value="{{ old('email', $email) }}" required>
            </div>
            <div class="form-group">
                <label for="resetPass">Kata Sandi Baru *</label>
                <input type="password" id="resetPass" name="password" minlength="8" autocomplete="new-password" required oninput="checkResetMatch()">
                <div class="helper-text info">Minimal 8 karakter</div>
            </div>
            <div class="form-group">
                <label for="resetPassConfirm">Konfirmasi Kata Sandi Baru *</label>
                <input type="password" id="resetPassConfirm" name="password_confirmation" minlength="8" autocomplete="new-password" required oninput="checkResetMatch()">
                <div class="helper-text error" id="resetMismatchHint" style="display: none;">Kata sandi belum sama</div>
            </div>
            <button type="submit" class="btn btn-amber btn-lg btn-block">Simpan Kata Sandi Baru</button>
        </form>
    </div>
</div>
<script>
function checkResetMatch() {
    const p1 = document.getElementById('resetPass').value;
    const p2 = document.getElementById('resetPassConfirm').value;
    document.getElementById('resetMismatchHint').style.display = (p2.length > 0 && p1 !== p2) ? 'block' : 'none';
}
</script>
</body>
</html>
