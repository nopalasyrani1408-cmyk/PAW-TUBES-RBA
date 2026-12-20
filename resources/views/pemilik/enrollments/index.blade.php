@extends('layouts.app')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Penempatan Siswa ke Kelas</h1>
        <p class="page-sub">Tempatkan siswa ke rombongan kelas yang tersedia. Kuota kursi otomatis terpotong saat disimpan.</p>
    </div>
    <span class="badge badge-info">{{ $enrollments->count() }} pendaftaran</span>
</div>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode Daftar</th>
                <th>Siswa</th>
                <th>Program</th>
                <th>Kelas Saat Ini</th>
                <th>Status</th>
                <th>Atur Kelas</th>
            </tr>
        </thead>
        <tbody>
            @forelse($enrollments as $e)
            <tr>
                <td><span class="code-chip">{{ $e->kode_pendaftaran }}</span></td>
                <td>
                    <div style="font-weight: 700;" class="text-navy">{{ $e->student->nama_siswa ?? '-' }}</div>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $e->student->jenjang ?? '-' }} &middot; {{ $e->catatan_wali ?? '-' }}</div>
                </td>
                <td class="text-muted">{{ $e->program->nama_program ?? '-' }}</td>
                <td style="font-weight: 600;">{{ $e->studyClass->nama_kelas ?? 'Belum Ditempatkan' }}</td>
                <td><span class="badge badge-{{ $e->status }}">{{ ucwords(str_replace('_', ' ', $e->status)) }}</span></td>
                <td>
                    @php
                        $eligibleClasses = $classes->filter(fn ($c) => $c->program_id === $e->program_id && ($c->sisa_kuota > 0 || $c->id === $e->study_class_id));
                    @endphp
                    <form method="POST" action="{{ route('pemilik.enrollments.assign', $e) }}" style="display: flex; gap: 8px; align-items: center;">
                        @csrf
                        <select name="study_class_id" style="min-width: 210px; height: 34px; font-size: 13px;" required aria-label="Pilih kelas" {{ $eligibleClasses->isEmpty() ? 'disabled' : '' }}>
                            @if($eligibleClasses->isEmpty())
                                <option value="">Belum ada kelas tersedia</option>
                            @else
                                <option value="">-- Pilih Kelas --</option>
                                @foreach($eligibleClasses as $c)
                                    <option value="{{ $c->id }}" {{ $e->study_class_id == $c->id ? 'selected' : '' }}>
                                        {{ $c->nama_kelas }} (Sisa: {{ $c->sisa_kuota }})
                                    </option>
                                @endforeach
                            @endif
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm" {{ $eligibleClasses->isEmpty() ? 'disabled' : '' }}>Simpan</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="empty-state"><strong>Belum ada pendaftaran masuk</strong>Pendaftaran program dari Portal Wali akan muncul di sini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
