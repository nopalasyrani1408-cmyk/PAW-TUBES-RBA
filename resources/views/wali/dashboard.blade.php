@extends('layouts.app')

@section('content')
<div class="welcome-banner">
    <div>
        <h1 class="page-title">Halo, {{ auth()->user()->name }}</h1>
        <p class="page-sub" style="color: var(--rba-text-primary);">Pantau jadwal belajar, penempatan kelas, dan status tagihan SPP anak Anda.</p>
        <div class="header-actions" style="margin-top: 16px;">
            <a href="{{ route('wali.daftar') }}" class="btn btn-amber">+ Daftar Program Baru</a>
            <a href="{{ route('wali.tagihan') }}" class="btn btn-navy">Unggah Bukti Bayar</a>
        </div>
    </div>
    <img src="{{ asset('images/login-illustration.svg') }}" alt="Ilustrasi belajar anak" style="width: 220px; height: auto;">
</div>

<div class="card-header" style="margin-bottom: 14px;">
    <h2 class="card-title" style="font-size: 20px;">Data Anak &amp; Jadwal Kelas Aktif</h2>
    <span class="badge badge-belum_lunas">{{ $students->count() }} anak terdaftar</span>
</div>

<div class="grid-2">
    @forelse($students as $s)
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px;">
            <div class="cell-student">
                <div class="mini-avatar" style="width: 44px; height: 44px; font-size: 14px;">{{ strtoupper(substr($s->nama_siswa, 0, 2)) }}</div>
                <div>
                    <h3 style="font-size: 17px; font-weight: 700; color: var(--rba-text-heading);">{{ $s->nama_siswa }}</h3>
                    <div style="font-size: 12.5px; color: var(--rba-text-muted);">{{ $s->asal_sekolah ?? 'Program biMBA' }} &middot; {{ $s->nis }}</div>
                </div>
            </div>
            <span class="badge {{ $s->jenjang === 'Bimba' ? 'badge-belum_lunas' : 'badge-info' }}">{{ $s->jenjang }}</span>
        </div>

        <div style="border-top: 1px solid var(--rba-border-default); margin-top: 16px; padding-top: 14px;">
            <div style="font-size: 12px; font-weight: 600; color: var(--rba-text-muted); margin-bottom: 10px;">Program &amp; Kelas Terdaftar</div>
            @forelse($s->enrollments as $enr)
                <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); padding: 12px 14px; border-radius: 10px; margin-bottom: 8px;">
                    <div style="font-size: 13.5px; font-weight: 700; color: var(--rba-text-heading);">{{ $enr->program->nama_program ?? '-' }}</div>
                    <div style="font-size: 13px; font-weight: 600; color: var(--rba-brand-primary); margin-top: 2px;">{{ $enr->studyClass->nama_kelas ?? 'Menunggu penempatan pemilik' }}</div>
                    @if($enr->studyClass)
                        <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 2px;">{{ $enr->studyClass->hari }} &middot; {{ $enr->studyClass->jadwal_sesi }} ({{ $enr->studyClass->nama_tentor }})</div>
                    @endif
                </div>
            @empty
                <p style="font-size: 13px; color: var(--rba-text-muted);">Belum mendaftar program belajar.</p>
            @endforelse
        </div>
    </div>
    @empty
    <div class="card empty-state" style="grid-column: 1 / -1;">
        <strong>Belum ada data anak tertaut</strong>
        Hubungi admin RBA agar akun Wali Murid Anda ditautkan ke data siswa.
    </div>
    @endforelse
</div>

<div class="card-header" style="margin-bottom: 14px;">
    <h2 class="card-title" style="font-size: 20px;">Ringkasan Tagihan SPP Anak</h2>
    <a href="{{ route('wali.tagihan') }}" class="btn btn-outline btn-sm">Kelola Tagihan &rarr;</a>
</div>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode Invoice</th>
                <th>Nama Anak</th>
                <th>Program</th>
                <th>Periode</th>
                <th>Total Tagihan</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($billings as $b)
            <tr>
                <td><span class="code-chip">{{ $b->kode_tagihan }}</span></td>
                <td style="font-weight: 600;">{{ $b->student->nama_siswa ?? '-' }}</td>
                <td class="text-muted">{{ $b->program->nama_program ?? '-' }}</td>
                <td>{{ $b->periode_bulan }}</td>
                <td class="tabular" style="font-weight: 700;">Rp {{ number_format($b->total_bayar, 0, ',', '.') }}</td>
                <td><span class="badge badge-{{ $b->status }}">{{ ucwords(str_replace('_', ' ', $b->status)) }}</span></td>
            </tr>
            @empty
            <tr><td colspan="6" class="empty-state"><strong>Belum ada tagihan SPP</strong>Tagihan bulanan anak Anda akan muncul di sini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
