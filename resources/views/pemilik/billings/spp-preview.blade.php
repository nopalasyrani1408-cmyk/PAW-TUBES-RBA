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

<div class="grid-4" style="margin-bottom: 22px;">
    <div class="kpi-card">
        <div class="kpi-label">Siap Terbit</div>
        <div class="kpi-value text-navy">{{ count($preview['eligible']) }} Tagihan</div>
        <div class="kpi-meta">Periode {{ $periode }}</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Total Estimasi SPP</div>
        <div class="kpi-value text-blue">Rp {{ number_format($preview['estimated_total'], 0, ',', '.') }}</div>
        <div class="kpi-meta">Status awal: Belum Lunas</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Sudah Tercakup / Tidak Berlaku</div>
        <div class="kpi-value text-amber">{{ count($preview['skipped']) }} Baris</div>
        <div class="kpi-meta">Berhenti / sudah ditagih / per sesi</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Perlu Tinjauan Manual</div>
        <div class="kpi-value {{ count($preview['needs_review'] ?? []) > 0 ? 'text-red' : 'text-green' }}">{{ count($preview['needs_review'] ?? []) }} Baris</div>
        <div class="kpi-meta">Ditahan (tidak diterbitkan otomatis)</div>
    </div>
</div>

@if(!empty($preview['needs_review']))
    <div class="card" style="margin-bottom: 22px; border-color: #FCA5A5;">
        <div class="card-header">
            <h2 class="card-title text-red">Ditahan: Perlu Tinjauan Manual ({{ count($preview['needs_review']) }})</h2>
            <span class="badge badge-ditolak">Tidak Ikut Diterbitkan</span>
        </div>
        @foreach($preview['needs_review'] as $rev)
            <div style="padding: 10px 14px; background: #FEF2F2; border: 1px solid #FECACA; border-radius: 10px; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                <div>
                    <strong class="text-navy">{{ $rev['enrollment']->student->nama_siswa ?? '-' }}</strong>
                    <span class="text-muted" style="font-size: 12.5px;">({{ $rev['enrollment']->program->nama_program ?? '-' }} &middot; ENR #{{ $rev['enrollment_id'] }})</span>
                    <div style="font-size: 12px; color: #991B1B; margin-top: 2px;">{{ $rev['reason'] }}</div>
                </div>
                <span class="tabular" style="font-weight: 700; color: #991B1B;">Rp {{ number_format($rev['tarif'], 0, ',', '.') }}</span>
            </div>
        @endforeach
    </div>
@endif

<div class="card" style="margin-bottom: 22px;">
    <div class="card-header">
        <h2 class="card-title">Daftar Calon Tagihan Siap Terbit ({{ count($preview['eligible']) }})</h2>
        @if(count($preview['eligible']) > 0)
            <form method="POST" action="{{ route('pemilik.billings.spp.publish') }}">
                @csrf
                <input type="hidden" name="periode_bulan" value="{{ $periode }}">
                <input type="hidden" name="snapshot_hash" value="{{ $preview['snapshot_hash'] ?? '' }}">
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
