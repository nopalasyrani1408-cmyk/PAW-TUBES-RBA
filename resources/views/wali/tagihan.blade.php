@extends('layouts.app')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Tagihan SPP &amp; Bukti Pembayaran</h1>
        <p class="page-sub">Unggah foto bukti pembayaran agar segera diverifikasi oleh Pemilik RBA.</p>
    </div>
    <span class="badge badge-info">{{ $billings->count() }} tagihan</span>
</div>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode Invoice</th>
                <th>Nama Anak</th>
                <th>Program &amp; Periode</th>
                <th>Total Bayar</th>
                <th>Status</th>
                <th>Unggah Bukti (JPG/PNG)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($billings as $b)
            <tr>
                <td><span class="code-chip">{{ $b->kode_tagihan }}</span></td>
                <td style="font-weight: 600;">{{ $b->student->nama_siswa ?? '-' }}</td>
                <td>
                    {{ $b->program->nama_program ?? '-' }}
                    <span class="code-chip" style="margin-left: 4px;">{{ $b->periode_bulan }}</span>
                </td>
                <td class="tabular" style="font-weight: 700;">Rp {{ number_format($b->total_bayar, 0, ',', '.') }}</td>
                <td>
                    <span class="badge badge-{{ $b->status }}">{{ ucwords(str_replace('_', ' ', $b->status)) }}</span>
                    @if($b->catatan)
                        <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 4px;">{{ $b->catatan }}</div>
                    @endif
                </td>
                <td>
                    @if(in_array($b->status, ['belum_lunas', 'menunggak', 'ditolak']))
                        <form method="POST" action="{{ route('wali.tagihan.upload', $b) }}" enctype="multipart/form-data" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            @csrf
                            <input type="file" name="bukti_transfer" accept="image/*" required style="max-width: 210px;">
                            <button type="submit" class="btn btn-primary btn-sm">Kirim Bukti</button>
                        </form>
                    @elseif($b->bukti_transfer)
                        <a href="{{ asset('storage/' . $b->bukti_transfer) }}" target="_blank" class="btn btn-outline btn-sm">Lihat Bukti</a>
                    @else
                        <span class="text-muted">-</span>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="empty-state"><strong>Tidak ada tagihan SPP</strong>Belum ada tagihan yang perlu dibayar untuk anak Anda.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
