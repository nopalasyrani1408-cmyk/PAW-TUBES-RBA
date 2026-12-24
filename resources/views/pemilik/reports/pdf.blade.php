<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Keuangan Basis Kas - Rumah Belajar Anakku</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', Arial, sans-serif; font-size: 12px; color: #1F2937; padding: 14px; }
        .doc-header { border-bottom: 2.5px solid #2563EB; padding-bottom: 12px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; }
        .brand-row { display: flex; align-items: center; gap: 12px; }
        h2 { margin: 0 0 3px; color: #1E3A8A; font-size: 18px; }
        p { margin: 0; color: #6B7280; font-size: 11.5px; }
        .summary-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 14px; }
        .summary-box { border: 1px solid #DBEAFE; border-radius: 8px; padding: 10px 12px; background: #F8FAFC; }
        .summary-box strong { display: block; font-size: 14px; color: #1E3A8A; margin-top: 3px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #DBEAFE; padding: 7px 9px; text-align: left; }
        th { background: #1E3A8A; color: #FFFFFF; font-size: 11px; }
        tr:nth-child(even) td { background: #F8FAFC; }
        .note-box { margin-top: 14px; padding: 10px 12px; background: #EFF6FF; border: 1px solid #BFDBFE; border-radius: 8px; font-size: 11.5px; color: #1E3A8A; }
    </style>
</head>
<body onload="window.print()">
    <div class="doc-header">
        <div class="brand-row">
            <img src="{{ asset('images/logo-rba.png') }}" alt="Logo RBA" width="70" height="44" style="height: 44px; width: auto;">
            <div>
                <h2>Laporan Keuangan Basis Kas (WIB)</h2>
                <p>Rumah Belajar Anakku (RBA) &bull; Sawangan Permai, Depok &bull; Periode {{ $report['tanggal_mulai'] }} s.d. {{ $report['tanggal_selesai'] }}</p>
            </div>
        </div>
        <div style="text-align: right;"><p>Dicetak: {{ now()->format('d/m/Y H:i') }} WIB</p></div>
    </div>

    <div class="summary-grid">
        <div class="summary-box">
            <span>Pemasukan Bruto (Lunas)</span>
            <strong>Rp {{ number_format($report['pemasukan_bruto'], 0, ',', '.') }}</strong>
        </div>
        <div class="summary-box">
            <span>Pengembalian / Koreksi</span>
            <strong>Rp {{ number_format($report['total_koreksi'], 0, ',', '.') }}</strong>
        </div>
        <div class="summary-box">
            <span>Total Pengeluaran</span>
            <strong>Rp {{ number_format($report['total_pengeluaran'], 0, ',', '.') }}</strong>
        </div>
        <div class="summary-box">
            <span>{{ $report['label_hasil'] }}</span>
            <strong style="color: {{ $report['is_rugi'] ? '#DC2626' : '#15803D' }};">
                {{ $report['is_rugi'] ? '- Rp ' . number_format(abs($report['laba_bersih']), 0, ',', '.') : 'Rp ' . number_format($report['laba_bersih'], 0, ',', '.') }}
            </strong>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>No</th>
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
            @forelse($report['ledger_rows'] as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $row['tanggal'] }}</td>
                <td>{{ $row['referensi'] }}</td>
                <td>{{ $row['jenis'] }}</td>
                <td>{{ $row['kategori'] }}</td>
                <td>{{ $row['program'] }}</td>
                <td>{{ $row['nominal'] >= 0 ? 'Rp ' . number_format($row['nominal'], 0, ',', '.') : '- Rp ' . number_format(abs($row['nominal']), 0, ',', '.') }}</td>
                <td>{{ $row['catatan'] }}</td>
            </tr>
            @empty
            <tr><td colspan="8" style="text-align: center;">Belum ada transaksi kas pada periode terpilih (Rp 0).</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="note-box">
        <strong>Informasi Terpisah (Tidak Dihitung dalam {{ $report['label_hasil'] }} Kas):</strong>
        Tagihan aktif berstatus Belum Lunas saat ini sejumlah {{ $report['count_belum_lunas'] }} tagihan dengan total Rp {{ number_format($report['total_belum_lunas'], 0, ',', '.') }}.
    </div>
</body>
</html>
