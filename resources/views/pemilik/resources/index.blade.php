@extends('layouts.app')
@section('title', 'Tentor & Materi · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Tentor &amp; Materi</h1>
        <p class="page-sub">Kelola daftar resmi tentor agar pengecekan bentrok jadwal akurat, serta unggah materi atau lembar latihan untuk siswa aktif Lunas.</p>
    </div>
    <div class="tab-strip">
        <a href="{{ route('pemilik.programs.index') }}">Program</a>
        <a href="{{ route('pemilik.classes.index') }}">Kelas &amp; Jadwal</a>
        <a href="{{ route('pemilik.resources.index') }}" class="active">Tentor &amp; Materi</a>
    </div>
</div>

<div class="grid-2" style="margin-bottom: 24px;">
    <div class="card">
        <h2 class="card-title" style="margin-bottom: 12px;">Daftar Tentor ({{ $tutors->count() }})</h2>
        <form method="POST" action="{{ route('pemilik.tutors.store') }}" style="padding-bottom: 16px; border-bottom: 1px solid var(--rba-border-default); margin-bottom: 16px;">
            @csrf
            <div class="form-grid" style="margin-bottom: 10px;">
                <div><label>Nama Tentor *</label><input type="text" name="nama" placeholder="Contoh: Kak Rika" required></div>
                <div><label>Spesialisasi</label><input type="text" name="spesialisasi" placeholder="Matematika SD/SMP"></div>
                <div><label>No. WhatsApp</label><input type="tel" name="no_hp" placeholder="0812xxxxxxxx"></div>
                <div><label>Honor Default / Sesi (Rp) *</label><input type="number" name="tarif_default" value="75000" min="0" required></div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">+ Tambah Tentor</button>
        </form>

        @forelse($tutors as $t)
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 12px 14px; margin-bottom: 10px;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap;">
                    <div>
                        <strong class="text-navy">{{ $t->nama }}</strong>
                        <span class="badge {{ $t->status_aktif ? 'badge-lunas' : 'badge-neutral' }}" style="height: 20px; font-size: 10.5px; margin-left: 6px;">{{ $t->status_aktif ? 'Aktif' : 'Nonaktif' }}</span>
                        <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 2px;">
                            {{ $t->spesialisasi ?: 'Umum' }} &middot; Honor Rp {{ number_format($t->tarif_default, 0, ',', '.') }}/sesi
                            @if($t->no_hp) &middot; {{ $t->no_hp }} @endif
                        </div>
                    </div>
                    <form method="POST" action="{{ route('pemilik.tutors.destroy', $t) }}" onsubmit="return confirm('Hapus tentor ini dari daftar pengajar?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                    </form>
                </div>
                <details style="margin-top: 8px;">
                    <summary style="cursor: pointer; font-size: 12px; font-weight: 700; color: var(--rba-brand-primary);">Edit Tentor</summary>
                    <form method="POST" action="{{ route('pemilik.tutors.update', $t) }}" style="margin-top: 8px; display: flex; flex-direction: column; gap: 6px;">
                        @csrf
                        @method('PUT')
                        <input type="text" name="nama" value="{{ $t->nama }}" required style="height: 34px; font-size: 12.5px;">
                        <input type="text" name="spesialisasi" value="{{ $t->spesialisasi }}" placeholder="Spesialisasi" style="height: 34px; font-size: 12.5px;">
                        <div style="display: flex; gap: 6px;">
                            <input type="tel" name="no_hp" value="{{ $t->no_hp }}" placeholder="No. WA" style="height: 34px; font-size: 12.5px; flex: 1;">
                            <input type="number" name="tarif_default" value="{{ $t->tarif_default }}" min="0" required style="height: 34px; font-size: 12.5px; flex: 1;">
                        </div>
                        <select name="status_aktif" style="height: 34px; font-size: 12.5px;">
                            <option value="1" {{ $t->status_aktif ? 'selected' : '' }}>Aktif</option>
                            <option value="0" {{ !$t->status_aktif ? 'selected' : '' }}>Nonaktif</option>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                    </form>
                </details>
            </div>
        @empty
            <div class="empty-state" style="padding: 18px;">Belum ada data tentor.</div>
        @endforelse
    </div>

    <div class="card">
        <h2 class="card-title" style="margin-bottom: 12px;">Materi &amp; Lembar Latihan ({{ $materials->count() }})</h2>
        <form method="POST" action="{{ route('pemilik.materials.store') }}" enctype="multipart/form-data" style="padding-bottom: 16px; border-bottom: 1px solid var(--rba-border-default); margin-bottom: 16px;">
            @csrf
            <div class="form-grid" style="margin-bottom: 10px;">
                <div>
                    <label>Kelas Tujuan *</label>
                    <select name="study_class_id" required>
                        @foreach($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->nama_kelas }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label>Judul Materi *</label><input type="text" name="judul" placeholder="Contoh: Latihan Pecahan Bab 3" required></div>
            </div>
            <div class="form-group">
                <label>Deskripsi Singkat</label>
                <input type="text" name="deskripsi" placeholder="Ringkasan isi atau instruksi pengerjaan">
            </div>
            <div class="form-grid" style="margin-bottom: 10px;">
                <div><label>Unggah File (PDF/DOC/JPG, maks 5 MB)</label><input type="file" name="file_materi" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"></div>
                <div><label>Atau Tautan URL Materi</label><input type="url" name="tautan_url" placeholder="https://drive.google.com/..."></div>
            </div>
            <button type="submit" class="btn btn-amber btn-sm">+ Tambah Materi</button>
        </form>

        @forelse($materials as $m)
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 12px 14px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                <div>
                    <strong class="text-navy">{{ $m->judul }}</strong>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $m->studyClass->nama_kelas ?? '-' }} &middot; {{ $m->created_at->translatedFormat('d M Y') }}</div>
                    @if($m->deskripsi)
                        <div style="font-size: 12px; color: var(--rba-text-secondary); margin-top: 2px;">{{ $m->deskripsi }}</div>
                    @endif
                </div>
                <div style="display: flex; gap: 6px;">
                    <a href="{{ route('materials.download', $m) }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Buka</a>
                    <form method="POST" action="{{ route('pemilik.materials.destroy', $m) }}" onsubmit="return confirm('Hapus materi ini dari daftar materi kelas?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="empty-state" style="padding: 18px;">Belum ada materi kelas diunggah.</div>
        @endforelse
    </div>
</div>
@endsection
