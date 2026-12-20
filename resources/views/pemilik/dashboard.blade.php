@extends('layouts.app')

@section('content')
<div class="welcome-banner">
    <div>
        <h1 class="page-title">Halo, {{ auth()->user()->name }}</h1>
        <p class="page-sub" style="color: var(--rba-text-primary);">Pantau pemasukan SPP, status tunggakan, dan sisa kuota kelas periode {{ now()->translatedFormat('F Y') }}.</p>
        <div class="header-actions" style="margin-top: 16px;">
            <a href="{{ route('pemilik.billings.create') }}" class="btn btn-amber">+ Buat Tagihan SPP</a>
            <a href="{{ route('pemilik.reports.csv') }}" class="btn btn-navy">Export CSV</a>
        </div>
    </div>

    <div class="banner-chips tabular">
        <div class="banner-chip">
            <span class="text-muted">Pemasukan Bulan Ini</span>
            <strong class="text-green">Rp {{ number_format($pemasukanBulanIni, 0, ',', '.') }}</strong>
        </div>
        <div class="banner-chip">
            <span class="text-muted">Tagihan Belum Lunas</span>
            <strong class="text-red">{{ $jumlahTagihanBelumLunas }} Tagihan</strong>
        </div>
        <div class="banner-chip">
            <span class="text-muted">Sisa Kuota Kelas</span>
            <strong class="text-navy">{{ $totalSisaKuota }} Kursi</strong>
        </div>
    </div>
</div>

<div class="grid-4">
    <div class="kpi-card">
        <div class="kpi-label">Total Siswa Aktif</div>
        <div class="kpi-value text-navy">{{ $totalSiswaAktif }} Siswa</div>
        <div class="kpi-meta"><a href="{{ route('pemilik.verifikasi', ['status' => 'menunggu_verifikasi']) }}" style="color: var(--rba-brand-primary); font-weight: 600;">{{ $menungguVerifikasi }} bukti menunggu verifikasi &rarr;</a></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Sisa Kuota Kelas</div>
        <div class="kpi-value text-amber">{{ $totalSisaKuota }} Kursi</div>
        <div class="kpi-meta">Dari {{ $classes->count() }} kelas belajar aktif</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Pemasukan Bulan Ini</div>
        <div class="kpi-value text-green">Rp {{ number_format($pemasukanBulanIni, 0, ',', '.') }}</div>
        <div class="kpi-meta">Pembayaran terverifikasi lunas</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Total Tunggakan</div>
        <div class="kpi-value text-red">Rp {{ number_format($totalTunggakan, 0, ',', '.') }}</div>
        <div class="kpi-meta">{{ $jumlahTagihanBelumLunas }} tagihan belum selesai</div>
    </div>
</div>

<div class="grid-2-1">
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Tagihan SPP Terbaru</h2>
                <p style="font-size: 12.5px; color: var(--rba-text-muted); margin-top: 2px;">Status pembayaran 5 tagihan terakhir.</p>
            </div>
            <a href="{{ route('pemilik.billings.index') }}" class="btn btn-outline btn-sm">Lihat Semua &rarr;</a>
        </div>
        <div class="table-wrap" style="border: none; box-shadow: none;">
            <table>
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Siswa</th>
                        <th>Program</th>
                        <th>Total Bayar</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tagihanTerbaru as $t)
                    <tr>
                        <td><span class="code-chip">{{ $t->kode_tagihan }}</span></td>
                        <td>
                            <div class="cell-student">
                                <div class="mini-avatar">{{ strtoupper(substr($t->student->nama_siswa ?? 'S', 0, 1)) }}</div>
                                <div>
                                    <div style="font-weight: 600;">{{ $t->student->nama_siswa ?? '-' }}</div>
                                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $t->periode_bulan }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="text-muted">{{ $t->program->nama_program ?? '-' }}</td>
                        <td class="tabular" style="font-weight: 700;">Rp {{ number_format($t->total_bayar, 0, ',', '.') }}</td>
                        <td><span class="badge badge-{{ $t->status }}">{{ ucwords(str_replace('_', ' ', $t->status)) }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="empty-state"><strong>Belum ada tagihan SPP</strong>Klik Buat Tagihan SPP di atas untuk menerbitkan tagihan baru.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Kuota Kelas Aktif</h2>
                <p style="font-size: 12.5px; color: var(--rba-text-muted); margin-top: 2px;">Keterisian kursi per rombongan belajar.</p>
            </div>
            <a href="{{ route('pemilik.classes.index') }}" style="font-size: 13px; font-weight: 700; color: var(--rba-brand-primary);">Kelola &rarr;</a>
        </div>

        @forelse($classes as $c)
            @php
                $terisi = max(0, $c->kuota_maks - $c->sisa_kuota);
                $persen = $c->kuota_maks > 0 ? round(($terisi / $c->kuota_maks) * 100) : 0;
                $barClass = $persen >= 90 ? 'full' : ($persen >= 70 ? 'warn' : '');
            @endphp
            <div style="padding: 14px 16px; background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; margin-bottom: 12px;">
                <div style="display: flex; justify-content: space-between; align-items: center; font-size: 13.5px;">
                    <strong class="text-navy">{{ $c->nama_kelas }}</strong>
                    <span class="tabular text-navy" style="font-size: 12.5px; font-weight: 700;">{{ $terisi }}/{{ $c->kuota_maks }}</span>
                </div>
                <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 2px;">{{ $c->nama_tentor }} &middot; {{ $c->jadwal_sesi }}</div>
                <div class="progress-bg">
                    <div class="progress-fill {{ $barClass }}" style="width: {{ $persen }}%;"></div>
                </div>
            </div>
        @empty
            <div class="empty-state"><strong>Belum ada kelas belajar</strong>Tambahkan kelas pada menu Kelas &amp; Kuota.</div>
        @endforelse
    </div>
</div>
@endsection
