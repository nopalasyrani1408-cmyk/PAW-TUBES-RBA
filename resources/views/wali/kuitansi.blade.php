@extends('layouts.app')
@section('title', 'Kuitansi ' . $billing->receipt_number . ' · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <span class="badge badge-lunas" style="margin-bottom: 8px;">Pembayaran Terkonfirmasi Lunas</span>
        <h1 class="page-title">Kuitansi Pembayaran {{ $billing->receipt_number }}</h1>
        <p class="page-sub">Salinan kuitansi juga dikirim ke email keluarga dan kepesertaan kelas sudah aktif.</p>
    </div>
    <div class="header-actions">
        <button type="button" class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF</button>
        <a href="{{ route('wali.jadwal', ['student_id' => $billing->student_id]) }}" class="btn btn-amber">Lihat Jadwal Kelas</a>
    </div>
</div>

<div class="card" style="max-width: 720px;">
    <div style="display: flex; justify-content: space-between; align-items: center; padding-bottom: 16px; border-bottom: 2px solid var(--rba-brand-primary); margin-bottom: 18px; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 12px;">
            <img src="{{ asset('images/logo-rba.png') }}" alt="Logo RBA" width="70" height="44" style="height: 44px; width: auto;">
            <div>
                <div style="font-size: 16px; font-weight: 800; color: var(--rba-text-heading);">Rumah Belajar Anakku (RBA)</div>
                <div style="font-size: 12px; color: var(--rba-text-muted);">Perumahan Sawangan Permai, Depok</div>
            </div>
        </div>
        <div style="text-align: right;">
            <span class="code-chip">{{ $billing->receipt_number }}</span>
            <div style="font-size: 12px; color: var(--rba-status-success); font-weight: 700; margin-top: 4px;">STATUS: LUNAS</div>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; font-size: 13.5px; margin-bottom: 18px;">
        <div>
            <div style="font-size: 12px; color: var(--rba-text-muted);">Nama Anak</div>
            <strong class="text-navy">{{ $billing->student->nama_siswa }} ({{ $billing->student->jenjang }})</strong>
        </div>
        <div>
            <div style="font-size: 12px; color: var(--rba-text-muted);">Kode Tagihan</div>
            <strong>{{ $billing->kode_tagihan }}</strong>
        </div>
        <div>
            <div style="font-size: 12px; color: var(--rba-text-muted);">Program &amp; Kelas</div>
            <strong>{{ $billing->program->nama_program }} {{ $billing->enrollment?->studyClass ? '· ' . $billing->enrollment->studyClass->nama_kelas : '' }}</strong>
        </div>
        @php
            $kuitansiPeriode = $billing->periode_bulan;
            if ($billing->periode_bulan && preg_match('/^\d{4}-\d{2}$/', $billing->periode_bulan)) {
                $kuitansiPeriode = \Carbon\Carbon::createFromFormat('Y-m', $billing->periode_bulan)->translatedFormat('F Y');
            }
        @endphp
        <div>
            <div style="font-size: 12px; color: var(--rba-text-muted);">Periode</div>
            <strong>{{ $kuitansiPeriode }}</strong>
        </div>
        <div>
            <div style="font-size: 12px; color: var(--rba-text-muted);">Metode Pembayaran</div>
            <strong>{{ $billing->payment_method === 'qris_midtrans' ? 'QRIS Midtrans (Otomatis)' : 'Transfer Bank (Terverifikasi Mutasi)' }}</strong>
        </div>
        <div>
            <div style="font-size: 12px; color: var(--rba-text-muted);">Waktu Pelunasan (WIB)</div>
            <strong>{{ $billing->paid_at ? $billing->paid_at->translatedFormat('d F Y · H.i') . ' WIB' : ($billing->tanggal_bayar?->translatedFormat('d F Y') ?? '-') }}</strong>
        </div>
    </div>

    <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 12px; padding: 16px 18px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
        <span style="font-size: 14px; font-weight: 700; color: var(--rba-text-heading);">Total Terbayar</span>
        <strong class="tabular text-green" style="font-size: 24px;">Rp {{ number_format($billing->total_bayar, 0, ',', '.') }}</strong>
    </div>

    @if(!empty($verifyQrSvg) && !empty($verifyUrl))
        <div style="display: flex; align-items: center; gap: 16px; padding-top: 16px; border-top: 1px dashed var(--rba-border-strong); flex-wrap: wrap;">
            <div style="width: 92px; height: 92px; border: 1px solid var(--rba-border-default); border-radius: 10px; padding: 6px; background: #FFFFFF; flex-shrink: 0;">
                {!! str_replace(['width="200"', 'height="200"'], ['width="80"', 'height="80"'], $verifyQrSvg) !!}
            </div>
            <div style="font-size: 12.5px; color: var(--rba-text-secondary); line-height: 1.55;">
                <strong class="text-navy">Verifikasi Keaslian Kuitansi</strong><br>
                Pindai QR atau buka tautan berikut untuk memvalidasi status LUNAS resmi tanpa membuka data pribadi wali:<br>
                <a href="{{ $verifyUrl }}" target="_blank" rel="noopener" style="color: var(--rba-brand-primary); text-decoration: underline; word-break: break-all;">{{ $verifyUrl }}</a>
            </div>
        </div>
    @endif
</div>
@endsection
