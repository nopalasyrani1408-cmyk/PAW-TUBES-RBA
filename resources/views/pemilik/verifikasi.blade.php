@extends('layouts.app')

@section('content')
<div class="welcome-banner">
    <div>
        <h1 class="page-title">Verifikasi Pembayaran SPP</h1>
        <p class="page-sub" style="color: var(--rba-text-primary);">Periksa foto bukti transfer dari Wali Murid, lalu setujui (Lunas) atau tolak dengan catatan.</p>
    </div>
    <span class="badge badge-info">{{ $billings->count() }} tagihan ditampilkan</span>
</div>

<form method="GET" action="{{ route('pemilik.verifikasi') }}" class="card" style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
    <select name="status" style="max-width: 260px;" aria-label="Filter status tagihan">
        <option value="">Semua Status Tagihan</option>
        <option value="menunggu_verifikasi" {{ request('status') == 'menunggu_verifikasi' ? 'selected' : '' }}>Menunggu Verifikasi</option>
        <option value="belum_lunas" {{ request('status') == 'belum_lunas' ? 'selected' : '' }}>Belum Lunas</option>
        <option value="lunas" {{ request('status') == 'lunas' ? 'selected' : '' }}>Lunas</option>
        <option value="ditolak" {{ request('status') == 'ditolak' ? 'selected' : '' }}>Ditolak</option>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    <a href="{{ route('pemilik.verifikasi') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode Invoice</th>
                <th>Siswa &amp; Program</th>
                <th>Periode</th>
                <th>Total</th>
                <th>Bukti Transfer</th>
                <th>Status</th>
                <th>Aksi Verifikasi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($billings as $b)
            <tr>
                <td><span class="code-chip">{{ $b->kode_tagihan }}</span></td>
                <td>
                    <div style="font-weight: 600;">{{ $b->student->nama_siswa ?? '-' }}</div>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $b->program->nama_program ?? '-' }}</div>
                </td>
                <td>{{ $b->periode_bulan }}</td>
                <td class="tabular" style="font-weight: 700;">Rp {{ number_format($b->total_bayar, 0, ',', '.') }}</td>
                <td>
                    @if($b->bukti_transfer)
                        <a href="{{ asset('storage/' . $b->bukti_transfer) }}" target="_blank" class="btn btn-soft btn-sm">Lihat Foto Bukti</a>
                    @else
                        <span class="text-muted" style="font-size: 12.5px;">Belum diunggah</span>
                    @endif
                </td>
                <td><span class="badge badge-{{ $b->status }}">{{ ucwords(str_replace('_', ' ', $b->status)) }}</span></td>
                <td>
                    @if($b->status !== 'lunas')
                        <form method="POST" action="{{ route('pemilik.verifikasi.proses', $b) }}" style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                            @csrf
                            <input type="text" name="catatan" placeholder="Catatan pemilik" style="width: 145px; height: 34px; font-size: 12.5px;">
                            <button type="submit" name="aksi" value="terima" class="btn btn-success btn-sm">Terima</button>
                            <button type="submit" name="aksi" value="tolak" class="btn btn-danger-soft btn-sm">Tolak</button>
                        </form>
                    @else
                        <span class="text-green" style="font-size: 12.5px; font-weight: 700;">Lunas ({{ $b->tanggal_bayar?->format('d/m/Y') }})</span>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="empty-state"><strong>Tidak ada tagihan pada filter ini</strong>Ubah status filter untuk melihat transaksi lainnya.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
