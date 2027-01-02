@extends('layouts.app')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Buat Tagihan SPP Bulanan</h1>
        <p class="page-sub">Tarif terhitung otomatis sesuai program dan sistem mencegah tagihan ganda pada bulan yang sama.</p>
    </div>
    <a href="{{ route('pemilik.billings.index') }}" class="btn btn-outline">&larr; Kembali</a>
</div>

<div class="card" style="max-width: 680px;">
    <form method="POST" action="{{ route('pemilik.billings.store') }}">
        @csrf
        <div class="form-group">
            <label for="studentSelect">Pilih Siswa Aktif *</label>
            <select id="studentSelect" name="student_id" required>
                <option value="">-- Pilih Siswa --</option>
                @foreach($students as $s)
                    <option value="{{ $s->id }}" {{ old('student_id') == $s->id ? 'selected' : '' }}>
                        {{ $s->nis }} · {{ $s->nama_siswa }} ({{ $s->jenjang }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label for="program_select">Pilih Program Belajar *</label>
            <select id="program_select" name="program_id" required>
                <option value="" data-tarif="0">-- Pilih Program &amp; Tarif --</option>
                @foreach($programs as $p)
                    <option value="{{ $p->id }}" data-tarif="{{ $p->tarif }}" {{ old('program_id') == $p->id ? 'selected' : '' }}>
                        {{ $p->nama_program }} · Rp {{ number_format($p->tarif, 0, ',', '.') }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label for="periodeBulan">Periode Bulan Tagihan *</label>
            <input type="month" id="periodeBulan" name="periode_bulan" value="{{ old('periode_bulan', now()->format('Y-m')) }}" required>
        </div>

        @if(!empty($activeEnrollments) && $activeEnrollments->isNotEmpty())
            <div class="form-group">
                <label for="enrollmentSelect">Tautkan Kepesertaan Aktif (Opsional)</label>
                <select id="enrollmentSelect" name="enrollment_id">
                    <option value="">Otomatis cocokkan (bila tunggal dan aktif)</option>
                    @foreach($activeEnrollments as $ae)
                        <option value="{{ $ae->id }}" {{ old('enrollment_id') == $ae->id ? 'selected' : '' }}>
                            {{ $ae->kode_pendaftaran }} · {{ $ae->student->nama_siswa ?? '-' }} · {{ $ae->program->nama_program ?? '-' }} ({{ $ae->studyClass->nama_kelas ?? '-' }})
                        </option>
                    @endforeach
                </select>
                <span class="helper-text">Wajib dipilih jika siswa memiliki lebih dari satu kepesertaan aktif pada program yang sama.</span>
            </div>
        @endif

        <div class="grid-2" style="margin-bottom: 0;">
            <div class="form-group">
                <label for="biaya_modul">Biaya Modul Tambahan (Rp)</label>
                <input type="number" id="biaya_modul" name="biaya_modul" value="{{ old('biaya_modul', 0) }}" min="0">
            </div>
            <div class="form-group">
                <label for="diskon">Potongan / Diskon (Rp)</label>
                <input type="number" id="diskon" name="diskon" value="{{ old('diskon', 0) }}" min="0">
            </div>
        </div>

        <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); padding: 18px 20px; border-radius: 12px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; gap: 16px;">
            <div>
                <div style="font-size: 12px; font-weight: 700; color: var(--rba-brand-primary);">Perhitungan Otomatis</div>
                <div style="font-size: 13px; color: var(--rba-text-secondary);">Tarif Program + Biaya Modul - Diskon</div>
            </div>
            <strong id="preview_total" class="tabular text-navy" style="font-size: 24px;">Rp 0</strong>
        </div>

        <div class="form-group">
            <label for="catatanTagihan">Catatan Tagihan (Opsional)</label>
            <textarea id="catatanTagihan" name="catatan" rows="2" placeholder="Contoh: Termasuk modul Matematika">{{ old('catatan') }}</textarea>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 10px;">
            <a href="{{ route('pemilik.billings.index') }}" class="btn btn-outline">Batal</a>
            <button type="submit" class="btn btn-primary">Simpan &amp; Terbitkan Tagihan</button>
        </div>
    </form>
</div>

<script>
const prog = document.getElementById('program_select');
const modul = document.getElementById('biaya_modul');
const diskon = document.getElementById('diskon');
const out = document.getElementById('preview_total');

function updateTotal() {
    const tarif = parseInt(prog.options[prog.selectedIndex]?.getAttribute('data-tarif'), 10) || 0;
    const m = parseInt(modul.value, 10) || 0;
    const d = parseInt(diskon.value, 10) || 0;
    out.textContent = 'Rp ' + Math.max(0, (tarif + m) - d).toLocaleString('id-ID');
}

prog.addEventListener('change', updateTotal);
modul.addEventListener('input', updateTotal);
diskon.addEventListener('input', updateTotal);
updateTotal();
</script>
@endsection
