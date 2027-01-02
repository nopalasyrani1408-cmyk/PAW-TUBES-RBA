@extends('layouts.app')
@section('title', 'Verifikasi Transfer · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Verifikasi Transfer</h1>
        <p class="page-sub">Cocokkan rekening tujuan, tanggal, nominal, dan referensi mutasi sebelum memilih Konfirmasi Lunas. Penolakan bukti wajib menyertakan alasan.</p>
    </div>
    <span class="badge badge-info">{{ $billings->count() }} tagihan</span>
</div>

<div style="margin-bottom: 20px;">
    <div class="tab-strip">
        <a href="{{ route('pemilik.reports.index') }}">Laporan Kas</a>
        <a href="{{ route('pemilik.billings.index') }}">Tagihan</a>
        <a href="{{ route('pemilik.billings.spp.preview') }}">SPP Bulanan</a>
        <a href="{{ route('pemilik.verifikasi') }}" class="active">Verifikasi Transfer</a>
    </div>
</div>

@if($reviewAttempts->isNotEmpty())
    <div class="alert alert-danger" role="alert" style="flex-direction: column; align-items: flex-start; gap: 6px;">
        <strong>{{ $reviewAttempts->count() }} Kasus Transaksi Perlu Pemeriksaan Selisih / Dana Ganda:</strong>
        @foreach($reviewAttempts as $ra)
            <div>
                <span class="code-chip">{{ $ra->order_id }}</span>
                {{ $ra->billing->student->nama_siswa ?? '-' }} ({{ $ra->billing->kode_tagihan ?? '-' }}) &middot; Rp {{ number_format($ra->amount, 0, ',', '.') }}
            </div>
        @endforeach
    </div>
@endif

<form method="GET" action="{{ route('pemilik.verifikasi') }}" class="card" style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
    <a href="{{ route('pemilik.verifikasi', ['view' => 'queue']) }}" class="btn {{ ($viewMode ?? 'queue') === 'queue' && !request('status') && !request('process') ? 'btn-navy' : 'btn-outline' }} btn-sm">Antrean Periksa ({{ $queueCount ?? 0 }})</a>
    <a href="{{ route('pemilik.verifikasi', ['view' => 'all']) }}" class="btn {{ ($viewMode ?? 'queue') === 'all' && !request('status') && !request('process') ? 'btn-navy' : 'btn-outline' }} btn-sm">Semua &amp; Riwayat</a>
    <select name="status" style="max-width: 220px;" aria-label="Filter status bayar">
        <option value="">Semua Status (Lunas / Belum Lunas)</option>
        <option value="belum_lunas" {{ request('status') === 'belum_lunas' ? 'selected' : '' }}>Belum Lunas</option>
        <option value="lunas" {{ request('status') === 'lunas' ? 'selected' : '' }}>Lunas</option>
    </select>
    <select name="process" style="max-width: 240px;" aria-label="Filter proses verifikasi">
        <option value="">Semua Proses</option>
        <option value="bukti_sedang_diperiksa" {{ request('process') === 'bukti_sedang_diperiksa' ? 'selected' : '' }}>Bukti Sedang Diperiksa</option>
        <option value="bukti_ditolak" {{ request('process') === 'bukti_ditolak' ? 'selected' : '' }}>Bukti Ditolak</option>
        <option value="perlu_pemeriksaan_selisih" {{ request('process') === 'perlu_pemeriksaan_selisih' ? 'selected' : '' }}>Perlu Pemeriksaan Selisih</option>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    <a href="{{ route('pemilik.verifikasi') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode Tagihan</th>
                <th>Siswa &amp; Program</th>
                <th>Total</th>
                <th>Bukti Privat</th>
                <th>Status Bayar &amp; Proses</th>
                <th>Cocokkan Mutasi &amp; Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($billings as $b)
            <tr>
                <td>
                    <span class="code-chip">{{ $b->kode_tagihan }}</span>
                    <div style="font-size: 11.5px; color: var(--rba-text-muted); margin-top: 4px;">{{ $b->periode_bulan }}</div>
                </td>
                <td>
                    <strong class="text-navy">{{ $b->student->nama_siswa ?? '-' }}</strong>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $b->program->nama_program ?? '-' }}</div>
                </td>
                <td class="tabular" style="font-weight: 800;">Rp {{ number_format($b->total_bayar, 0, ',', '.') }}</td>
                <td>
                    @if($b->bukti_transfer)
                        <a href="{{ route('pemilik.bukti.show', $b) }}" target="_blank" class="btn btn-soft btn-sm">Lihat Bukti Privat</a>
                    @else
                        <span class="text-muted" style="font-size: 12px;">Belum ada bukti</span>
                    @endif
                </td>
                <td>
                    <span class="badge badge-{{ $b->status }}">{{ $b->paymentStatusLabel() }}</span>
                    @if($b->processNoteLabel())
                        <div class="process-note {{ $b->payment_process_status === 'bukti_ditolak' ? 'danger' : 'info' }}">{{ $b->processNoteLabel() }}</div>
                    @endif
                </td>
                <td>
                    @if(!$b->isLunas())
                        @php
                            $pendingAttempt = $b->paymentAttempts->where('method', 'transfer_bank')->where('status', 'pending')->first();
                        @endphp
                        @if($b->payment_process_status === 'bukti_sedang_diperiksa')
                            <form method="POST" action="{{ route('pemilik.verifikasi.proses', $b) }}" style="display: flex; flex-direction: column; gap: 6px; min-width: 240px;">
                                @csrf
                                <input type="hidden" name="mode" value="proof">
                                <input type="hidden" name="locked_version" value="{{ $b->locked_version ?? 1 }}">
                                @if($pendingAttempt)
                                    <input type="hidden" name="payment_attempt_id" value="{{ $pendingAttempt->id }}">
                                @endif
                                <input type="text" name="bank_mutation_ref" placeholder="Ref mutasi bank (mis. TR-BCA-001)" style="height: 34px; font-size: 12px;">
                                <input type="text" name="catatan" placeholder="Catatan / alasan penolakan (wajib jika tolak)" style="height: 34px; font-size: 12px;">
                                <div style="display: flex; gap: 6px;">
                                    <button type="submit" name="aksi" value="terima" class="btn btn-success btn-sm" style="flex: 1;">Konfirmasi Lunas</button>
                                    <button type="submit" name="aksi" value="tolak" class="btn btn-danger-soft btn-sm">Tolak Bukti</button>
                                </div>
                            </form>
                        @else
                            <details>
                                <summary class="btn btn-outline btn-sm" style="display: inline-flex;">Catat Mutasi Manual</summary>
                                <form method="POST" action="{{ route('pemilik.verifikasi.proses', $b) }}" style="margin-top: 6px; display: flex; flex-direction: column; gap: 6px; min-width: 230px;">
                                    @csrf
                                    <input type="hidden" name="mode" value="manual">
                                    <input type="hidden" name="locked_version" value="{{ $b->locked_version ?? 1 }}">
                                    <input type="text" name="bank_mutation_ref" placeholder="Ref mutasi bank (wajib)" required style="height: 34px; font-size: 12px;">
                                    <input type="text" name="catatan" placeholder="Catatan verifikasi" style="height: 34px; font-size: 12px;">
                                    <button type="submit" name="aksi" value="terima" class="btn btn-success btn-sm">Konfirmasi Lunas Manual</button>
                                </form>
                            </details>
                        @endif
                    @else
                        <div class="text-green" style="font-size: 12.5px; font-weight: 700;">Lunas{{ $b->receipt_number ? ' (' . $b->receipt_number . ')' : '' }}</div>
                        <div style="font-size: 11.5px; color: var(--rba-text-muted);">{{ $b->bank_mutation_ref ?: ($b->payment_method === 'qris_midtrans' ? 'QRIS Midtrans' : ($b->payment_method === 'transfer_bank' ? 'Transfer Bank' : 'Terverifikasi')) }}</div>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="empty-state"><strong>{{ ($viewMode ?? 'queue') === 'queue' ? 'Tidak ada bukti transfer yang sedang menunggu pemeriksaan' : 'Tidak ada tagihan pada filter ini' }}</strong>@if(($viewMode ?? 'queue') === 'queue') <div style="margin-top: 8px;"><a href="{{ route('pemilik.verifikasi', ['view' => 'all']) }}" class="btn btn-outline btn-sm">Lihat Semua &amp; Riwayat</a></div> @endif</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
