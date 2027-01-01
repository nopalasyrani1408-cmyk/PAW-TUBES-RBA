<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 · Akses Ditolak · Rumah Belajar Anakku (RBA)</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: #F8FAFC;
            color: #0F172A;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            line-height: 1.55;
        }

        .error-card {
            width: 100%;
            max-width: 540px;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 18px;
            padding: 36px 32px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.06);
            text-align: center;
        }

        .error-logo {
            display: inline-block;
            margin-bottom: 18px;
        }

        .error-logo img {
            height: 52px;
            width: auto;
            display: block;
        }

        .error-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 12px;
            border-radius: 999px;
            background: #FEF3C7;
            color: #92400E;
            border: 1px solid #FDE68A;
            font-size: 12.5px;
            font-weight: 700;
            margin-bottom: 14px;
        }

        h1 {
            font-size: 24px;
            font-weight: 800;
            color: #1E3A8A;
            margin-bottom: 10px;
            letter-spacing: -0.02em;
        }

        .error-message {
            font-size: 14.5px;
            color: #475569;
            margin-bottom: 20px;
        }

        .info-box {
            text-align: left;
            background: #EFF6FF;
            border: 1px solid #BFDBFE;
            border-radius: 12px;
            padding: 14px 16px;
            font-size: 13.5px;
            color: #1E3A8A;
            margin-bottom: 24px;
            line-height: 1.6;
        }

        .info-box strong {
            font-weight: 700;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: center;
        }

        .actions form {
            display: inline-flex;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 20px;
            border-radius: 10px;
            font-family: inherit;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1.5px solid transparent;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .btn-primary {
            background: #2563EB;
            color: #FFFFFF;
        }

        .btn-primary:hover {
            background: #1D4ED8;
        }

        .btn-amber {
            background: #F59E0B;
            color: #0F172A;
        }

        .btn-amber:hover {
            background: #D97706;
            color: #FFFFFF;
        }

        .btn-outline {
            background: #FFFFFF;
            color: #1E3A8A;
            border-color: #CBD5E1;
        }

        .btn-outline:hover {
            background: #F1F5F9;
            border-color: #94A3B8;
        }

        .btn:focus-visible {
            outline: 3px solid #93C5FD;
            outline-offset: 2px;
        }

        @media (max-width: 480px) {
            .error-card {
                padding: 28px 20px;
            }

            .actions,
            .actions form,
            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <main class="error-card" role="main">
        <a href="{{ route('beranda') }}" class="error-logo">
            <img src="{{ asset('images/logo-rba.png') }}" alt="Rumah Belajar Anakku">
        </a>

        <div>
            <span class="error-badge">403 · Akses Ditolak</span>
        </div>

        <h1>Halaman Tidak Sesuai Peran Aktif</h1>

        <p class="error-message">
            {{ $exception->getMessage() ?: 'Anda tidak memiliki hak akses ke halaman ini.' }}
        </p>

        @if(auth()->check())
            @php
                $isPemilik = auth()->user()->isPemilik();
                $roleLabel = $isPemilik ? 'Pemilik' : 'Wali Murid';
                $portalUrl = route($isPemilik ? 'pemilik.dashboard' : 'wali.dashboard');
            @endphp
            <div class="info-box">
                Saat ini browser Anda sedang masuk sebagai <strong>{{ auth()->user()->name }} ({{ $roleLabel }})</strong>.
                Jika Anda sedang menguji 2 peran di tab berbeda pada browser yang sama, sesi login terbaru otomatis menggantikan sesi sebelumnya.
                Gunakan jendela Incognito / browser terpisah, atau keluar terlebih dahulu untuk berpindah peran.
            </div>

            <div class="actions">
                <a href="{{ $portalUrl }}" class="btn btn-primary">Kembali ke Portal {{ $roleLabel }}</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline">Keluar &amp; Ganti Akun</button>
                </form>
            </div>
        @else
            <div class="actions">
                <a href="{{ route('beranda') }}" class="btn btn-outline">Kembali ke Beranda</a>
                <a href="{{ route('login') }}" class="btn btn-amber">Masuk</a>
            </div>
        @endif
    </main>
</body>
</html>
