<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Beranda · Rumah Belajar Anakku (RBA)</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=14">
</head>
<body>
@php
    $portalRoute = route('login');
    if (auth()->check()) {
        $portalRoute = auth()->user()->isPemilik() ? route('pemilik.dashboard') : route('wali.dashboard');
    }
@endphp

<header class="public-nav">
    <div class="container public-nav-inner">
        <a href="#beranda" class="public-nav-brand">
            <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" class="rba-logo-nav" width="80" height="52">
        </a>

        <nav class="public-links" aria-label="Menu Utama">
            <a href="#beranda" class="public-link active" data-section="beranda">Beranda</a>
            <a href="#program" class="public-link" data-section="program">Program</a>
            <a href="#tentang" class="public-link" data-section="tentang">Tentang Kami</a>
        </nav>

        <div class="public-nav-actions">
            @auth
                <a href="{{ $portalRoute }}" class="btn btn-primary">{{ auth()->user()->isPemilik() ? 'Masuk Dashboard' : 'Portal Wali' }}</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline">Keluar</button>
                </form>
            @else
                <button type="button" class="btn btn-outline" onclick="openWaModal(this)">Konsultasi WA</button>
                <a href="{{ route('login') }}" class="btn btn-navy">Masuk</a>
            @endauth
        </div>
    </div>
</header>

