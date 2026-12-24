<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Kuitansi {{ $receiptNumber }} · Rumah Belajar Anakku</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=14">
</head>
<body>
<div class="login-right" style="min-height: 100vh;">
    <div class="login-card" style="max-width: 520px;" data-reveal>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" width="76" height="48" style="height: 48px; width: auto;">
            <a href="{{ route('beranda') }}" class="btn btn-outline btn-sm">Ke Website</a>
        </div>

        @if($billing)
            <span class="badge badge-lunas" style="margin-bottom: 10px;">Kuitansi Asli &amp; Terverifikasi</span>
            <h1 style="font-size: 22px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 6px;">{{ $billing->receipt_number }}</h1>
            <p style="font-size: 13.5px; color: var(--rba-text-secondary); margin-bottom: 18px;">Dokumen pembayaran ini tercatat sah di sistem Rumah Belajar Anakku (RBA). Data pribadi wali dirahasiakan.</p>

            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px; font-size: 13.5px;">
                <div style="display: flex; justify-content: space-between; gap: 12px;"><span class="text-muted">Status</span><strong class="text-green">LUNAS</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 12px;"><span class="text-muted">Nama Siswa</span><strong>{{ $maskedStudent }}</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 12px;"><span class="text-muted">Program</span><strong>{{ $billing->program->nama_program ?? '-' }}</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 12px;"><span class="text-muted">Nominal</span><strong class="tabular text-navy">Rp {{ number_format($billing->total_bayar, 0, ',', '.') }}</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 12px;"><span class="text-muted">Metode</span><strong>{{ $billing->payment_method === 'qris_midtrans' ? 'QRIS Midtrans' : 'Transfer Bank' }}</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 12px;"><span class="text-muted">Tanggal Lunas</span><strong>{{ $billing->paid_at ? $billing->paid_at->translatedFormat('d F Y · H.i') . ' WIB' : ($billing->tanggal_bayar?->translatedFormat('d F Y') ?? '-') }}</strong></div>
            </div>
        @else
            <span class="badge badge-ditolak" style="margin-bottom: 10px;">Tidak Ditemukan</span>
            <h1 style="font-size: 22px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 8px;">Kuitansi Tidak Valid</h1>
            <p style="font-size: 13.5px; color: var(--rba-text-secondary);">Nomor kuitansi <strong>{{ $receiptNumber }}</strong> tidak tercatat sebagai pembayaran Lunas di sistem kami. Hubungi WhatsApp resmi RBA jika Anda merasa ini kekeliruan.</p>
        @endif
    </div>
</div>
</body>
</html>
