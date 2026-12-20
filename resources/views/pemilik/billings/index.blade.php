@extends('layouts.app')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Tagihan SPP Bulanan</h1>
        <p class="page-sub">Cari, filter status, urutkan nominal, dan terbitkan tagihan bulanan siswa.</p>
    </div>
    <a href="{{ route('pemilik.billings.create') }}" class="btn btn-amber">+ Buat Tagihan Bulanan</a>
</div>

<form method="GET" action="{{ route('pemilik.billings.index') }}" class="card" style="margin-bottom: 20px;">
    <div class="form-grid">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama siswa atau kode tagihan">
        <select name="status" aria-label="Filter status">
            <option value="">Semua Status</option>
            <option value="belum_lunas" {{ request('status') == 'belum_lunas' ? 'selected' : '' }}>Belum Lunas</option>
            <option value="menunggu_verifikasi" {{ request('status') == 'menunggu_verifikasi' ? 'selected' : '' }}>Menunggu Verifikasi</option>
            <option value="lunas" {{ request('status') == 'lunas' ? 'selected' : '' }}>Lunas</option>
            <option value="menunggak" {{ request('status') == 'menunggak' ? 'selected' : '' }}>Menunggak</option>
            <option value="ditolak" {{ request('status') == 'ditolak' ? 'selected' : '' }}>Ditolak</option>
        </select>
        <select name="program_id" aria-label="Filter program">
            <option value="">Semua Program</option>
            @foreach($programs as $p)
                <option value="{{ $p->id }}" {{ request('program_id') == $p->id ? 'selected' : '' }}>{{ $p->nama_program }}</option>
            @endforeach
        </select>
        <select name="sort" aria-label="Urutkan">
            <option value="terbaru" {{ request('sort') == 'terbaru' ? 'selected' : '' }}>Urutkan: Terbaru</option>
            <option value="terlama" {{ request('sort') == 'terlama' ? 'selected' : '' }}>Urutkan: Terlama</option>
            <option value="nominal_terbesar" {{ request('sort') == 'nominal_terbesar' ? 'selected' : '' }}>Nominal Terbesar</option>
            <option value="nominal_terkecil" {{ request('sort') == 'nominal_terkecil' ? 'selected' : '' }}>Nominal Terkecil</option>
        </select>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">Filter</button>
            <a href="{{ route('pemilik.billings.index') }}" class="btn btn-outline">Reset</a>
        </div>
    </div>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode</th>
                <th>Siswa &amp; Jadwal Gajian Ortu</th>
                <th>Program</th>
                <th>Periode</th>
                <th>Rincian Biaya</th>
                <th>Total Bayar</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($billings as $b)
            <tr>
                <td><span class="code-chip">{{ $b->kode_tagihan }}</span></td>
                <td>
                    <div class="cell-student">
                        <div class="mini-avatar">{{ strtoupper(substr($b->student->nama_siswa ?? 'S', 0, 1)) }}</div>
                        <div>
                            <div style="font-weight: 700;" class="text-navy">{{ $b->student->nama_siswa ?? '-' }}</div>
                            <div style="font-size: 12px; color: var(--rba-text-muted);">WA: {{ $b->student->no_wa_ortu ?? '-' }} &middot; Gajian tgl {{ $b->student->tanggal_gajian_ortu ?? '-' }}</div>
                        </div>
                    </div>
                </td>
                <td class="text-muted">{{ $b->program->nama_program ?? '-' }}</td>
                <td><span class="code-chip">{{ $b->periode_bulan }}</span></td>
                <td class="tabular" style="font-size: 12px;">
                    Tarif: Rp {{ number_format($b->harga_program, 0, ',', '.') }}<br>
                    <span class="text-green">+Modul: Rp {{ number_format($b->biaya_modul, 0, ',', '.') }}</span> &middot;
                    <span class="text-amber">-Diskon: Rp {{ number_format($b->diskon, 0, ',', '.') }}</span>
                </td>
                <td class="tabular text-navy" style="font-weight: 800;">Rp {{ number_format($b->total_bayar, 0, ',', '.') }}</td>
                <td><span class="badge badge-{{ $b->status }}">{{ ucwords(str_replace('_', ' ', $b->status)) }}</span></td>
            </tr>
            @empty
            <tr><td colspan="7" class="empty-state"><strong>Data tagihan tidak ditemukan</strong>Ubah kata kunci pencarian atau reset filter.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="pagination-wrap">{{ $billings->links() }}</div>
@endsection
