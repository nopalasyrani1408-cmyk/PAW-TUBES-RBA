@extends('layouts.app')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Data Master Kelas &amp; Kuota</h1>
        <p class="page-sub">Kelola rombongan kelas, tentor pengampu, jadwal sesi, dan sisa kuota kursi.</p>
    </div>
    <span class="badge badge-info">{{ $classes->count() }} kelas aktif</span>
</div>

<details class="add-panel">
    <summary><span>+ Tambah Kelas Belajar Baru</span><span class="text-muted" style="font-size: 12.5px; font-weight: 600;">Buka / Tutup</span></summary>
    <div class="add-panel-body">
        <form method="POST" action="{{ route('pemilik.classes.store') }}">
            @csrf
            <div class="form-grid">
                <div><label>Program Induk *</label><select name="program_id" required>@foreach($programs as $p)<option value="{{ $p->id }}">{{ $p->nama_program }}</option>@endforeach</select></div>
                <div><label>Nama Kelas *</label><input type="text" name="nama_kelas" placeholder="Contoh: Reguler SMP-A (Sore)" required></div>
                <div><label>Nama Tentor *</label><input type="text" name="nama_tentor" placeholder="Nama tentor pengampu" required></div>
                <div><label>Jadwal Sesi *</label><select name="jadwal_sesi" required><option value="Pagi (09.30-12.00)">Pagi (09.30-12.00)</option><option value="Sore Sesi 1 (16.30-18.00)" selected>Sore Sesi 1 (16.30-18.00)</option><option value="Malam Sesi 2 (18.30-20.00)">Malam Sesi 2 (18.30-20.00)</option><option value="Fleksibel">Fleksibel</option></select></div>
                <div><label>Hari *</label><input type="text" name="hari" value="Senin & Kamis" required></div>
                <div><label>Kuota Maksimal *</label><input type="number" name="kuota_maks" value="5" min="1" max="50" required></div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top: 16px;">Simpan Kelas</button>
        </form>
    </div>
</details>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Nama Kelas</th>
                <th>Program</th>
                <th>Tentor</th>
                <th>Jadwal &amp; Hari</th>
                <th>Sisa Kuota</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @foreach($classes as $c)
            <tr>
                <td style="font-weight: 700;" class="text-navy">{{ $c->nama_kelas }}</td>
                <td class="text-muted">{{ $c->program->nama_program ?? '-' }}</td>
                <td style="font-weight: 600;">{{ $c->nama_tentor }}</td>
                <td>
                    <div style="font-weight: 600;">{{ $c->jadwal_sesi }}</div>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $c->hari }}</div>
                </td>
                <td>
                    <span class="badge {{ $c->sisa_kuota == 0 ? 'badge-menunggak' : 'badge-aktif' }} tabular">
                        {{ $c->sisa_kuota }} / {{ $c->kuota_maks }} Kursi
                    </span>
                </td>
                <td>
                    <form method="POST" action="{{ route('pemilik.classes.destroy', $c) }}" onsubmit="return confirm('Hapus kelas ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
