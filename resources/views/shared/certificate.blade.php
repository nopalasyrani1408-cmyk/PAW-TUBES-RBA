<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sertifikat {{ $certificate->nomor_sertifikat }} · Rumah Belajar Anakku</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=14">
</head>
<body style="background: var(--rba-bg-subtle); padding: 32px 16px;">
<div class="cert-actions" style="max-width: 820px; margin: 0 auto 18px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
    <a href="{{ url()->previous() }}" class="btn btn-outline btn-sm">Kembali</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF</button>
</div>

<article class="cert-sheet">
    <div class="cert-inner">
        <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" width="96" height="60" style="height: 60px; width: auto; margin: 0 auto 14px; display: block;">
        <div style="font-size: 13px; font-weight: 700; color: var(--rba-brand-primary); letter-spacing: 0.08em; text-transform: uppercase;">Rumah Belajar Anakku · Depok</div>
        <h1 style="font-size: 30px; font-weight: 800; color: var(--rba-brand-navy); margin: 10px 0 6px;">Sertifikat Pencapaian</h1>
        <div style="font-size: 12.5px; color: var(--rba-text-muted); margin-bottom: 26px;">Nomor: {{ $certificate->nomor_sertifikat }}</div>

        <p style="font-size: 14px; color: var(--rba-text-secondary); margin-bottom: 6px;">Diberikan dengan bangga kepada</p>
        <div style="font-size: 32px; font-weight: 800; color: var(--rba-brand-primary); margin-bottom: 10px;">{{ $certificate->student->nama_siswa }}</div>
        <p style="font-size: 15px; color: var(--rba-text-primary); max-width: 560px; margin: 0 auto 22px; line-height: 1.6;">
            atas keberhasilan menyelesaikan <strong>{{ $certificate->judul_pencapaian }}</strong>
            @if($certificate->program)
                pada program <strong>{{ $certificate->program->nama_program }}</strong>
            @endif
            periode {{ $certificate->periode_label }}.
        </p>

        <div style="margin-top: 34px; display: flex; justify-content: space-between; align-items: flex-end; gap: 20px; border-top: 1px solid var(--rba-border-default); padding-top: 18px; flex-wrap: wrap;">
            <div style="text-align: left; font-size: 12.5px; color: var(--rba-text-secondary);">
                <div>Depok, {{ $certificate->tanggal_terbit->translatedFormat('d F Y') }}</div>
                <div style="margin-top: 4px; color: var(--rba-text-muted);">Perumahan Sawangan Permai, Depok</div>
            </div>
            <div style="text-align: right; font-size: 13px;">
                <div style="font-weight: 800; color: var(--rba-brand-navy);">{{ $certificate->issuer->name ?? 'Pemilik RBA' }}</div>
                <div style="color: var(--rba-text-muted); font-size: 12px;">Pemilik Rumah Belajar Anakku</div>
            </div>
        </div>
    </div>
</article>
</body>
</html>