<main>
    <section id="beranda" class="hero-section">
        <div class="container">
            @if(session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            <div class="hero-grid">
                <div>
                    <h1 class="hero-title">Bimbingan Belajar Terbaik untuk Buah Hati Anda</h1>
                    <p class="hero-desc">
                        Pilih tanggal dan jam belajar sejak awal, lihat biaya lengkap tanpa biaya daftar awal (Rp 0), lalu tunggu persetujuan kursi dari Pemilik sebelum melakukan pembayaran QRIS Midtrans atau transfer bank.
                    </p>
                    <div class="hero-actions">
                        <a href="#program" class="btn btn-amber btn-lg">Pilih Program &amp; Jadwal</a>
                        <button type="button" class="btn btn-outline btn-lg" onclick="openTrialModal(this)">Coba Kelas Gratis</button>
                    </div>
                </div>
                <div class="hero-visual">
                    <img src="{{ asset('images/hero-rba.png') }}" alt="Ilustrasi belajar di Rumah Belajar Anakku" width="480" height="320" fetchpriority="high">
                </div>
            </div>

            <div class="value-grid">
                <div class="value-card">
                    <div class="icon-box" aria-hidden="true">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                    </div>
                    <div>
                        <h2 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading);">Pilih Jadwal Sebelum Bayar</h2>
                        <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Lihat tanggal pertemuan aktual, jam WIB, dan sisa kursi sebelum mengajukan kelas.</p>
                    </div>
                </div>
                <div class="value-card">
                    <div class="icon-box" aria-hidden="true">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    </div>
                    <div>
                        <h2 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading);">Persetujuan Kursi Terjamin</h2>
                        <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Pemilik memastikan kursi tersedia dahulu agar tidak ada tagihan sebelum disetujui.</p>
                    </div>
                </div>
                <div class="value-card">
                    <div class="icon-box" aria-hidden="true">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                    </div>
                    <div>
                        <h2 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading);">Biaya Daftar Rp 0</h2>
                        <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Tarif transparan per bulan atau sesi. Modul opsional hanya ditambahkan bila dipilih wali.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="program" class="public-section">
        <div class="container">
            <div class="section-head-row">
                <div>
                    <h2 class="section-title">Katalog Program, Tarif &amp; Jadwal Dibuka</h2>
                    <p class="section-sub">Pilihan program Anda disimpan otomatis sampai selesai masuk. Semua layanan tanpa biaya pendaftaran awal (Rp 0).</p>
                </div>
                <span class="badge badge-info">{{ $programs->count() }} Layanan Aktif</span>
            </div>

            <div class="steps-strip" data-reveal>
                <div class="steps-strip-item">
                    <span class="steps-strip-num">1</span>
                    <div>
                        <strong class="text-navy" style="font-size: 13px;">Pilih Program</strong>
                        <div style="font-size: 12px; color: var(--rba-text-secondary);">Cek tarif &amp; sesi terbuka.</div>
                    </div>
                </div>
                <div class="steps-strip-item">
                    <span class="steps-strip-num">2</span>
                    <div>
                        <strong class="text-navy" style="font-size: 13px;">Daftar &amp; Data Anak</strong>
                        <div style="font-size: 12px; color: var(--rba-text-secondary);">Buat akun &amp; isi profil anak.</div>
                    </div>
                </div>
                <div class="steps-strip-item">
                    <span class="steps-strip-num">3</span>
                    <div>
                        <strong class="text-navy" style="font-size: 13px;">Ajukan Jadwal</strong>
                        <div style="font-size: 12px; color: var(--rba-text-secondary);">Tunggu konfirmasi kursi.</div>
                    </div>
                </div>
                <div class="steps-strip-item">
                    <span class="steps-strip-num">4</span>
                    <div>
                        <strong class="text-navy" style="font-size: 13px;">Bayar &amp; Mulai</strong>
                        <div style="font-size: 12px; color: var(--rba-text-secondary);">QRIS Otomatis atau Transfer.</div>
                    </div>
                </div>
            </div>

            @if($activePromos->isNotEmpty())
                <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 18px; align-items: center;">
                    <span style="font-size: 12.5px; font-weight: 700; color: var(--rba-text-heading);">Promo Aktif:</span>
                    @foreach($activePromos as $pr)
                        <span class="badge badge-belum_lunas">
                            {{ $pr->kode }} · {{ $pr->tipe === 'persen' ? 'Diskon ' . $pr->nilai . '%' : 'Hemat Rp ' . number_format($pr->nilai, 0, ',', '.') }}
                        </span>
                    @endforeach
                </div>
            @endif

            <div class="filter-bar">
                <div class="filter-pills" role="tablist" aria-label="Filter kategori program">
                    <button type="button" role="tab" aria-selected="true" class="filter-pill-btn active" onclick="setCategory('all', this)">Semua</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill-btn" onclick="setCategory('Reguler', this)">Reguler</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill-btn" onclick="setCategory('Private', this)">Privat</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill-btn" onclick="setCategory('Private Online', this)">Privat Online</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill-btn" onclick="setCategory('Home Visit', this)">Home Visit</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill-btn" onclick="setCategory('Bimba', this)">biMBA</button>
                </div>

                <div class="search-wrap">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="search" id="programSearch" placeholder="Cari program" oninput="applyProgramFilter()" aria-label="Cari program">
                </div>
            </div>

            <div class="program-grid" id="programGrid">
                @foreach($programs as $p)
                @php
                    $jenisLabel = match($p->jenis_program) {
                        'Private' => 'Privat',
                        'Private Online' => 'Privat Online',
                        'Bimba' => 'biMBA',
                        default => $p->jenis_program,
                    };
                @endphp
                <article class="program-card" data-reveal data-reveal-delay="{{ ($loop->index % 3) * 60 }}" data-jenis="{{ $p->jenis_program }}" data-name="{{ strtolower($p->nama_program . ' ' . $p->jenis_program . ' ' . $jenisLabel . ' ' . ($p->deskripsi ?? '')) }}">
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 12px;">
                            <span class="badge {{ $p->jenis_program === 'Bimba' || $p->jenis_program === 'Home Visit' ? 'badge-belum_lunas' : ($p->jenis_program === 'Private Online' ? 'badge-lunas' : 'badge-info') }}">{{ $jenisLabel }}</span>
                            @if($p->studyClasses->isNotEmpty())
                                <span style="font-size: 12px; color: var(--rba-text-muted); font-weight: 600;">{{ $p->studyClasses->count() }} kelas dibuka</span>
                            @endif
                        </div>
                        <h3 style="font-size: 17px; font-weight: 700; color: var(--rba-text-heading); margin-bottom: 6px;">{{ $p->nama_program }}</h3>
                        <p style="font-size: 13px; color: var(--rba-text-muted); line-height: 1.55;">{{ $p->deskripsi }}</p>
                        @if($p->studyClasses->isNotEmpty())
                            <div style="margin-top: 12px; padding: 10px 12px; background: var(--rba-bg-subtle); border-radius: 10px; font-size: 12px; color: var(--rba-text-secondary);">
                                @foreach($p->studyClasses->take(2) as $cls)
                                    <div style="display: flex; justify-content: space-between; gap: 8px; margin-bottom: 4px;">
                                        <span><strong>{{ $cls->nama_kelas }}</strong> ({{ $cls->hari }})</span>
                                        <span class="tabular" style="font-weight: 700; color: {{ $cls->availableSeatsCount() > 0 ? 'var(--rba-status-success)' : 'var(--rba-status-danger)' }};">
                                            {{ $cls->availableSeatsCount() > 0 ? 'Sisa ' . $cls->availableSeatsCount() . '/' . $cls->kuota_maks : 'Penuh' }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div style="padding-top: 14px; border-top: 1px solid var(--rba-border-default); display: flex; flex-direction: column; gap: 12px;">
                        <div class="tabular">
                            <span class="program-price">{{ $p->displayTarifLabel() }}</span>
                            <span class="program-unit">/ {{ str_replace('per_', '', $p->satuan_tarif) }} ({{ $p->jumlah_pertemuan }} sesi)</span>
                        </div>
                        <a href="{{ route('program.select', $p) }}" class="btn {{ $p->butuh_penawaran ? 'btn-outline' : 'btn-primary' }} btn-block">
                            {{ $p->butuh_penawaran ? 'Minta Penawaran' : 'Pilih ' . $jenisLabel }}
                        </a>
                    </div>
                </article>
                @endforeach
            </div>

            <div id="programEmpty" class="card empty-state" style="display: {{ $programs->isEmpty() ? 'block' : 'none' }}; margin-top: 16px;">
                <strong>Program tidak ditemukan</strong>
                Ubah kata kunci pencarian atau pilih kategori Semua.
            </div>

            <div class="schedule-grid">
                <div class="card">
                    <span class="badge badge-belum_lunas" style="margin-bottom: 10px;">Pagi · biMBA</span>
                    <h3 style="font-size: 18px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 6px;">09.30 - 12.00 WIB</h3>
                    <p style="font-size: 13.5px; color: var(--rba-text-secondary);">Acuan hari kerja Senin - Jumat untuk pendampingan baca, tulis, dan hitung usia dini.</p>
                </div>
                <div class="card">
                    <span class="badge badge-info" style="margin-bottom: 10px;">Sore · Sesi 1</span>
                    <h3 style="font-size: 18px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 6px;">16.30 - 18.00 WIB</h3>
                    <p style="font-size: 13.5px; color: var(--rba-text-secondary);">Kelas Reguler (3-5 siswa) dan Privat 1-on-1 untuk jenjang SD, SMP, dan SMA.</p>
                </div>
                <div class="card">
                    <span class="badge badge-aktif" style="margin-bottom: 10px;">Malam · Sesi 2</span>
                    <h3 style="font-size: 18px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 6px;">18.30 - 20.00 WIB</h3>
                    <p style="font-size: 13.5px; color: var(--rba-text-secondary);">Kelas Reguler SMP-SMA serta bimbingan intensif persiapan ujian dan UTBK.</p>
                </div>
            </div>
        </div>
    </section>

    <section id="tentang" class="public-section">
        <div class="container">
            <div class="about-banner">
                <div style="max-width: 640px;">
                    <h2 class="section-title" style="margin-bottom: 10px;">Tentang Rumah Belajar Anakku</h2>
                    <p style="font-size: 14.5px; color: var(--rba-text-primary); line-height: 1.65;">
                        Bimbingan belajar di Perumahan Sawangan Permai, Depok untuk jenjang biMBA, SD, SMP, dan SMA. Orang tua membandingkan jadwal terbuka, memantau persetujuan kursi, dan membayar SPP melalui QRIS Midtrans atau transfer bank dalam satu portal keluarga.
                    </p>
                </div>
                <div class="about-stats tabular">
                    <div class="about-stat-box">
                        <div class="about-stat-num" data-count="{{ $programs->count() }}">{{ $programs->count() }}</div>
                        <div class="about-stat-label">Layanan Aktif</div>
                    </div>
                    <div class="about-stat-box">
                        <div class="about-stat-num" data-count="{{ $openClassesCount }}">{{ $openClassesCount }}</div>
                        <div class="about-stat-label">Kelas Dibuka</div>
                    </div>
                    <div class="about-stat-box">
                        <div class="about-stat-num" data-count="{{ $activeStudentsCount }}">{{ $activeStudentsCount }}</div>
                        <div class="about-stat-label">Siswa Terdaftar</div>
                    </div>
                    <div class="about-stat-box">
                        <div class="about-stat-num">Rp 0</div>
                        <div class="about-stat-label">Biaya Daftar</div>
                    </div>
                </div>
            </div>

            @if($testimonials->isNotEmpty())
                <div style="margin-top: 34px;" data-reveal>
                    <h3 style="font-size: 20px; font-weight: 800; color: var(--rba-text-heading);">Ulasan Wali Murid</h3>
                    <p style="font-size: 13.5px; color: var(--rba-text-muted); margin-top: 4px;">Pengalaman asli orang tua siswa aktif yang ditampilkan setelah peninjauan Pemilik.</p>
                    <div class="testimonial-grid">
                        @foreach($testimonials as $t)
                            <article class="testimonial-card interactive-card">
                                <div>
                                    <div style="color: #D97706; font-size: 14px; letter-spacing: 1px; margin-bottom: 8px;" aria-label="Rating {{ $t->rating }} dari 5">
                                        @for($i = 1; $i <= 5; $i++)
                                            {{ $i <= $t->rating ? '★' : '☆' }}
                                        @endfor
                                    </div>
                                    <p style="font-size: 13.5px; color: var(--rba-text-primary); line-height: 1.6;">"{{ $t->isi }}"</p>
                                </div>
                                <div style="border-top: 1px solid var(--rba-border-default); padding-top: 10px; font-size: 12.5px;">
                                    <strong class="text-navy">{{ $t->user->name ?? 'Wali Murid' }}</strong>
                                    @if($t->student)
                                        <span class="text-muted"> · Wali {{ strtok($t->student->nama_siswa, ' ') }} ({{ $t->student->jenjang }})</span>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </section>
</main>

<footer class="public-footer">
    <div class="container footer-grid">
        <div>
            <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" class="rba-logo-footer" width="80" height="48" style="margin-bottom: 12px;">
            <div class="footer-heading">Rumah Belajar Anakku</div>
            <p class="footer-text">Teman belajar, sahabat tumbuh anak.<br>Perumahan Sawangan Permai, Depok<br>&copy; 2026 Rumah Belajar Anakku</p>
        </div>
        <div>
            <div class="footer-heading">Kontak Resmi RBA</div>
            <p class="footer-text">WhatsApp: 0812-3456-7890<br>Email: halo@rumahbelajaranakku.id</p>
        </div>
        <div>
            <div class="footer-heading">Waktu Operasional</div>
            <p class="footer-text">Senin - Jumat (WIB)<br>biMBA 09.30-12.00 · Sore 16.30-18.00 · Malam 18.30-20.00</p>
        </div>
    </div>
</footer>

<button type="button" class="wa-fab" onclick="openWaModal(this)" aria-label="Konsultasi via WhatsApp">
    <svg width="28" height="28" viewBox="0 0 32 32" fill="currentColor" aria-hidden="true">
        <path d="M16.004 2.667C8.65 2.667 2.67 8.645 2.67 16c0 2.353.615 4.65 1.783 6.673L2.667 29.333l6.827-1.79A13.27 13.27 0 0 0 16.004 29.333c7.352 0 13.33-5.978 13.33-13.333S23.356 2.667 16.004 2.667zm0 24.42c-2.067 0-4.088-.555-5.847-1.604l-.42-.249-4.05 1.062 1.081-3.948-.273-.435A11.035 11.035 0 0 1 4.918 16c0-6.114 4.974-11.087 11.086-11.087 6.113 0 11.086 4.973 11.086 11.087 0 6.113-4.973 11.087-11.086 11.087zm6.08-8.303c-.333-.167-1.972-.973-2.278-1.084-.305-.111-.528-.167-.75.167-.222.333-.861 1.084-1.055 1.306-.195.222-.389.25-.722.083-.333-.167-1.407-.519-2.68-1.654-.99-.884-1.66-1.975-1.854-2.309-.194-.333-.021-.514.146-.68.15-.15.333-.389.5-.583.167-.195.222-.334.333-.556.111-.222.056-.417-.028-.584-.083-.167-.75-1.806-1.028-2.473-.27-.649-.545-.561-.75-.571-.194-.01-.417-.012-.639-.012s-.583.083-.889.417c-.305.333-1.166 1.14-1.166 2.779s1.194 3.223 1.361 3.445c.167.222 2.35 3.588 5.694 5.032.795.344 1.416.549 1.9.703.799.254 1.525.218 2.1.132.641-.096 1.972-.806 2.25-1.584.278-.778.278-1.445.195-1.584-.084-.139-.306-.222-.64-.389z"/>
    </svg>
</button>

<div class="modal-backdrop" id="waModal" role="dialog" aria-modal="true" aria-labelledby="waModalTitle" onclick="if (event.target === this) closePublicModal('waModal')">
    <div class="modal-card">
        <div class="modal-header">
            <div>
                <h3 id="waModalTitle" style="font-size: 19px; font-weight: 700; color: var(--rba-text-heading);">Konsultasi via WhatsApp</h3>
                <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Hubungi RBA untuk tanya jadwal kelas, tarif Home Visit, atau bantuan pendaftaran.</p>
            </div>
            <button type="button" class="modal-close" onclick="closePublicModal('waModal')" aria-label="Tutup modal">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div style="background: var(--rba-status-success-bg); border-radius: 12px; padding: 16px 18px; margin-bottom: 16px;">
            <div style="font-size: 12px; font-weight: 600; color: var(--rba-status-success);">WhatsApp Resmi RBA</div>
            <div style="font-size: 22px; font-weight: 800; color: var(--rba-status-success); margin: 2px 0;">0812-3456-7890</div>
            <div style="font-size: 12px; color: #166534;">Senin - Sabtu, 08.00 - 20.00 WIB</div>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="waTopic">Topik Pertanyaan</label>
            <input type="text" id="waTopic" value="Halo admin RBA, saya ingin menanyakan jadwal kelas dan pendaftaran." oninput="updateWaHref()">
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closePublicModal('waModal')">Tutup</button>
            <a id="waSendLink" href="https://wa.me/6281234567890?text=Halo%20admin%20RBA%2C%20saya%20ingin%20menanyakan%20jadwal%20kelas%20dan%20pendaftaran." target="_blank" rel="noopener" class="btn btn-success" onclick="updateWaHref()">
                <span>Kirim Pesan WA</span>
            </a>
        </div>
    </div>
</div>

<div class="modal-backdrop" id="trialModal" role="dialog" aria-modal="true" aria-labelledby="trialModalTitle" onclick="if (event.target === this) closePublicModal('trialModal')">
    <div class="modal-card wide">
        <div class="modal-header">
            <div>
                <h3 id="trialModalTitle" style="font-size: 19px; font-weight: 700; color: var(--rba-text-heading);">Daftar Kelas Percobaan (1x Pertemuan)</h3>
                <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Biarkan anak mencoba suasana belajar sebelum memilih paket bulanan. Tanpa biaya awal.</p>
            </div>
            <button type="button" class="modal-close" onclick="closePublicModal('trialModal')" aria-label="Tutup form">&times;</button>
        </div>
        <form method="POST" action="{{ route('trial.store') }}">
            @csrf
            <div class="form-grid" style="margin-bottom: 12px;">
                <div><label>Nama Wali *</label><input type="text" name="nama_wali" required placeholder="Nama orang tua"></div>
                <div><label>No. WhatsApp *</label><input type="tel" name="no_wa" required placeholder="0812xxxxxxxx"></div>
                <div><label>Nama Anak *</label><input type="text" name="nama_anak" required placeholder="Nama lengkap anak"></div>
                <div>
                    <label>Jenjang *</label>
                    <select name="jenjang" required>
                        <option value="Bimba">biMBA</option>
                        <option value="SD" selected>SD</option>
                        <option value="SMP">SMP</option>
                        <option value="SMA">SMA</option>
                    </select>
                </div>
                <div>
                    <label>Program Diminati</label>
                    <select name="program_id">
                        <option value="">Bantu Rekomendasikan</option>
                        @foreach($programs as $p)
                            <option value="{{ $p->id }}">{{ $p->nama_program }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label>Preferensi Hari / Sesi</label><input type="text" name="jadwal_pilihan" placeholder="Contoh: Selasa Sore 16.30"></div>
            </div>
            <div class="form-group">
                <label>Catatan (Opsional)</label>
                <input type="text" name="catatan" placeholder="Mata pelajaran yang ingin difokuskan">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closePublicModal('trialModal')">Batal</button>
                <button type="submit" class="btn btn-amber">Kirim Permintaan Trial</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-backdrop" id="termsModal" role="dialog" aria-modal="true" aria-labelledby="termsModalTitle" onclick="if (event.target === this) closePublicModal('termsModal')">
    <div class="modal-card wide">
        <div class="modal-header">
            <div>
                <h3 id="termsModalTitle" style="font-size: 19px; font-weight: 700; color: var(--rba-text-heading);">Ketentuan Layanan RBA (v2.0)</h3>
                <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Aturan pendaftaran, jadwal kelas, reservasi kursi, dan pembayaran.</p>
            </div>
            <button type="button" class="modal-close" onclick="closePublicModal('termsModal')" aria-label="Tutup ketentuan">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div style="font-size: 13.5px; line-height: 1.7; color: var(--rba-text-primary); white-space: pre-line; background: var(--rba-bg-subtle); padding: 16px; border-radius: 12px; border: 1px solid var(--rba-border-default);">{{ $termsText }}</div>
        <div class="modal-footer">
            <button type="button" class="btn btn-primary" onclick="closePublicModal('termsModal')">Mengerti</button>
        </div>
    </div>
</div>

<script>
let activeCategory = 'all';
let publicModalTrigger = null;

function setCategory(jenis, btn) {
    activeCategory = jenis;
    document.querySelectorAll('.filter-pill-btn').forEach(b => {
        b.classList.remove('active');
        b.setAttribute('aria-selected', 'false');
    });
    if (btn) {
        btn.classList.add('active');
        btn.setAttribute('aria-selected', 'true');
    }
    applyProgramFilter();
}

function applyProgramFilter() {
    const query = (document.getElementById('programSearch').value || '').trim().toLowerCase();
    const cards = document.querySelectorAll('#programGrid .program-card');
    let visible = 0;
    cards.forEach(card => {
        const matchCat = activeCategory === 'all' || card.dataset.jenis === activeCategory;
        const matchQuery = !query || (card.dataset.name || '').includes(query);
        const show = matchCat && matchQuery;
        card.style.display = show ? 'flex' : 'none';
        if (show) visible++;
    });
    document.getElementById('programEmpty').style.display = visible === 0 ? 'block' : 'none';
}

function openWaModal(trigger) {
    publicModalTrigger = trigger || document.activeElement;
    updateWaHref();
    document.getElementById('waModal').classList.add('open');
}

function openTrialModal(trigger) {
    publicModalTrigger = trigger || document.activeElement;
    document.getElementById('trialModal').classList.add('open');
}

function openTermsModal(trigger) {
    publicModalTrigger = trigger || document.activeElement;
    document.getElementById('termsModal').classList.add('open');
}

function closePublicModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
    if (publicModalTrigger && typeof publicModalTrigger.focus === 'function') publicModalTrigger.focus();
}

function updateWaHref() {
    const text = encodeURIComponent(document.getElementById('waTopic').value || 'Halo admin RBA');
    document.getElementById('waSendLink').href = 'https://wa.me/6281234567890?text=' + text;
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closePublicModal('waModal');
        closePublicModal('trialModal');
        closePublicModal('termsModal');
    }
});

