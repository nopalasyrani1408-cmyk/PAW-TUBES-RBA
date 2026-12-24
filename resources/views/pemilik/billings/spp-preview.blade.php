@extends('layouts.app')
@section('title', 'SPP Bulanan · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Terbitkan SPP Bulanan</h1>
        <p class="page-sub">Tinjau calon tagihan bulanan, estimasi total, serta siswa yang dilewati otomatis (siswa berhenti, layanan per sesi, atau bulan yang sudah ditagih).</p>
    </div>
    <div class="header-actions">
        <form method="POST" action="{{ route('pemilik.billings.spp.remind') }}">
            @csrf
            <button type="submit" class="btn btn-outline">Kirim Pengingat SPP</button>
        </form>
    </div>
</div>

<div style="margin-bottom: 20px;">
    <div class="tab-strip">
        <a href="{{ route('pemilik.reports.index') }}">Laporan Kas</a>
        <a href="{{ route('pemilik.billings.index') }}">Tagihan</a>
        <a href="{{ route('pemilik.billings.spp.preview') }}" class="active">SPP Bulanan</a>
        <a href="{{ route('pemilik.verifikasi') }}">Verifikasi Transfer</a>
    </div>
</div>

<form method="GET" action="{{ route('pemilik.billings.spp.preview') }}" class="card" style="margin-bottom: 20px; display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap;">
    <div style="min-width: 220px;">
        <label for="sppPeriode">Pilih Periode SPP</label>
        <input type="month" id="sppPeriode" name="periode_bulan" value="{{ $periode }}" required>
    </div>
    <button type="submit" class="btn btn-primary">Muat Pratinjau</button>
</form>

<div class="grid-3">
    <div class="kpi-card">
        <div class="kpi-label">Calon Tagihan Diterbitkan</div>
        <div class="kpi-value text-navy">{{ count($preview['eligible']) }} Tagihan</div>
        <div class="kpi-meta">Periode {{ $periode }}</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Total Estimasi SPP</div>
        <div class="kpi-value text-blue">Rp {{ number_format($preview['estimated_total'], 0, ',', '.') }}</div>
        <div class="kpi-meta">Status awal: Belum Lunas</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Dilewati Otomatis</div>
        <div class="kpi-value text-amber">{{ count($preview['skipped']) }} Kepesertaan</div>
        <div class="kpi-meta">Berhenti / sudah ditagih / per sesi</div>
    </div>
</div>

<div class="card" style="margin-bottom: 22px;">
    <div class="card-header">
        <h2 class="card-title">Daftar Calon Tagihan Siap Terbit ({{ count($preview['eligible']) }})</h2>
        @if(count($preview['eligible']) > 0)
            <form method="POST" action="{{ route('pemilik.billings.spp.publish') }}">
                @csrf
                <input type="hidden" name="periode_bulan" value="{{ $periode }}">
                <button type="submit" class="btn btn-amber">Terbitkan SPP {{ $periode }} &amp; Kirim Email</button>
            </form>
        @endif
    </div>
    <div class="table-wrap" style="box-shadow: none;">
        <table>
            <thead>
                <tr>
                    <th>Siswa</th>
                    <th>Program &amp; Kelas</th>
                    <th>Tanggal Bayar</th>
                    <th>Nominal SPP</th>
                </tr>
            </thead>
            <tbody>
                @forelse($preview['eligible'] as $item)
                    <tr>
                        <td style="font-weight: 700;" class="text-navy">{{ $item['enrollment']->student->nama_siswa }}</td>
                        <td class="text-muted">{{ $item['enrollment']->program->nama_program }} &middot; {{ $item['enrollment']->studyClass->nama_kelas ?? '-' }}</td>
                        <td>{{ $item['jatuh_tempo']->translatedFormat('d M Y') }}</td>
                        <td class="tabular" style="font-weight: 700;">Rp {{ number_format($item['tarif'], 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty-state">Tidak ada calon tagihan baru untuk periode {{ $periode }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if(count($preview['skipped']) > 0)
    <div class="card">
        <h2 class="card-title" style="margin-bottom: 12px;">Kepesertaan yang Dilewati Otomatis ({{ count($preview['skipped']) }})</h2>
        @foreach($preview['skipped'] as $sk)
            <div style="padding: 10px 14px; background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                <div>
                    <strong class="text-navy">{{ $sk['enrollment']->student->nama_siswa ?? '-' }}</strong>
                    <span class="text-muted" style="font-size: 12.5px;">({{ $sk['enrollment']->program->nama_program ?? '-' }})</span>
                </div>
                <span class="badge badge-neutral">{{ $sk['reason'] }}</span>
            </div>
        @endforeach
    </div>
@endif
@endsection
