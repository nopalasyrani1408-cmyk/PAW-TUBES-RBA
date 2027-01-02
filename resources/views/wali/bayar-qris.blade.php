@extends('layouts.app')
@section('title', 'Pembayaran QRIS Midtrans · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="stepper" aria-label="Tahapan Pembayaran">
    <span class="step-pill done">1. Data Anak</span>
    <span class="step-pill done">2. Pilih Jadwal</span>
    <span class="step-pill done">3. Persetujuan</span>
    <span class="step-pill active">4. Pembayaran</span>
    <span class="step-pill">5. Selesai</span>
</div>

<div class="grid-2-1">
    <div class="card">
        <div class="tab-strip" style="margin-bottom: 18px;" role="tablist" aria-label="Metode Pembayaran">
            <a href="{{ route('wali.tagihan.qris', $billing) }}" class="active" role="tab" aria-selected="true">QRIS Otomatis</a>
            <a href="{{ route('wali.tagihan.transfer', $billing) }}" role="tab" aria-selected="false">Transfer Bank</a>
        </div>

        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 14px;">
            <h1 class="card-title" style="font-size: 20px;">Pindai QRIS Midtrans</h1>
            <span class="code-chip">Order ID: {{ $attempt->order_id }}</span>
        </div>

        <div class="grid-2" style="margin-bottom: 16px;">
            <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 10px; padding: 12px 14px;">
                <div style="font-size: 12px; color: var(--rba-text-secondary);">Batas Waktu Kode QR</div>
                <div class="tabular" style="font-size: 15px; font-weight: 800; color: var(--rba-brand-primary); margin-top: 2px;">
                    {{ $attempt->expires_at ? $attempt->expires_at->translatedFormat('d M Y · H.i') . ' WIB' : '-' }}
                </div>
            </div>
            <div style="background: var(--rba-status-warning-bg); border: 1px solid #FCD34D; border-radius: 10px; padding: 12px 14px;">
                <div style="font-size: 12px; color: var(--rba-status-warning);">Tempat disimpan sampai</div>
                <div class="tabular" style="font-size: 15px; font-weight: 800; color: var(--rba-status-warning); margin-top: 2px;">
                    {{ $billing->enrollment?->reserved_until ? $billing->enrollment->reserved_until->translatedFormat('d M Y · H.i') . ' WIB' : ($billing->jatuh_tempo ? $billing->jatuh_tempo->translatedFormat('d M Y') : '-') }}
                </div>
            </div>
        </div>

        @if(in_array($attempt->status, ['failed', 'uncertain'], true))
            <div class="alert alert-danger" role="alert" style="flex-direction: column; align-items: flex-start; gap: 8px; margin-bottom: 18px;">
                <strong>{{ $attempt->status === 'uncertain' ? 'Pembayaran belum bisa dipastikan' : 'Kode QR belum bisa dibuat' }}</strong>
                <span>Pilih Periksa Status untuk melihat informasi terbaru. Jika saldo sudah terpotong, jangan bayar lagi. Hubungi RBA jika status belum berubah.</span>
            </div>
            <div class="header-actions">
                <form method="POST" action="{{ route('wali.tagihan.qris.check', $billing) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline">Periksa Status</button>
                </form>
                <form method="POST" action="{{ route('wali.tagihan.qris.new', $billing) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">Coba Buat QRIS Lagi</button>
                </form>
                <a href="{{ route('wali.tagihan.transfer', $billing) }}" class="btn btn-amber">Pilih Transfer Bank</a>
            </div>
        @else
        <div class="qris-box" style="margin-bottom: 18px;">
            <div class="qris-frame" id="qrisFrame">
                @if($attempt->qris_url)
                    <img src="{{ $attempt->qris_url }}" alt="Kode QRIS Midtrans" width="200" height="200">
                @elseif(!empty($qrSvg))
                    {!! $qrSvg !!}
                @endif
            </div>
            <div>
                <span class="badge {{ $attempt->status === 'expired' ? 'badge-ditolak' : 'badge-belum_lunas' }}" style="margin-bottom: 8px;">
                    {{ $attempt->status === 'expired' ? 'Kode QR Kedaluwarsa' : ($isSandboxMode ? 'Uji coba · Menunggu pembayaran' : 'Menunggu Pembayaran') }}
                </span>
                <div class="tabular text-navy" style="font-size: 26px; font-weight: 800; margin-bottom: 10px;">
                    Rp {{ number_format($billing->total_bayar, 0, ',', '.') }}
                </div>
                <ol style="font-size: 13px; color: var(--rba-text-secondary); line-height: 1.65; padding-left: 18px;">
                    <li>Buka aplikasi m-Banking atau e-Wallet (GoPay, OVO, Dana, ShopeePay).</li>
                    <li>Pindai kode QRIS di samping dan pastikan nama merchant Rumah Belajar Anakku.</li>
                    <li>Pembayaran terverifikasi otomatis oleh Midtrans. Tidak perlu mengunggah bukti.</li>
                </ol>
            </div>
        </div>

        <div class="header-actions">
            <form method="POST" action="{{ route('wali.tagihan.qris.check', $billing) }}">
                @csrf
                <button type="submit" class="btn btn-amber">Periksa Status Pembayaran</button>
            </form>

            @if($attempt->status === 'expired' || ($attempt->expires_at && $attempt->expires_at->isPast()))
                <form method="POST" action="{{ route('wali.tagihan.qris.new', $billing) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">Buat QR Baru</button>
                </form>
            @endif

            <button type="button" class="btn btn-outline" onclick="downloadQrisCode()">Unduh QRIS</button>

            @if($isSandboxMode && $attempt->isActiveQris())
                <form method="POST" action="{{ route('wali.tagihan.qris.simulate', $billing) }}">
                    @csrf
                    <button type="submit" class="btn btn-success">Coba Bayar Tanpa Uang Asli</button>
                </form>
            @endif
        </div>

        @if(!empty($isMidtransSandboxKey))
            <div style="margin-top: 14px; background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 10px; padding: 12px 14px; font-size: 12.5px; color: var(--rba-text-heading); line-height: 1.55;">
                <strong>Ini simulasi pembayaran. Jangan gunakan uang asli.</strong>
                Uji pembayaran menggunakan
                <a href="https://simulator.sandbox.midtrans.com/v2/qris/index" target="_blank" rel="noopener" style="color: var(--rba-brand-primary); font-weight: 700; text-decoration: underline;">Simulasi QRIS Midtrans</a>,
                lalu klik tombol <strong>Periksa Status Pembayaran</strong> di atas setelah selesai membayar.
            </div>
        @endif
        @endif
    </div>

    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
            <h2 class="card-title">Rincian Tagihan</h2>
            <span class="badge badge-belum_lunas">Belum Lunas</span>
        </div>

        <div style="display: flex; flex-direction: column; gap: 10px; font-size: 13px; margin-bottom: 16px;">
            <div style="display: flex; justify-content: space-between;"><span>Nomor Tagihan</span><strong class="code-chip">{{ $billing->kode_tagihan }}</strong></div>
            <div style="display: flex; justify-content: space-between;"><span>Anak</span><strong class="text-navy">{{ $billing->student->nama_siswa }}</strong></div>
            <div style="display: flex; justify-content: space-between;"><span>Kelas &amp; Program</span><strong class="text-navy">{{ $billing->enrollment?->studyClass?->nama_kelas ?? $billing->program->nama_program }}</strong></div>
            @php
                $qrisPeriode = $billing->periode_bulan;
                if ($billing->periode_bulan && preg_match('/^\d{4}-\d{2}$/', $billing->periode_bulan)) {
                    $qrisPeriode = \Carbon\Carbon::createFromFormat('Y-m', $billing->periode_bulan)->translatedFormat('F Y');
                }
            @endphp
            <div style="display: flex; justify-content: space-between;"><span>Periode</span><strong>{{ $qrisPeriode }}</strong></div>
            <div style="background: var(--rba-bg-banner); border-radius: 10px; padding: 12px 14px; display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                <span style="font-weight: 700; color: var(--rba-text-heading);">Total Tagihan</span>
                <strong class="tabular text-blue" style="font-size: 19px;">Rp {{ number_format($billing->total_bayar, 0, ',', '.') }}</strong>
            </div>
        </div>

        <p style="font-size: 12.5px; color: var(--rba-text-muted); line-height: 1.55; margin-bottom: 14px;">
            @if($billing->jenis_tagihan === 'pendaftaran_awal')
                Menutup halaman atau kedaluwarsanya kode QR tidak otomatis membatalkan pendaftaran. Gunakan tombol di bawah bila ingin melepas kursi.
            @else
                Menutup halaman atau kedaluwarsanya kode QR tidak membatalkan tagihan. Anda dapat membuat kode QR baru kapan saja sebelum jatuh tempo.
            @endif
        </p>

        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('wali.tagihan') }}" class="btn btn-outline btn-sm" style="flex: 1;">Nanti</a>
            @if($billing->jenis_tagihan === 'pendaftaran_awal')
                <form method="POST" action="{{ route('wali.tagihan.cancel', $billing) }}" style="flex: 1;" onsubmit="return confirm('Batalkan pendaftaran ini? Tempat anak bisa diambil siswa lain dan tagihan awal akan dibatalkan.')">
                    @csrf
                    <button type="submit" class="btn btn-danger-soft btn-sm btn-block">Batalkan Pendaftaran</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function downloadQrisCode() {
    const frame = document.getElementById('qrisFrame');
    if (!frame) return;
    const img = frame.querySelector('img');
    if (img && img.src) {
        const a = document.createElement('a');
        a.href = img.src;
        a.download = 'qris-{{ $billing->kode_tagihan }}.png';
        a.target = '_blank';
        a.click();
        return;
    }
    const svg = frame.querySelector('svg');
    if (!svg) return;
    const blob = new Blob([svg.outerHTML], { type: 'image/svg+xml;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'qris-{{ $billing->kode_tagihan }}.svg';
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
</script>
@endpush
