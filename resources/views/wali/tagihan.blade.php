@extends('layouts.app')
@section('title', 'Tagihan · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Tagihan &amp; Pembayaran</h1>
        <p class="page-sub">Status tagihan hanya Lunas atau Belum Lunas. Pilih QRIS Midtrans otomatis atau Transfer Bank manual.</p>
    </div>
    <span class="badge badge-info">{{ $billings->count() }} tagihan</span>
</div>

<form method="GET" action="{{ route('wali.tagihan') }}" class="card" style="margin-bottom: 20px;">
    <div class="form-grid">
        <div>
            <label for="billStudent">Filter Anak</label>
            <select id="billStudent" name="student_id">
                <option value="">Semua Anak</option>
                @foreach($students as $st)
                    <option value="{{ $st->id }}" {{ request('student_id') == $st->id ? 'selected' : '' }}>{{ $st->nama_siswa }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="billPeriod">Periode Bulan</label>
            <input type="month" id="billPeriod" name="periode_bulan" value="{{ request('periode_bulan') }}">
        </div>
        <div>
            <label for="billStatus">Status Pembayaran</label>
            <select id="billStatus" name="status">
                <option value="">Semua Status</option>
                <option value="belum_lunas" {{ request('status') === 'belum_lunas' ? 'selected' : '' }}>Belum Lunas</option>
                <option value="lunas" {{ request('status') === 'lunas' ? 'selected' : '' }}>Lunas</option>
            </select>
        </div>
        <div style="display: flex; align-items: flex-end; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">Filter</button>
            <a href="{{ route('wali.tagihan') }}" class="btn btn-outline">Reset</a>
        </div>
    </div>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode &amp; Jenis</th>
                <th>Anak &amp; Program</th>
                <th>Periode &amp; Batas Bayar</th>
                <th>Total Tagihan</th>
                <th>Status Pembayaran</th>
                <th>Tindakan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($billings as $b)
            <tr>
                <td>
                    <span class="code-chip">{{ $b->kode_tagihan }}</span>
                    <div style="font-size: 11.5px; color: var(--rba-text-muted); margin-top: 4px;">
                        {{ $b->jenis_tagihan === 'pendaftaran_awal' ? 'Pendaftaran Awal' : 'SPP Bulanan' }}
                    </div>
                </td>
                <td>
                    <div style="font-weight: 700;" class="text-navy">{{ $b->student->nama_siswa ?? '-' }}</div>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $b->program->nama_program ?? '-' }}</div>
                </td>
                <td>
                    <div style="font-weight: 600;">{{ $b->periode_bulan }}</div>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">
                        {{ $b->jatuh_tempo ? 'Batas: ' . $b->jatuh_tempo->translatedFormat('d M Y') : '-' }}
                    </div>
                </td>
                <td class="tabular" style="font-weight: 800; color: var(--rba-text-heading);">
                    Rp {{ number_format($b->total_bayar, 0, ',', '.') }}
                </td>
                <td>
                    @if($b->isCancelled())
                        <span class="badge badge-neutral">Diarsipkan</span>
                    @else
                        <span class="badge badge-{{ $b->status }}">{{ $b->paymentStatusLabel() }}</span>
                    @endif
                    @if($b->processNoteLabel())
                        <div class="process-note {{ $b->payment_process_status === 'bukti_ditolak' ? 'danger' : 'info' }}">{{ $b->processNoteLabel() }}</div>
                    @endif
                </td>
                <td>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <a href="{{ route('wali.tagihan.show', $b) }}" class="btn btn-outline btn-sm">Detail</a>
                        @if($b->isLunas())
                            <a href="{{ route('wali.tagihan.receipt', $b) }}" class="btn btn-primary btn-sm">Kuitansi</a>
                        @elseif(!$b->isCancelled() && !$b->isPaymentLocked())
                            <a href="{{ route('wali.tagihan.qris', $b) }}" class="btn btn-amber btn-sm">QRIS</a>
                            <a href="{{ route('wali.tagihan.transfer', $b) }}" class="btn btn-soft btn-sm">
                                {{ $b->payment_process_status === 'bukti_ditolak' ? 'Perbaiki Bukti' : 'Transfer' }}
                            </a>
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="empty-state"><strong>Belum ada tagihan pada filter ini</strong>Tagihan pendaftaran awal dan SPP bulanan anak Anda akan tampil di sini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
