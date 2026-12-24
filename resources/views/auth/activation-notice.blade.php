<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aktivasi Email · Rumah Belajar Anakku (RBA)</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=12">
</head>
<body>
<div class="login-right" style="min-height: 100vh;">
    <div class="login-card" style="max-width: 520px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" width="76" height="48" style="height: 48px; width: auto;">
            <a href="{{ route('login') }}" class="btn btn-outline btn-sm">Ke Halaman Masuk</a>
        </div>

        <span class="badge badge-info" style="margin-bottom: 10px;">Aktivasi Email Sekali Pakai</span>
        <h1 style="font-size: 24px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 8px;">Periksa Kotak Masuk Email Anda</h1>
        <p style="font-size: 14px; color: var(--rba-text-secondary); margin-bottom: 18px;">
            Kami telah mengirim tautan aktivasi sekali pakai ke <strong>{{ $email ?: 'alamat email terdaftar Anda' }}</strong>. Setelah aktif, pilihan program sebelumnya akan dilanjutkan otomatis.
        </p>

        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif

        @if(!empty($demoUrl))
            <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 12px; padding: 14px 16px; margin-bottom: 18px;">
                <div style="font-size: 12px; font-weight: 700; color: var(--rba-brand-primary); margin-bottom: 6px;">Pratinjau Tautan Aktivasi Lokal</div>
                <p style="font-size: 12.5px; color: var(--rba-text-secondary); margin-bottom: 10px;">Gunakan tombol di bawah ini untuk langsung mengaktifkan akun dan melanjutkan pemilihan jadwal:</p>
                <a href="{{ $demoUrl }}" class="btn btn-primary btn-sm">Aktifkan Akun Sekarang</a>
            </div>
        @endif

        <form method="POST" action="{{ route('activation.resend') }}">
            @csrf
            <div class="form-group">
                <label for="resendEmail">Email Terdaftar</label>
                <input type="email" id="resendEmail" name="email" value="{{ old('email', $email) }}" placeholder="contoh: ibu.siti@email.com" required>
            </div>
            <button type="submit" class="btn btn-outline btn-block">Kirim Ulang Tautan Aktivasi</button>
        </form>
    </div>
</div>
</body>
</html>
