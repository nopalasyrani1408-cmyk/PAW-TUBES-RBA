@extends('layouts.app')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Laporan Keuangan &amp; Tunggakan</h1>
        <p class="page-sub">Filter berdasarkan periode lalu unduh laporan transaksi dalam format CSV atau PDF.</p>
    </div>
    <div class="header-actions">
        <a href="{{ route('pemilik.reports.csv', request()->query()) }}" class="btn btn-navy">Export CSV</a>
        <a href="{{ route('pemilik.reports.pdf', request()->query()) }}" class="btn btn-outline">Export PDF</a>
    </div>
</div>

<form method="GET" action="{{ route('pemilik.reports.index') }}" class="card" style="margin-bottom: 20px;">
    <div class="form-grid">
        <div><label>Tanggal Mulai</label><input type="date" name="tanggal_mulai" value="{{ request('tanggal_mulai') }}"></div>
        <div><label>Tanggal Selesai</label><input type="date" name="tanggal_selesai" value="{{ request('tanggal_selesai') }}"></div>
        <div>
            <label>Status Pembayaran</label>
            <select name="status">
                <option value="">Semua Status</option>
                <option value="lunas" {{ request('status') == 'lunas' ? 'selected' : '' }}>Lunas</option>
                <option value="menunggu_verifikasi" {{ request('status') == 'menunggu_verifikasi' ? 'selected' : '' }}>Menunggu Verifikasi</option>
                <option value="belum_lunas" {{ request('status') == 'belum_lunas' ? 'selected' : '' }}>Belum Lunas</option>
                <option value="menunggak" {{ request('status') == 'menunggak' ? 'selected' : '' }}>Menunggak</option>
                <option value="ditolak" {{ request('status') == 'ditolak' ? 'selected' : '' }}>Ditolak</option>
            </select>
        </div>
        <div style="display: flex; align-items: flex-end; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">Tampilkan</button>
            <a href="{{ route('pemilik.reports.index') }}" class="btn btn-outline">Reset</a>
        </div>
    </div>
</form>

<div class="grid-3">
    <div class="kpi-card">
        <div class="kpi-label">Total Tagihan Terbit</div>
        <div class="kpi-value text-navy">Rp {{ number_format($totalSemua, 0, ',', '.') }}</div>
        <div class="kpi-meta">{{ $billings->count() }} transaksi pada periode terpilih</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Total Pemasukan (Lunas)</div>
        <div class="kpi-value text-green">Rp {{ number_format($totalLunas, 0, ',', '.') }}</div>
        <div class="kpi-meta">Pembayaran terverifikasi masuk</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Total Piutang / Tunggakan</div>
        <div class="kpi-value text-red">Rp {{ number_format($totalBelumLunas, 0, ',', '.') }}</div>
        <div class="kpi-meta">Menunggu pelunasan atau verifikasi</div>
    </div>
</div>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode</th>
                <th>Tanggal Terbit</th>
                <th>Nama Siswa</th>
                <th>Program</th>
                <th>Periode</th>
                <th>Total Bayar</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($billings as $r)
            <tr>
                <td><span class="code-chip">{{ $r->kode_tagihan }}</span></td>
                <td class="text-muted">{{ $r->tanggal_terbit?->format('d M Y') }}</td>
                <td style="font-weight: 700;" class="text-navy">{{ $r->student->nama_siswa ?? '-' }}</td>
                <td class="text-muted">{{ $r->program->nama_program ?? '-' }}</td>
                <td>{{ $r->periode_bulan }}</td>
                <td class="tabular" style="font-weight: 700;">Rp {{ number_format($r->total_bayar, 0, ',', '.') }}</td>
                <td><span class="badge badge-{{ $r->status }}">{{ ucwords(str_replace('_', ' ', $r->status)) }}</span></td>
            </tr>
            @empty
            <tr><td colspan="7" class="empty-state"><strong>Tidak ada data transaksi</strong>Ubah rentang tanggal atau reset filter untuk melihat laporan.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
