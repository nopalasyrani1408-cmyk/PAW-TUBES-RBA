@extends('layouts.app')
@section('title', 'Keuangan · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Laporan Keuangan</h1>
        <p class="page-sub">Status tagihan hanya Lunas atau Belum Lunas. Laba bersih dihitung dari kas masuk Lunas dikurangi koreksi pengembalian dan seluruh pengeluaran tercatat.</p>
    </div>
    <div class="header-actions">
        <a href="{{ route('pemilik.billings.spp.preview') }}" class="btn btn-primary">+ Terbitkan SPP</a>
        <a href="{{ route('pemilik.reports.csv', request()->query()) }}" class="btn btn-navy">Export CSV</a>
        <a href="{{ route('pemilik.reports.pdf', request()->query()) }}" target="_blank" rel="noopener" class="btn btn-outline">Cetak / Simpan PDF</a>
    </div>
</div>

<div style="margin-bottom: 20px;">
    <div class="tab-strip">
        <a href="{{ route('pemilik.reports.index') }}" class="active">Laporan Kas</a>
        <a href="{{ route('pemilik.billings.index') }}">Tagihan</a>
        <a href="{{ route('pemilik.billings.spp.preview') }}">SPP Bulanan</a>
        <a href="{{ route('pemilik.verifikasi') }}">Verifikasi Transfer</a>
    </div>
</div>

<form method="GET" action="{{ route('pemilik.reports.index') }}" class="card" style="margin-bottom: 20px;">
    <div class="form-grid">
        <div><label for="repStart">Tanggal Mulai (WIB)</label><input type="date" id="repStart" name="tanggal_mulai" value="{{ $report['tanggal_mulai'] }}"></div>
        <div><label for="repEnd">Tanggal Selesai (WIB)</label><input type="date" id="repEnd" name="tanggal_selesai" value="{{ $report['tanggal_selesai'] }}"></div>
        <div style="display: flex; align-items: flex-end; gap: 8px; flex-wrap: wrap;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">Tampilkan Periode</button>
            <a href="{{ route('pemilik.reports.index') }}" class="btn btn-outline">Bulan Ini</a>
        </div>
    </div>
</form>

<div class="grid-4">
    <div class="kpi-card">
        <div class="kpi-label">Pemasukan Bruto (Lunas)</div>
        <div class="kpi-value text-navy">Rp {{ number_format($report['pemasukan_bruto'], 0, ',', '.') }}</div>
        <div class="kpi-meta">{{ $report['paid_billings']->count() }} pelunasan pada rentang tanggal</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Pengembalian / Koreksi</div>
        <div class="kpi-value text-amber">Rp {{ number_format($report['total_koreksi'], 0, ',', '.') }}</div>
        <div class="kpi-meta">{{ $report['corrections']->count() }} koreksi pengurang pemasukan</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Total Pengeluaran</div>
        <div class="kpi-value text-red">Rp {{ number_format($report['total_pengeluaran'], 0, ',', '.') }}</div>
        <div class="kpi-meta">Honor tentor, sewa, listrik, modul &amp; QRIS</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">{{ $report['label_hasil'] }}</div>
        <div class="kpi-value {{ $report['is_rugi'] ? 'text-red' : 'text-green' }}">
            {{ $report['is_rugi'] ? '- Rp ' . number_format(abs($report['laba_bersih']), 0, ',', '.') : 'Rp ' . number_format($report['laba_bersih'], 0, ',', '.') }}
        </div>
        <div class="kpi-meta">Pemasukan bruto - koreksi - pengeluaran</div>
    </div>
</div>

<div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 12px; padding: 14px 18px; margin-bottom: 22px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
    <div style="font-size: 13.5px; color: var(--rba-text-heading); font-weight: 600;">
        Informasi Terpisah: Tagihan aktif Belum Lunas saat ini sebesar <strong class="tabular">Rp {{ number_format($report['total_belum_lunas'], 0, ',', '.') }}</strong> ({{ $report['count_belum_lunas'] }} tagihan) dan tidak dihitung dalam {{ $report['label_hasil'] }} kas.
    </div>
    <span class="badge badge-belum_lunas">Hanya Status Lunas / Belum Lunas</span>
</div>

<details class="add-panel" style="margin-bottom: 14px;">
    <summary><span>+ Catat Pengeluaran Kas / Honor Tentor</span></summary>
    <div class="add-panel-body">
        <form method="POST" action="{{ route('pemilik.expenses.store') }}">
            @csrf
            <div class="form-grid">
                <div>
                    <label for="expDate">Tanggal Bayar *</label>
                    <input type="date" id="expDate" name="tanggal_bayar" value="{{ now()->toDateString() }}" required>
                </div>
                <div>
                    <label for="expCat">Kategori *</label>
                    <select id="expCat" name="kategori" required>
                        @foreach($categories as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="expNom">Nominal (Rp, wajib positif) *</label>
                    <input type="number" id="expNom" name="nominal" min="1" required placeholder="Contoh: 1200000">
                </div>
                <div>
                    <label for="expTentor">Nama Tentor (jika Honor)</label>
                    <input type="text" id="expTentor" name="nama_tentor" placeholder="Opsional">
                </div>
            </div>
            <div class="form-group" style="margin-top: 12px;">
                <label for="expUraian">Uraian &amp; Bukti Nota *</label>
                <input type="text" id="expUraian" name="uraian" required placeholder="Contoh: Sewa ruko bulan berjalan atau rekap honor sesi">
            </div>
            <button type="submit" class="btn btn-amber">Simpan Pengeluaran ke Laporan Kas</button>
        </form>
    </div>
</details>

<details class="add-panel" style="margin-bottom: 22px;">
    <summary><span>+ Catat Pengembalian / Koreksi Dana</span></summary>
    <div class="add-panel-body">
        <p style="font-size: 12.5px; color: var(--rba-text-muted); margin-bottom: 12px;">
            Pengembalian dana dicatat sebagai pengurang pemasukan pada tanggal pengembalian (tidak dihitung ganda sebagai biaya).
        </p>
        <form method="POST" action="{{ route('pemilik.corrections.store') }}">
            @csrf
            <div class="form-grid">
                <div>
                    <label for="corDate">Tanggal Pengembalian *</label>
                    <input type="date" id="corDate" name="tanggal_koreksi" value="{{ now()->toDateString() }}" required>
                </div>
                <div>
                    <label for="corNom">Nominal (Rp) *</label>
                    <input type="number" id="corNom" name="nominal" min="1" required placeholder="100000">
                </div>
            </div>
            <div class="form-group" style="margin-top: 12px;">
                <label for="corBill">Tautkan ke Tagihan Asal (Opsional)</label>
                <select id="corBill" name="billing_id">
                    <option value="">-- Umum / Tanpa Tautan Tagihan --</option>
                    @foreach($paidBillingsForRefund as $pb)
                        <option value="{{ $pb->id }}">{{ $pb->kode_tagihan }} · {{ $pb->student->nama_siswa }} (Rp {{ number_format($pb->total_bayar, 0, ',', '.') }})</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="corReason">Alasan Koreksi / Pengembalian *</label>
                <input type="text" id="corReason" name="alasan" required placeholder="Contoh: Pengembalian kelebihan transfer">
            </div>
            <button type="submit" class="btn btn-outline">Catat Pengembalian Dana</button>
        </form>
    </div>
</details>

@if(!empty($tutorHonorSummary))
    <div class="card" style="margin-bottom: 22px;" data-reveal>
        <h2 class="card-title" style="margin-bottom: 12px;">Rekap Honor Tentor Periode Ini</h2>
        <div class="grid-3" style="margin-bottom: 0; gap: 12px;">
            @foreach($tutorHonorSummary as $th)
                <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 12px 14px;">
                    <strong class="text-navy">{{ $th['nama_tentor'] }}</strong>
                    <div class="tabular" style="font-size: 18px; font-weight: 800; color: var(--rba-brand-primary); margin-top: 2px;">Rp {{ number_format($th['total_honor'], 0, ',', '.') }}</div>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $th['total_sesi'] }} sesi &middot; {{ $th['jumlah_transaksi'] }} catatan</div>
                </div>
            @endforeach
        </div>
    </div>
