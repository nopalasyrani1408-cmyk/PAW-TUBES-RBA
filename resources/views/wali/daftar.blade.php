@extends('layouts.app')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Pendaftaran Program</h1>
        <p class="page-sub">Pilih anak dan program belajar yang diinginkan di Rumah Belajar Anakku.</p>
    </div>
    <a href="{{ route('wali.dashboard') }}" class="btn btn-outline">&larr; Kembali</a>
</div>

<div class="card" style="max-width: 640px;">
    @if($students->isEmpty())
        <div class="empty-state">
            <strong>Belum ada data anak tertaut</strong>
            Hubungi Pemilik RBA agar akun Wali Murid Anda ditautkan ke data siswa sebelum mendaftar program.
        </div>
    @else
        <form method="POST" action="{{ route('wali.daftar.store') }}">
            @csrf
            <div class="form-group">
                <label for="studentSelect">Pilih Nama Anak *</label>
                <select id="studentSelect" name="student_id" required>
                    @foreach($students as $s)
                        <option value="{{ $s->id }}" {{ old('student_id') == $s->id ? 'selected' : '' }}>{{ $s->nama_siswa }} ({{ $s->jenjang }})</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group">
                <label for="programSelect">Pilih Program &amp; Tarif *</label>
                <select id="programSelect" name="program_id" required>
                    @foreach($programs as $p)
                        <option value="{{ $p->id }}" {{ old('program_id') == $p->id ? 'selected' : '' }}>
                            {{ $p->nama_program }} · Rp {{ number_format($p->tarif, 0, ',', '.') }} / {{ str_replace('per_', '', $p->satuan_tarif) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-group">
                <label for="catatanWali">Catatan / Preferensi Jadwal</label>
                <textarea id="catatanWali" name="catatan_wali" rows="3" placeholder="Contoh: Mohon sesi sore hari Senin & Kamis">{{ old('catatan_wali') }}</textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; padding-top: 8px;">
                <a href="{{ route('wali.dashboard') }}" class="btn btn-outline">Batal</a>
                <button type="submit" class="btn btn-primary">Kirim Pendaftaran Program</button>
            </div>
        </form>
    @endif
</div>
@endsection
