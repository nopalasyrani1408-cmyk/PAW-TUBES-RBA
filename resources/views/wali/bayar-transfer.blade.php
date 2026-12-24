@extends('layouts.app')
@section('title', 'Transfer Bank & Unggah Bukti · Rumah Belajar Anakku (RBA)')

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
            <a href="{{ route('wali.tagihan.qris', $billing) }}" role="tab" aria-selected="false">QRIS Otomatis</a>
            <a href="{{ route('wali.tagihan.transfer', $billing) }}" class="active" role="tab" aria-selected="true">Transfer Bank</a>
        </div>

        <h1 class="card-title" style="font-size: 20px; margin-bottom: 6px;">Transfer Bank &amp; Unggah Bukti</h1>
        <p style="font-size: 13.5px; color: var(--rba-text-secondary); margin-bottom: 16px;">
            Pilih rekening resmi RBA yang aktif, salin nomor rekening, transfer tepat sesuai nominal, lalu unggah 1 berkas JPG, PNG, atau PDF maksimal 5 MB.
        </p>

        @if($billing->payment_process_status === 'bukti_ditolak' && $billing->rejection_reason)
            <div class="alert alert-danger" role="alert">
                <span><strong>Bukti sebelumnya ditolak:</strong> {{ $billing->rejection_reason }}. Silakan unggah bukti pengganti yang jelas.</span>
            </div>
        @endif

        @if($billing->payment_process_status === 'bukti_sedang_diperiksa')
            <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 12px; padding: 16px; margin-bottom: 16px;">
                <strong class="text-navy">Bukti sedang diperiksa. Anda tidak perlu membayar lagi.</strong>
                <p style="font-size: 13px; color: var(--rba-text-secondary); margin-top: 4px;">
                    Pemilik akan mencocokkan bukti dengan mutasi rekening. Anda akan menerima email kuitansi begitu pembayaran terkonfirmasi Lunas.
                </p>
                <div style="margin-top: 10px;">
                    <a href="{{ route('wali.tagihan.show', $billing) }}" class="btn btn-primary btn-sm">Lihat Detail Tagihan</a>
                </div>
            </div>
        @else
            <div style="margin-bottom: 18px;">
                <div style="font-size: 13px; font-weight: 700; color: var(--rba-text-heading); margin-bottom: 8px;">Rekening Aktif RBA</div>
                @foreach($bankAccounts as $idx => $acc)
                    <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 12px 16px; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <div>
                            <div style="font-size: 14px; font-weight: 800; color: var(--rba-text-heading);">{{ $acc['bank'] }} &middot; <span class="tabular">{{ $acc['number'] }}</span></div>
                            <div style="font-size: 12.5px; color: var(--rba-text-muted);">a.n. {{ $acc['holder'] }}</div>
                        </div>
                        <button type="button" class="btn btn-outline btn-sm" onclick="copyRek('{{ $acc['number'] }}', this)">Salin Nomor</button>
                    </div>
                @endforeach
            </div>

            <form method="POST" action="{{ route('wali.tagihan.upload', $billing) }}" enctype="multipart/form-data">
                @csrf
                <div class="form-group">
                    <label for="bankAccountSelect">Rekening Tujuan Transfer *</label>
                    <select id="bankAccountSelect" name="bank_account_label" required>
                        @foreach($bankAccounts as $acc)
                            <option value="{{ $acc['bank'] }} {{ $acc['number'] }} ({{ $acc['holder'] }})">{{ $acc['bank'] }} · {{ $acc['number'] }} ({{ $acc['holder'] }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="proofFile">Unggah Bukti Transfer (JPG, PNG, atau PDF · Maks. 5 MB) *</label>
                    <input type="file" id="proofFile" name="bukti_transfer" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" required onchange="previewProof(this)">
                    <div class="helper-text">Berkas disimpan di penyimpanan privat RBA dan tidak dilampirkan di email.</div>
                </div>

                <div id="proofPreviewWrap" style="display: none; background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 14px; margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <strong id="proofFileName" style="font-size: 13px; color: var(--rba-text-heading);"></strong>
                        <button type="button" class="btn btn-outline btn-sm" onclick="clearProof()">Ganti Berkas</button>
                    </div>
                    <img id="proofImgPreview" alt="Pratinjau bukti transfer" style="max-height: 220px; border-radius: 8px; display: none;">
                    <div id="proofPdfNote" style="font-size: 12.5px; color: var(--rba-text-secondary); display: none;">Berkas PDF siap dikirim untuk diperiksa Pemilik.</div>
                </div>

                <div class="header-actions">
                    <button type="submit" class="btn btn-primary btn-lg">
                        {{ $billing->payment_process_status === 'bukti_ditolak' ? 'Kirim Bukti Pengganti' : 'Kirim Bukti Transfer' }}
                    </button>
                    <a href="{{ route('wali.tagihan') }}" class="btn btn-outline">Nanti</a>
                </div>
            </form>
        @endif
    </div>

    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
            <h2 class="card-title">Rincian Tagihan</h2>
            <span class="badge badge-belum_lunas">Belum Lunas</span>
        </div>
        <div style="display: flex; flex-direction: column; gap: 10px; font-size: 13px;">
            <div style="display: flex; justify-content: space-between;"><span>Kode Tagihan</span><strong class="code-chip">{{ $billing->kode_tagihan }}</strong></div>
            <div style="display: flex; justify-content: space-between;"><span>Anak</span><strong class="text-navy">{{ $billing->student->nama_siswa }}</strong></div>
            <div style="display: flex; justify-content: space-between;"><span>Program</span><strong>{{ $billing->program->nama_program }}</strong></div>
            <div style="display: flex; justify-content: space-between;"><span>Periode</span><strong>{{ $billing->periode_bulan }}</strong></div>
            <div style="background: var(--rba-bg-banner); border-radius: 10px; padding: 12px 14px; display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                <span style="font-weight: 700; color: var(--rba-text-heading);">Nominal Transfer</span>
                <strong class="tabular text-blue" style="font-size: 19px;">Rp {{ number_format($billing->total_bayar, 0, ',', '.') }}</strong>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function copyRek(num, btn) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(num);
    }
    const orig = btn.textContent;
    btn.textContent = 'Tersalin';
    setTimeout(() => { btn.textContent = orig; }, 1600);
}

function previewProof(input) {
    const wrap = document.getElementById('proofPreviewWrap');
    const nameEl = document.getElementById('proofFileName');
    const imgEl = document.getElementById('proofImgPreview');
    const pdfEl = document.getElementById('proofPdfNote');

    if (!input.files || !input.files[0]) {
        wrap.style.display = 'none';
        return;
    }

    const file = input.files[0];
    nameEl.textContent = file.name + ' (' + (file.size / 1024 / 1024).toFixed(2) + ' MB)';
    wrap.style.display = 'block';

    if (file.type.startsWith('image/')) {
        const reader = new FileReader();
        reader.onload = e => {
            imgEl.src = e.target.result;
            imgEl.style.display = 'block';
            pdfEl.style.display = 'none';
        };
        reader.readAsDataURL(file);
    } else {
        imgEl.style.display = 'none';
        pdfEl.style.display = 'block';
    }
}

function clearProof() {
    const input = document.getElementById('proofFile');
    input.value = '';
    document.getElementById('proofPreviewWrap').style.display = 'none';
    input.focus();
}
</script>
@endpush
