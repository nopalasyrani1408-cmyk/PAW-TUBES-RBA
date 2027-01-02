@extends('layouts.app')
@section('title', 'Tagihan · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Daftar Tagihan</h1>
        <p class="page-sub">Status pembayaran hanya Lunas atau Belum Lunas. Proses verifikasi bukti dan arsip pembatalan tercatat terpisah.</p>
    </div>
    <div class="header-actions">
        <a href="{{ route('pemilik.billings.spp.preview') }}" class="btn btn-primary">+ Terbitkan SPP</a>
        <a href="{{ route('pemilik.billings.create') }}" class="btn btn-amber">+ Buat Tagihan</a>
    </div>
</div>

<div style="margin-bottom: 20px;">
    <div class="tab-strip">
        <a href="{{ route('pemilik.reports.index') }}">Laporan Kas</a>
        <a href="{{ route('pemilik.billings.index') }}" class="active">Daftar Tagihan</a>
        <a href="{{ route('pemilik.billings.spp.preview') }}">Terbitkan SPP</a>
        <a href="{{ route('pemilik.verifikasi') }}">Cek Bukti Bayar</a>
    </div>
</div>

<form method="GET" action="{{ route('pemilik.billings.index') }}" class="card" style="margin-bottom: 20px;">
    <div class="form-grid">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama siswa, kode tagihan, atau kuitansi">
        <select name="status" aria-label="Filter status pembayaran">
            <option value="">Semua Status (Lunas / Belum Lunas)</option>
            <option value="belum_lunas" {{ request('status') === 'belum_lunas' ? 'selected' : '' }}>Belum Lunas</option>
            <option value="lunas" {{ request('status') === 'lunas' ? 'selected' : '' }}>Lunas</option>
        </select>
        <select name="process" aria-label="Filter proses pembayaran">
            <option value="">Semua Proses</option>
            <option value="bukti_sedang_diperiksa" {{ request('process') === 'bukti_sedang_diperiksa' ? 'selected' : '' }}>Bukti Sedang Diperiksa</option>
            <option value="bukti_ditolak" {{ request('process') === 'bukti_ditolak' ? 'selected' : '' }}>Bukti Ditolak</option>
            <option value="perlu_pemeriksaan_selisih" {{ request('process') === 'perlu_pemeriksaan_selisih' ? 'selected' : '' }}>Perlu Pemeriksaan Selisih</option>
        </select>
        <select name="program_id" aria-label="Filter program">
            <option value="">Semua Program</option>
            @foreach($programs as $p)
                <option value="{{ $p->id }}" {{ request('program_id') == $p->id ? 'selected' : '' }}>{{ $p->nama_program }}</option>
            @endforeach
        </select>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">Filter</button>
            <a href="{{ route('pemilik.billings.index') }}" class="btn btn-outline">Reset</a>
        </div>
    </div>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode &amp; Jenis</th>
                <th>Siswa &amp; Program</th>
                <th>Periode &amp; Batas Bayar</th>
                <th>Total Tagihan</th>
                <th>Status Pembayaran</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($billings as $b)
            <tr>
                <td>
                    <span class="code-chip">{{ $b->kode_tagihan }}</span>
                    @if($b->receipt_number)
                        <div style="font-size: 11.5px; color: var(--rba-status-success); font-weight: 700; margin-top: 4px;">{{ $b->receipt_number }}</div>
                    @endif
                </td>
                <td>
                    <strong class="text-navy">{{ $b->student->nama_siswa ?? '-' }}</strong>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $b->program->nama_program ?? '-' }}</div>
                </td>
                <td>
                    <span class="code-chip">{{ $b->periode_bulan }}</span>
                    <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 4px;">
                        {{ $b->jatuh_tempo ? 'Batas: ' . $b->jatuh_tempo->translatedFormat('d M Y') : '-' }}
                    </div>
                </td>
                <td class="tabular text-navy" style="font-weight: 800;">Rp {{ number_format($b->total_bayar, 0, ',', '.') }}</td>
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
                    @if(!$b->isLunas() && !$b->isCancelled())
                        @php
                            $billPhone = $b->student->no_wa_ortu ?? ($b->student->wali->no_hp ?? '');
                            $billWa = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $billPhone));
                            $billMsg = "Halo {$b->student->nama_ortu}, pengingat tagihan {$b->kode_tagihan} untuk {$b->student->nama_siswa} ({$b->program->nama_program}, periode {$b->periode_bulan}) sebesar Rp " . number_format($b->total_bayar, 0, ',', '.') . ($b->jatuh_tempo ? ' sebelum ' . $b->jatuh_tempo->translatedFormat('d M Y') : '') . '. Pembayaran dapat dilakukan melalui QRIS Otomatis atau Transfer Bank di Portal Wali RBA.';
                        @endphp
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                            @if($billWa)
                                <a href="https://wa.me/{{ $billWa }}?text={{ urlencode($billMsg) }}" target="_blank" rel="noopener" class="btn btn-success btn-sm">Ingatkan WA</a>
                            @endif
                            <a href="{{ route('pemilik.verifikasi') }}" class="btn btn-soft btn-sm">Verifikasi</a>
                            <details>
                                <summary class="btn btn-danger-soft btn-sm" style="display: inline-flex;">Batalkan</summary>
                                <form method="POST" action="{{ route('pemilik.billings.cancel', $b) }}" style="margin-top: 6px; display: flex; gap: 6px;">
                                    @csrf
                                    <input type="text" name="cancel_reason" placeholder="Alasan pembatalan (wajib)" required style="width: 170px; height: 34px; font-size: 12px;">
                                    <button type="submit" class="btn btn-danger btn-sm">Arsipkan</button>
                                </form>
                            </details>
                        </div>
                    @else
                        <span class="text-muted" style="font-size: 12px;">{{ $b->tanggal_bayar?->format('d/m/Y') ?? '-' }}</span>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="empty-state"><strong>Data tagihan tidak ditemukan</strong>Ubah filter atau terbitkan SPP massal untuk periode baru.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="pagination-wrap">{{ $billings->links() }}</div>
@endsection