@endif

<div class="card" style="margin-bottom: 24px;">
    <div class="card-header">
        <h2 class="card-title">Daftar Pengeluaran Tercatat ({{ $report['expenses']->count() }})</h2>
        <span class="badge badge-ditolak tabular">Total Rp {{ number_format($report['total_pengeluaran'], 0, ',', '.') }}</span>
    </div>
    @forelse($report['expenses'] as $exp)
        <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 12px 16px; margin-bottom: 10px;">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                <div>
                    <strong class="text-navy">{{ $exp->kategoriLabel() }} &middot; {{ $exp->tanggal_bayar->translatedFormat('d M Y') }}</strong>
                    <div style="font-size: 12.5px; color: var(--rba-text-secondary);">{{ $exp->uraian }} {{ $exp->nama_tentor ? '(Tentor: ' . $exp->nama_tentor . ')' : '' }}</div>
                    @if($exp->alasan_koreksi)
                        <div class="process-note info">Riwayat koreksi: {{ $exp->alasan_koreksi }}</div>
                    @endif
                </div>
                <div style="display: flex; align-items: center; gap: 12px;">
                    <strong class="tabular text-red">Rp {{ number_format($exp->nominal, 0, ',', '.') }}</strong>
                    <details>
                        <summary class="btn btn-outline btn-sm" style="display: inline-flex;">Koreksi</summary>
                        <form method="POST" action="{{ route('pemilik.expenses.update', $exp) }}" style="margin-top: 8px; min-width: 240px; display: flex; flex-direction: column; gap: 6px;">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="tanggal_bayar" value="{{ $exp->tanggal_bayar->toDateString() }}">
                            <input type="hidden" name="kategori" value="{{ $exp->kategori }}">
                            <input type="number" name="nominal" value="{{ $exp->nominal }}" min="1" required style="height: 34px; font-size: 12px;">
                            <input type="text" name="uraian" value="{{ $exp->uraian }}" required style="height: 34px; font-size: 12px;">
                            <input type="text" name="alasan_koreksi" placeholder="Alasan perubahan angka (wajib)" required style="height: 34px; font-size: 12px;">
                            <button type="submit" class="btn btn-primary btn-sm">Simpan Koreksi</button>
                        </form>
                    </details>
                    <details>
                        <summary class="btn btn-danger-soft btn-sm" style="display: inline-flex;">Batalkan</summary>
                        <form method="POST" action="{{ route('pemilik.expenses.cancel', $exp) }}" style="margin-top: 8px; min-width: 220px; display: flex; flex-direction: column; gap: 6px;">
                            @csrf
                            <input type="text" name="cancel_reason" placeholder="Alasan pembatalan (wajib)" required style="height: 34px; font-size: 12px;">
                            <button type="submit" class="btn btn-danger btn-sm">Konfirmasi Batal</button>
                        </form>
                    </details>
                </div>
            </div>
        </div>
    @empty
        <div class="empty-state" style="padding: 20px;">Belum ada pengeluaran pada rentang tanggal ini (Rp 0).</div>
    @endforelse