// One-shot reveal & counter animations on public homepage
(function initPublicMotion() {
    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const reveals = document.querySelectorAll('[data-reveal]');
    const counters = document.querySelectorAll('[data-count]');

    if (prefersReduced || !('IntersectionObserver' in window)) {
        reveals.forEach(el => el.classList.add('is-visible'));
        return;
    }

    const rObs = new IntersectionObserver((entries, obs) => {
        entries.forEach(entry => {
            if (!entry.isIntersecting) return;
            const el = entry.target;
            const delay = parseInt(el.dataset.revealDelay || '0', 10);
            setTimeout(() => el.classList.add('is-visible'), delay);
            obs.unobserve(el);
        });
    }, { threshold: 0.08 });
    reveals.forEach(el => rObs.observe(el));

    const cObs = new IntersectionObserver((entries, obs) => {
        entries.forEach(entry => {
            if (!entry.isIntersecting) return;
            const el = entry.target;
            const target = parseInt(el.dataset.count || '0', 10);
            const start = performance.now();
            const duration = 550;
            function tick(now) {
                const p = Math.min(1, (now - start) / duration);
                el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3))).toLocaleString('id-ID');
                if (p < 1) requestAnimationFrame(tick);
            }
            requestAnimationFrame(tick);
            obs.unobserve(el);
        });
    }, { threshold: 0.3 });
    counters.forEach(el => cObs.observe(el));
})();

const sections = ['beranda', 'program', 'tentang'].map(id => document.getElementById(id)).filter(Boolean);
const navLinks = document.querySelectorAll('.public-link');
if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (!entry.isIntersecting) return;
            navLinks.forEach(link => {
                link.classList.toggle('active', link.dataset.section === entry.target.id);
            });
        });
    }, { rootMargin: '-30% 0px -55% 0px' });
    sections.forEach(sec => observer.observe(sec));
}
</script>
</body>
</html>
