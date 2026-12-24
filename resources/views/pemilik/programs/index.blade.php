@extends('layouts.app')
@section('title', 'Program & Tarif · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Program &amp; Tarif</h1>
        <p class="page-sub">Sumber tunggal tarif dan ketentuan layanan untuk halaman utama website, formulir pengajuan, dan tagihan. Biaya pendaftaran awal Rp 0.</p>
    </div>
    <div class="tab-strip">
        <a href="{{ route('pemilik.programs.index') }}" class="active">Program</a>
        <a href="{{ route('pemilik.classes.index') }}">Kelas &amp; Jadwal</a>
        <a href="{{ route('pemilik.resources.index') }}">Tentor &amp; Materi</a>
    </div>
</div>

<details class="add-panel">
    <summary><span>+ Tambah Program Belajar Baru</span><span class="text-muted" style="font-size: 12.5px; font-weight: 600;">Buka / Tutup</span></summary>
    <div class="add-panel-body">
        <form method="POST" action="{{ route('pemilik.programs.store') }}">
            @csrf
            <div class="form-grid">
                <div><label>Nama Program *</label><input type="text" name="nama_program" placeholder="Contoh: Kelas Reguler SMP" required></div>
                <div><label>Jenis Layanan *</label><select name="jenis_program" required><option value="Reguler">Reguler</option><option value="Private">Privat</option><option value="Private Online">Privat Online</option><option value="Home Visit">Home Visit</option><option value="Bimba">biMBA</option></select></div>
                <div><label>Tarif Utama (Rp) *</label><input type="number" name="tarif" required min="0" placeholder="400000"></div>
                <div><label>Satuan Tarif *</label><select name="satuan_tarif" required><option value="per_bulan">Per Bulan</option><option value="per_pertemuan">Per Pertemuan</option></select></div>
                <div><label>Jumlah Pertemuan / Paket</label><input type="number" name="jumlah_pertemuan" value="8" min="1" max="31"></div>
                <div><label>Biaya Modul Opsional (Rp)</label><input type="number" name="biaya_modul_opsional" value="0" min="0"></div>
                <div><label>Deskripsi</label><input type="text" name="deskripsi" placeholder="Ringkasan layanan"></div>
                <div><label>Aturan Ganti Hari</label><input type="text" name="aturan_ganti_hari" placeholder="Ketentuan izin / ganti hari"></div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top: 14px;">Simpan Program</button>
        </form>
    </div>
</details>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Program</th>
                <th>Layanan</th>
                <th>Tarif &amp; Modul Opsional</th>
                <th>Aturan &amp; Deskripsi</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @foreach($programs as $p)
            <tr>
                <td>
                    <strong class="text-navy">{{ $p->nama_program }}</strong>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $p->study_classes_count }} kelas &middot; {{ $p->jumlah_pertemuan }} sesi</div>
                </td>
                <td><span class="badge {{ $p->jenis_program === 'Bimba' || $p->jenis_program === 'Home Visit' ? 'badge-belum_lunas' : 'badge-info' }}">{{ $p->jenis_program }}</span></td>
                <td class="tabular">
                    <strong class="text-navy">{{ $p->displayTarifLabel() }}</strong>
                    <span class="text-muted" style="font-size: 12px;">/ {{ str_replace('per_', '', $p->satuan_tarif) }}</span>
                    @if($p->biaya_modul_opsional > 0)
                        <div style="font-size: 12px; color: var(--rba-text-muted);">Modul opsional: Rp {{ number_format($p->biaya_modul_opsional, 0, ',', '.') }}</div>
                    @endif
                </td>
                <td style="max-width: 340px;">
                    <div class="text-muted" style="font-size: 12.5px;">{{ $p->deskripsi }}</div>
                    @if($p->aturan_ganti_hari)
                        <div style="font-size: 12px; color: var(--rba-text-heading); margin-top: 4px;">{{ $p->aturan_ganti_hari }}</div>
                    @endif
                </td>
                <td>
                    <form method="POST" action="{{ route('pemilik.programs.destroy', $p) }}" onsubmit="return confirm('Hapus program ini?')">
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