</div>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Referensi</th>
                <th>Jenis</th>
                <th>Kategori</th>
                <th>Program / Tentor</th>
                <th>Nominal</th>
                <th>Catatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['ledger_rows'] as $row)
            <tr>
                <td class="text-muted">{{ $row['tanggal'] }}</td>
                <td><span class="code-chip">{{ $row['referensi'] }}</span></td>
                <td>
                    <span class="badge {{ $row['nominal'] >= 0 ? 'badge-lunas' : 'badge-ditolak' }}">
                        {{ $row['jenis'] }}
                    </span>
                </td>
                <td>{{ $row['kategori'] }}</td>
                <td class="text-muted">{{ $row['program'] }}</td>
                <td class="tabular" style="font-weight: 800; color: {{ $row['nominal'] >= 0 ? 'var(--rba-status-success)' : 'var(--rba-status-danger)' }};">
                    {{ $row['nominal'] >= 0 ? 'Rp ' . number_format($row['nominal'], 0, ',', '.') : '- Rp ' . number_format(abs($row['nominal']), 0, ',', '.') }}
                </td>
                <td class="text-muted" style="font-size: 12.5px;">{{ $row['catatan'] }}</td>
            </tr>
            @empty
            <tr><td colspan="7" class="empty-state"><strong>Belum ada transaksi kas pada periode ini (Rp 0)</strong></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
