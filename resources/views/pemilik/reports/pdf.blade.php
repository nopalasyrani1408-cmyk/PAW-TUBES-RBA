<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Keuangan SPP - Rumah Belajar Anakku</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        @font-face {
            font-family: 'LatoLocal';
            src: url('{{ asset('fonts/Lato-Regular.ttf') }}') format('truetype');
            font-weight: 400;
        }
        @font-face {
            font-family: 'LatoLocal';
            src: url('{{ asset('fonts/Lato-Bold.ttf') }}') format('truetype');
            font-weight: 700;
        }
        body { font-family: 'Plus Jakarta Sans', 'LatoLocal', sans-serif; font-size: 12px; color: #1F2937; padding: 12px; }
        .doc-header { border-bottom: 2.5px solid #2563EB; padding-bottom: 12px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; }
        .brand-row { display: flex; align-items: center; gap: 12px; }
        h2 { margin: 0 0 3px; color: #1E3A8A; font-size: 18px; }
        p { margin: 0; color: #6B7280; font-size: 11.5px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #DBEAFE; padding: 8px 10px; text-align: left; }
        th { background: #1E3A8A; color: #FFFFFF; font-size: 11px; text-transform: uppercase; }
        tr:nth-child(even) td { background: #F8FAFC; }
        .summary td { background: #EFF6FF !important; font-weight: 800; color: #1E3A8A; }
    </style>
</head>
<body onload="window.print()">
    <div class="doc-header">
        <div class="brand-row">
            <img src="{{ asset('images/logo-rba.png') }}" alt="Logo RBA" style="height: 46px; width: auto;">
            <div>
                <h2>Laporan Pembayaran &amp; Tagihan SPP</h2>
                <p>Bimbingan Belajar Rumah Belajar Anakku (RBA) &bull; Sawangan Permai, Depok</p>
            </div>
        </div>
        <div style="text-align: right;"><p>Dicetak: {{ now()->format('d/m/Y H:i') }} WIB</p></div>
    </div>
    <table>
        <thead>
            <tr><th>No</th><th>Kode</th><th>Nama Siswa</th><th>Program</th><th>Periode</th><th>Total Bayar</th><th>Status</th></tr>
        </thead>
        <tbody>
            @foreach($billings as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $item->kode_tagihan }}</td>
                <td>{{ $item->student->nama_siswa ?? '-' }}</td>
                <td>{{ $item->program->nama_program ?? '-' }}</td>
                <td>{{ $item->periode_bulan }}</td>
                <td>Rp {{ number_format($item->total_bayar, 0, ',', '.') }}</td>
                <td>{{ strtoupper(str_replace('_', ' ', $item->status)) }}</td>
            </tr>
            @endforeach
            <tr class="summary">
                <td colspan="5">Total Pemasukan Terverifikasi (Lunas)</td>
                <td colspan="2">Rp {{ number_format($totalLunas, 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
