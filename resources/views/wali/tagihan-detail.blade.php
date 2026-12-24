@extends('layouts.app')
@section('title', 'Detail Tagihan ' . $billing->kode_tagihan . ' · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Detail Tagihan {{ $billing->kode_tagihan }}</h1>
        <p class="page-sub">Tampilan khusus keluarga. Status pembayaran hanya Lunas atau Belum Lunas; keterangan proses pemeriksaan ditampilkan terpisah.</p>
    </div>
    <a href="{{ route('wali.tagihan') }}" class="btn btn-outline">Kembali ke Tagihan</a>
</div>

<div class="grid-2-1">
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 16px;">
            <span class="code-chip">{{ $billing->kode_tagihan }}</span>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                @if($billing->isCancelled())
                    <span class="badge badge-neutral">Diarsipkan (Dibatalkan)</span>
                @else
                    <span class="badge badge-{{ $billing->status }}">Status Bayar: {{ $billing->paymentStatusLabel() }}</span>
                @endif
                @if($billing->payment_process_status === 'bukti_sedang_diperiksa')
                    <span class="badge badge-info">Proses: Bukti Sedang Diperiksa</span>
                @elseif($billing->payment_process_status === 'bukti_ditolak')
                    <span class="badge badge-ditolak">Proses: Bukti Ditolak</span>
                @endif
            </div>
        </div>

        <div style="display: flex; flex-direction: column; gap: 10px; font-size: 13.5px; margin-bottom: 18px;">
            <div style="display: flex; justify-content: space-between;"><span>Nama Anak</span><strong class="text-navy">{{ $billing->student->nama_siswa }} ({{ $billing->student->jenjang }})</strong></div>
            <div style="display: flex; justify-content: space-between;"><span>Program &amp; Kelas</span><strong class="text-navy">{{ $billing->program->nama_program }} {{ $billing->enrollment?->studyClass ? '· ' . $billing->enrollment->studyClass->nama_kelas : '' }}</strong></div>
            <div style="display: flex; justify-content: space-between;"><span>Periode</span><strong>{{ $billing->periode_bulan }}</strong></div>
            <div style="display: flex; justify-content: space-between;"><span>Tarif Program</span><strong class="tabular">Rp {{ number_format($billing->harga_program, 0, ',', '.') }}</strong></div>
            <div style="display: flex; justify-content: space-between;"><span>Biaya Modul Opsional</span><strong class="tabular">Rp {{ number_format($billing->biaya_modul, 0, ',', '.') }}</strong></div>
            <div style="display: flex; justify-content: space-between;"><span>Potongan / Diskon</span><strong class="tabular">- Rp {{ number_format($billing->diskon, 0, ',', '.') }}</strong></div>
            <div style="border-top: 1px solid var(--rba-border-default); padding-top: 12px; display: flex; justify-content: space-between; align-items: center;">
                <span style="font-weight: 700; color: var(--rba-text-heading);">Total Tagihan</span>
                <strong class="tabular text-blue" style="font-size: 22px;">Rp {{ number_format($billing->total_bayar, 0, ',', '.') }}</strong>
            </div>
        </div>

        @if($billing->payment_process_status === 'bukti_sedang_diperiksa')
            <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 12px; padding: 14px 16px; margin-bottom: 16px;">
                <strong class="text-navy">Bukti sedang diperiksa. Anda tidak perlu membayar lagi.</strong>
                <p style="font-size: 13px; color: var(--rba-text-secondary); margin-top: 4px;">
                    Pemilik sedang mencocokkan rekening tujuan, tanggal, nominal, dan referensi mutasi. Tombol bayar ulang dikunci untuk mencegah pembayaran ganda.
                </p>
                @if($billing->bukti_transfer)
                    <div style="margin-top: 10px;">
                        <a href="{{ route('wali.bukti.show', $billing) }}" target="_blank" class="btn btn-outline btn-sm">Lihat Berkas Bukti Anda</a>
                    </div>
                @endif
            </div>
        @elseif($billing->payment_process_status === 'bukti_ditolak')
            <div class="alert alert-danger" role="alert" style="flex-direction: column; align-items: flex-start; gap: 6px;">
                <strong>Bukti transfer ditolak oleh Pemilik</strong>
                <span>Alasan: {{ $billing->rejection_reason }}</span>
                <a href="{{ route('wali.tagihan.transfer', $billing) }}" class="btn btn-primary btn-sm" style="margin-top: 4px;">Perbaiki Bukti Transfer</a>
            </div>
        @endif

        <div class="header-actions" style="padding-top: 8px; border-top: 1px solid var(--rba-border-default);">
            @if($billing->isLunas())
                <a href="{{ route('wali.tagihan.receipt', $billing) }}" class="btn btn-primary">Unduh / Cetak Kuitansi ({{ $billing->receipt_number }})</a>
                <a href="{{ route('wali.jadwal', ['student_id' => $billing->student_id]) }}" class="btn btn-outline">Lihat Jadwal Kelas</a>
            @elseif(!$billing->isCancelled() && !$billing->isPaymentLocked())
                <a href="{{ route('wali.tagihan.qris', $billing) }}" class="btn btn-amber">Bayar via QRIS Midtrans</a>
                <a href="{{ route('wali.tagihan.transfer', $billing) }}" class="btn btn-outline">Bayar via Transfer Bank</a>
            @endif
        </div>
    </div>

    <div class="card">
        <h2 class="card-title" style="margin-bottom: 12px;">Informasi &amp; Opsi Pendaftaran</h2>
        @if($billing->enrollment && $billing->enrollment->reserved_until && !$billing->isLunas() && !$billing->isCancelled())
            <div style="background: var(--rba-status-warning-bg); border: 1px solid #FCD34D; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 13px;">
                <strong style="color: var(--rba-status-warning);">Batas Reservasi Kursi</strong>
                <div style="margin-top: 2px; font-weight: 700;">{{ $billing->enrollment->reserved_until->translatedFormat('d F Y · H.i') }} WIB</div>
            </div>
        @endif

        <p style="font-size: 13px; color: var(--rba-text-secondary); line-height: 1.6; margin-bottom: 14px;">
            Menutup halaman atau kedaluwarsanya kode QR tidak otomatis membatalkan pendaftaran. Anda dapat kembali membayar melalui menu Tagihan selama batas reservasi masih berlaku.
        </p>

        @if($billing->jenis_tagihan === 'pendaftaran_awal' && !$billing->isLunas() && !$billing->isCancelled() && !$billing->isPaymentLocked())
            <form method="POST" action="{{ route('wali.tagihan.cancel', $billing) }}" onsubmit="return confirm('Batalkan pendaftaran awal ini? Kursi yang ditahan akan dilepaskan dan tagihan awal ditutup.')">
                @csrf
                <input type="hidden" name="reason" value="Wali memilih membatalkan pendaftaran sebelum membayar.">
                <button type="submit" class="btn btn-danger-soft btn-block">Batalkan Pendaftaran &amp; Lepas Kursi</button>
            </form>
        @endif
    </div>
</div>
@endsection
