@extends('layouts.app')
@section('title', 'Ringkasan · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Ringkasan · {{ now()->translatedFormat('F Y') }}</h1>
        <p class="page-sub">Prioritaskan pengajuan kelas, bukti transfer, minat kelas, dan arus kas bersih bulan berjalan (WIB).</p>
    </div>
    <div class="header-actions">
        <a href="{{ route('pemilik.students.index') }}#bantu-daftar" class="btn btn-amber">+ Daftarkan Siswa</a>
        <a href="{{ route('pemilik.billings.spp.preview') }}" class="btn btn-navy">Terbitkan SPP</a>
    </div>
</div>

<div class="grid-4">
    <a href="#antrean-aksi" class="kpi-card" style="display: block;">
        <div class="kpi-label">Perlu Ditangani</div>
        <div class="kpi-value text-red">{{ $actionQueue->count() }} Aksi</div>
        <div class="kpi-meta">{{ $menungguVerifikasi }} bukti transfer menunggu mutasi</div>
    </a>
    <a href="{{ route('pemilik.students.index') }}" class="kpi-card" style="display: block;">
        <div class="kpi-label">Profil Siswa Aktif</div>
        <div class="kpi-value text-navy">{{ $totalSiswaAktif }} Profil</div>
        <div class="kpi-meta">{{ $totalSiswaDiKelasAktif ?? 0 }} di kelas aktif &middot; Sisa {{ $totalSisaKuota }} kursi siap dibuka{{ ($emptyOpenClassesCount ?? 0) > 0 ? ' (' . $emptyOpenClassesCount . ' kelas kosong)' : '' }}</div>
    </a>
    <a href="{{ route('pemilik.billings.index', ['status' => 'belum_lunas']) }}" class="kpi-card" style="display: block;">
        <div class="kpi-label">Tagihan Belum Lunas</div>
        <div class="kpi-value text-amber">Rp {{ number_format($totalBelumLunas, 0, ',', '.') }}</div>
        <div class="kpi-meta">{{ $jumlahTagihanBelumLunas }} tagihan aktif (bukan laba kas)</div>
    </a>
    <a href="{{ route('pemilik.reports.index') }}" class="kpi-card" style="display: block;">
        <div class="kpi-label">{{ $finance['label_hasil'] }} ({{ now()->translatedFormat('M Y') }})</div>
        <div class="kpi-value {{ $finance['is_rugi'] ? 'text-red' : 'text-green' }}">
            {{ $finance['is_rugi'] ? '- Rp ' . number_format(abs($finance['laba_bersih']), 0, ',', '.') : 'Rp ' . number_format($finance['laba_bersih'], 0, ',', '.') }}
        </div>
        <div class="kpi-meta">Masuk Rp {{ number_format($finance['pemasukan_bruto'], 0, ',', '.') }} &middot; Keluar Rp {{ number_format($finance['total_pengeluaran'] + $finance['total_koreksi'], 0, ',', '.') }}</div>
    </a>
</div>

{{-- Kartu Minat Kelas: Paling Diminati vs Kurang Diminati (Revisi #10, FR-14) --}}
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="flex-wrap: wrap;">
        <div>
            <h2 class="card-title" style="font-size: 18px;">Minat Kelas · Paling Diminati vs Kurang Diminati</h2>
            <p style="font-size: 12.5px; color: var(--rba-text-muted); margin-top: 2px;">
                Menghitung anak unik berdasarkan {{ $demandMode === 'lunas' ? 'pelunasan pertama di kelas final (tidak menghitung perpanjangan SPP)' : 'kelas pilihan awal (tidak termasuk draf, duplikat, pembatalan, atau perpanjangan rutin)' }}.
            </p>
        </div>
        <div class="tab-strip" role="tablist" aria-label="Mode perhitungan Minat Kelas">
            <a href="{{ route('pemilik.dashboard', ['demand_mode' => 'pengajuan', 'periode' => $demandPeriode]) }}"
               class="{{ $demandMode === 'pengajuan' ? 'active' : '' }}" role="tab" aria-selected="{{ $demandMode === 'pengajuan' ? 'true' : 'false' }}">
                Semua Pendaftar
            </a>
            <a href="{{ route('pemilik.dashboard', ['demand_mode' => 'lunas', 'periode' => $demandPeriode]) }}"
               class="{{ $demandMode === 'lunas' ? 'active' : '' }}" role="tab" aria-selected="{{ $demandMode === 'lunas' ? 'true' : 'false' }}">
                Sudah Lunas
            </a>
        </div>
    </div>

    @if($demand['state'] === 'empty')
        <div class="empty-state" style="padding: 24px 12px;">
            <strong>Belum ada pengajuan</strong>
            Data perbandingan kelas paling diminati dan kurang diminati akan muncul setelah ada pengajuan masuk.
        </div>
    @elseif($demand['state'] === 'single')
        <div class="demand-box top" style="margin-bottom: 14px;">
            <span class="badge badge-info" style="margin-bottom: 6px;">1 Kelas Dibuka</span>
            <div style="font-size: 16px; font-weight: 800; color: var(--rba-text-heading);">
                {{ $demand['top'][0]['class']->nama_kelas }} · {{ $demand['top'][0]['count'] }} {{ $demandMode === 'lunas' ? 'Pendaftar Lunas' : 'Peminat Unik' }}
            </div>
            <p style="font-size: 12.5px; color: var(--rba-text-secondary); margin-top: 4px;">{{ $demand['message'] }}</p>
        </div>
    @else
        @if($demand['state'] === 'all_tied')
            <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 12px; padding: 12px 16px; margin-bottom: 14px; font-size: 13px; color: var(--rba-text-heading);">
                <strong>Hasil Seri ({{ count($demand['top']) }} kelas):</strong> {{ $demand['message'] }}
            </div>
        @else
            <div class="demand-highlight-grid">
                <div class="demand-box top">
                    <span class="badge badge-lunas" style="margin-bottom: 8px;">
                        {{ !empty($demand['is_top_tied']) ? 'Seri Teratas (' . count($demand['top']) . ' Kelas)' : 'Paling Diminati · Peringkat #1' }}
                    </span>
                    @foreach($demand['top'] as $topItem)
                        <div style="font-size: 16px; font-weight: 800; color: var(--rba-text-heading);">
                            {{ $topItem['class']->nama_kelas }} · {{ $topItem['count'] }} {{ $demandMode === 'lunas' ? 'Pendaftar Lunas' : 'Peminat Unik' }}
                        </div>
                        <div style="font-size: 12.5px; color: var(--rba-text-secondary); margin-top: 3px;">
                            Kursi terisi {{ $topItem['active_seats'] }} dari {{ $topItem['kuota_maks'] }}. Tinjau kebutuhan membuka rombongan tambahan.
                        </div>
                    @endforeach
                </div>

                @if(!empty($demand['bottom']))
                    <div class="demand-box low">
                        <span class="badge badge-belum_lunas" style="margin-bottom: 8px;">
                            {{ !empty($demand['is_bottom_tied']) ? 'Seri Terendah (' . count($demand['bottom']) . ' Kelas)' : 'Minat Terendah · Perlu Evaluasi' }}
                        </span>
                        @foreach($demand['bottom'] as $lowItem)
                            <div style="font-size: 16px; font-weight: 800; color: var(--rba-text-heading);">
                                {{ $lowItem['class']->nama_kelas }} · {{ $lowItem['count'] }} {{ $demandMode === 'lunas' ? 'Pendaftar Lunas' : 'Peminat Unik' }}
                            </div>
                            <div style="font-size: 12.5px; color: var(--rba-text-secondary); margin-top: 3px;">
                                Kursi terisi {{ $lowItem['active_seats'] }} dari {{ $lowItem['kuota_maks'] }} ({{ $lowItem['class']->jadwal_sesi }}). Tinjau ulang jam sesi atau penawaran.
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <div>
            @foreach($demand['rows'] as $row)
                @php
                    $pct = $demand['max_count'] > 0 ? max(3, round(($row['count'] / $demand['max_count']) * 100)) : 3;
                    $isZero = $row['count'] === 0;
                @endphp
                <div class="demand-bar-row">
                    <a href="{{ route('pemilik.enrollments.index', ['search' => $row['class']->nama_kelas]) }}" style="font-weight: 700; color: var(--rba-text-heading);">
                        {{ $row['class']->nama_kelas }}
                    </a>
                    <div class="progress-bg" style="margin-top: 0;">
                        <div class="progress-fill {{ $isZero ? 'warn' : '' }}" style="width: {{ $isZero ? 3 : $pct }}%;"></div>
                    </div>
                    <strong class="tabular text-navy">{{ $row['count'] }} {{ $demandMode === 'lunas' ? 'lunas' : 'peminat' }}</strong>
                    <span class="tabular text-muted">{{ $row['active_seats'] }}/{{ $row['kuota_maks'] }} kursi</span>
                </div>
            @endforeach
        </div>
    @endif
</div>

{{-- Grafik Tren Keuangan & Pertumbuhan Siswa (6 Bulan) --}}
@php
    $maxCash = max(1, collect($monthlyTrend)->max(fn ($r) => max($r['pemasukan'], $r['pengeluaran'])));
    $chartW = 640;
    $chartH = 190;
    $padL = 16;
    $padB = 28;
    $usableH = $chartH - $padB - 18;
    $slotW = ($chartW - ($padL * 2)) / max(1, count($monthlyTrend));
@endphp
<div class="card" style="margin-bottom: 24px;" data-reveal>
    <div class="card-header" style="flex-wrap: wrap;">
        <div>
            <h2 class="card-title" style="font-size: 18px;">Tren Keuangan &amp; Pertumbuhan Siswa (6 Bulan)</h2>
            <p style="font-size: 12.5px; color: var(--rba-text-muted); margin-top: 2px;">Perbandingan pemasukan bersih, pengeluaran, siswa baru, dan siswa berhenti per bulan.</p>
        </div>
        <div class="chart-legend" style="margin-top: 0;">
            <span><span class="chart-legend-dot" style="background: #16A34A;"></span>Pemasukan</span>
            <span><span class="chart-legend-dot" style="background: #DC2626;"></span>Pengeluaran</span>
        </div>
    </div>

    <div class="svg-chart-wrap">
        <svg viewBox="0 0 {{ $chartW }} {{ $chartH }}" role="img" aria-label="Grafik tren pemasukan dan pengeluaran 6 bulan terakhir">
            <line x1="{{ $padL }}" y1="{{ $chartH - $padB }}" x2="{{ $chartW - $padL }}" y2="{{ $chartH - $padB }}" stroke="#CBD5E1" stroke-width="1"/>
            @foreach($monthlyTrend as $idx => $mt)
                @php
                    $gx = $padL + ($idx * $slotW);
                    $barW = min(24, ($slotW - 22) / 2);
                    $inH = max(4, (int) round(($mt['pemasukan'] / $maxCash) * $usableH));
                    $outH = max(4, (int) round(($mt['pengeluaran'] / $maxCash) * $usableH));
                    $baseY = $chartH - $padB;
                    $cx = $gx + ($slotW / 2);
                @endphp
                <g>
                    <rect class="chart-bar" x="{{ $cx - $barW - 2 }}" y="{{ $baseY - $inH }}" width="{{ $barW }}" height="{{ $inH }}" rx="4" fill="#16A34A">
                        <title>{{ $mt['label'] }} · Pemasukan: Rp {{ number_format($mt['pemasukan'], 0, ',', '.') }}</title>
                    </rect>
                    <rect class="chart-bar" x="{{ $cx + 2 }}" y="{{ $baseY - $outH }}" width="{{ $barW }}" height="{{ $outH }}" rx="4" fill="#DC2626">
                        <title>{{ $mt['label'] }} · Pengeluaran: Rp {{ number_format($mt['pengeluaran'], 0, ',', '.') }}</title>
                    </rect>
                    <text x="{{ $cx }}" y="{{ $chartH - 8 }}" text-anchor="middle" font-size="11" fill="#475569" font-weight="600">{{ $mt['label'] }}</text>
                </g>
            @endforeach
        </svg>
    </div>

    <div class="grid-3" style="margin-top: 14px; margin-bottom: 0; gap: 10px;">
        @foreach(array_slice($monthlyTrend, -3) as $mt)
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; padding: 10px 12px; font-size: 12px;">
                <strong class="text-navy">{{ $mt['label'] }}</strong>
                <div style="margin-top: 3px; color: var(--rba-text-secondary);">
                    Laba: <strong class="tabular {{ $mt['laba_bersih'] < 0 ? 'text-red' : 'text-green' }}">Rp {{ number_format($mt['laba_bersih'], 0, ',', '.') }}</strong>
                </div>
                <div style="color: var(--rba-text-muted);">Siswa baru: {{ $mt['siswa_baru'] }} &middot; Berhenti: {{ $mt['siswa_berhenti'] }}</div>
            </div>
        @endforeach
    </div>
</div>

<div class="card" id="antrean-aksi">
    <div class="card-header">
        <div>
            <h2 class="card-title">Perlu Ditangani Sekarang (Urut Prioritas &amp; Paling Lama Menunggu)</h2>
            <p style="font-size: 12.5px; color: var(--rba-text-muted); margin-top: 2px;">Menampilkan kasus selisih dana, sesi tanpa tentor, bukti transfer, pengajuan kelas, dan permintaan ganti jadwal.</p>
        </div>
        <span class="badge badge-info">{{ $actionQueue->count() }} antrean</span>
    </div>

    @forelse($actionQueue as $item)
        <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 12px 16px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <span class="badge {{ $item['badge_class'] }}">{{ $item['badge'] }}</span>
                <div>
                    <strong class="text-navy" style="font-size: 13.5px;">{{ $item['title'] }}</strong>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $item['meta'] }}</div>
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 12px;">
                <span style="font-size: 12px; color: var(--rba-text-muted);">{{ $item['waiting_since'] ? $item['waiting_since']->diffForHumans() : '-' }}</span>
                <a href="{{ $item['url'] }}" class="btn btn-outline btn-sm">{{ $item['cta'] }}</a>
            </div>
        </div>
    @empty
        <div class="empty-state" style="padding: 24px 12px;">
            <strong>Semua antrean operasional tertangani</strong>
            Tidak ada bukti transfer, pengajuan kelas, atau kasus selisih dana yang menunggu keputusan saat ini.
        </div>
    @endforelse
</div>
@endsection
