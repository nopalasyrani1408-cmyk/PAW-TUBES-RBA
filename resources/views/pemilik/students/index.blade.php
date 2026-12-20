@extends('layouts.app')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Data Master Siswa</h1>
        <p class="page-sub">Kelola profil siswa aktif, jadwal gajian orang tua, dan tautan akun Portal Wali.</p>
    </div>
    <span class="badge badge-info">{{ $students->count() }} siswa</span>
</div>

<details class="add-panel">
    <summary><span>+ Tambah Siswa Baru</span><span class="text-muted" style="font-size: 12.5px; font-weight: 600;">Buka / Tutup</span></summary>
    <div class="add-panel-body">
        <form method="POST" action="{{ route('pemilik.students.store') }}">
            @csrf
            <div class="form-grid">
                <div><label>Nama Siswa *</label><input type="text" name="nama_siswa" placeholder="Nama lengkap siswa" required></div>
                <div><label>Jenjang *</label><select name="jenjang" required><option value="Bimba">biMBA</option><option value="SD">SD</option><option value="SMP">SMP</option><option value="SMA">SMA</option></select></div>
                <div><label>Asal Sekolah</label><input type="text" name="asal_sekolah" placeholder="Contoh: SMPN 10 Depok"></div>
                <div><label>Nama Orang Tua *</label><input type="text" name="nama_ortu" placeholder="Nama orang tua / wali" required></div>
                <div><label>No. WA Orang Tua *</label><input type="text" name="no_wa_ortu" placeholder="0812xxxxxxxx" required></div>
                <div><label>Tanggal Gajian Ortu *</label><select name="tanggal_gajian_ortu"><option value="25">Tanggal 25</option><option value="28">Tanggal 28</option><option value="1" selected>Tanggal 1</option><option value="5">Tanggal 5</option></select></div>
                <div><label>Akun Portal Wali</label><select name="user_id"><option value="">-- Tanpa Akun --</option>@foreach($walis as $w)<option value="{{ $w->id }}">{{ $w->name }} ({{ $w->email }})</option>@endforeach</select></div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top: 16px;">Simpan Data Siswa</button>
        </form>
    </div>
</details>

<form method="GET" action="{{ route('pemilik.students.index') }}" class="card" style="margin-bottom: 20px;">
    <div class="form-grid">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama siswa, NIS, atau orang tua">
        <select name="jenjang" aria-label="Filter jenjang">
            <option value="">Semua Jenjang</option>
            <option value="Bimba" {{ request('jenjang') == 'Bimba' ? 'selected' : '' }}>biMBA</option>
            <option value="SD" {{ request('jenjang') == 'SD' ? 'selected' : '' }}>SD</option>
            <option value="SMP" {{ request('jenjang') == 'SMP' ? 'selected' : '' }}>SMP</option>
            <option value="SMA" {{ request('jenjang') == 'SMA' ? 'selected' : '' }}>SMA</option>
        </select>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">Cari</button>
            <a href="{{ route('pemilik.students.index') }}" class="btn btn-outline">Reset</a>
        </div>
    </div>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>NIS</th>
                <th>Siswa</th>
                <th>Jenjang &amp; Sekolah</th>
                <th>Orang Tua &amp; WA</th>
                <th>Portal Wali</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($students as $s)
            <tr>
                <td><span class="code-chip">{{ $s->nis }}</span></td>
                <td>
                    <div class="cell-student">
                        <div class="mini-avatar">{{ strtoupper(substr($s->nama_siswa, 0, 1)) }}</div>
                        <strong class="text-navy">{{ $s->nama_siswa }}</strong>
                    </div>
                </td>
                <td>
                    <span class="badge {{ $s->jenjang === 'Bimba' ? 'badge-belum_lunas' : 'badge-info' }}">{{ $s->jenjang }}</span>
                    <span style="margin-left: 6px;">{{ $s->asal_sekolah ?? '-' }}</span>
                </td>
                <td>
                    <div style="font-weight: 600;">{{ $s->nama_ortu }}</div>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">WA: {{ $s->no_wa_ortu }} &middot; Gajian tgl {{ $s->tanggal_gajian_ortu }}</div>
                </td>
                <td class="text-muted">{{ $s->wali->email ?? '-' }}</td>
                <td>
                    <form method="POST" action="{{ route('pemilik.students.destroy', $s) }}" onsubmit="return confirm('Hapus siswa ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="empty-state"><strong>Belum ada data siswa</strong>Klik Tambah Siswa Baru di atas untuk mendaftarkan siswa.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
