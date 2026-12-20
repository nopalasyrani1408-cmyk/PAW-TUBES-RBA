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
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=9">
</head>
<body>
@php
    $portalRoute = route('login');
    if (auth()->check()) {
        $portalRoute = match(auth()->user()->role) {
            'pemilik' => route('pemilik.dashboard'),
            'wali' => route('wali.dashboard'),
            default => route('beranda'),
        };
    }
    $daftarRoute = route('login');
    if (auth()->check()) {
        $daftarRoute = auth()->user()->isWali()
            ? route('wali.daftar')
            : route('pemilik.enrollments.index');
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
                <a href="{{ $portalRoute }}" class="btn btn-primary">&larr; Kembali ke Portal</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline">Keluar</button>
                </form>
            @else
                <button type="button" class="btn btn-outline" onclick="openWaModal()">Konsultasi WA</button>
                <a href="{{ route('login') }}" class="btn btn-navy">Masuk</a>
            @endauth
        </div>
    </div>
</header>

<main>
    <section id="beranda" class="hero-section">
        <div class="container">
            <div class="hero-grid">
                <div>
                    <h1 class="hero-title">Bimbingan Belajar Terbaik untuk Buah Hati Anda</h1>
                    <p class="hero-desc">
                        Bangun rasa percaya diri dan semangat belajar anak bersama tutor yang peduli. Pendampingan jenjang biMBA, SD, SMP, dan SMA tanpa biaya pendaftaran awal dengan sistem SPP transparan.
                    </p>
                    <div class="hero-actions">
                        <a href="{{ $daftarRoute }}" class="btn btn-amber btn-lg">Daftar Sekarang &rarr;</a>
                        <a href="#program" class="btn btn-outline btn-lg">Lihat Program</a>
                    </div>
                </div>
                <div class="hero-visual">
                    <img src="{{ asset('images/hero-rba.png') }}" alt="Ilustrasi belajar di Rumah Belajar Anakku" width="480" height="320" fetchpriority="high">
                </div>
            </div>

            <div class="value-grid">
                <div class="value-card">
                    <div class="icon-box">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    </div>
                    <div>
                        <h3 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading);">Tutor Berpengalaman</h3>
                        <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Pendamping sabar dan ahli di bidangnya.</p>
                    </div>
                </div>
                <div class="value-card">
                    <div class="icon-box">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                    </div>
                    <div>
                        <h3 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading);">Kurikulum Terpadu</h3>
                        <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Selaras sekolah, sesuai kebutuhan belajar anak.</p>
                    </div>
                </div>
                <div class="value-card">
                    <div class="icon-box">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                    </div>
                    <div>
                        <h3 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading);">Harga Terjangkau</h3>
                        <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Belajar berkualitas tanpa biaya pendaftaran awal.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="program" class="public-section">
        <div class="container">
            <div class="section-head-row">
                <div>
                    <h2 class="section-title">Program &amp; Tarif Layanan</h2>
                    <p class="section-sub">Pembayaran bulanan transparan. Pilih kategori atau cari program sesuai jenjang buah hati Anda.</p>
                </div>
            </div>

            <div class="filter-bar">
                <div class="filter-pills" role="tablist" aria-label="Filter kategori program">
                    <button type="button" role="tab" aria-selected="true" class="filter-pill-btn active" onclick="setCategory('all', this)">Semua</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill-btn" onclick="setCategory('Reguler', this)">Reguler</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill-btn" onclick="setCategory('Private', this)">Private</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill-btn" onclick="setCategory('Private Online', this)">Private Online</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill-btn" onclick="setCategory('Home Visit', this)">Home Visit</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill-btn" onclick="setCategory('Bimba', this)">biMBA</button>
                </div>

                <div class="search-wrap">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="search" id="programSearch" placeholder="Cari nama program..." oninput="applyProgramFilter()" aria-label="Cari program">
                </div>
            </div>

            <div class="program-grid" id="programGrid">
                @foreach($programs as $p)
                <article class="program-card" data-jenis="{{ $p->jenis_program }}" data-name="{{ strtolower($p->nama_program . ' ' . $p->jenis_program . ' ' . ($p->deskripsi ?? '')) }}">
                    <div>
                        <span class="badge {{ $p->jenis_program === 'Bimba' ? 'badge-belum_lunas' : 'badge-info' }}" style="margin-bottom: 12px;">{{ $p->jenis_program }}</span>
                        <h3 style="font-size: 17px; font-weight: 700; color: var(--rba-text-heading); margin-bottom: 6px;">{{ $p->nama_program }}</h3>
                        <p style="font-size: 13px; color: var(--rba-text-muted); line-height: 1.55;">{{ $p->deskripsi ?: 'Pendampingan belajar terstruktur 8 pertemuan per bulan.' }}</p>
                    </div>
                    <div style="padding-top: 14px; border-top: 1px solid var(--rba-border-default); display: flex; flex-direction: column; gap: 12px;">
                        <div class="tabular">
                            <span class="program-price">Rp {{ number_format($p->tarif, 0, ',', '.') }}</span>
                            <span class="program-unit">/ {{ str_replace('per_', '', $p->satuan_tarif) }}</span>
                        </div>
                        <a href="{{ $daftarRoute }}" class="btn btn-primary btn-block">Pilih Program</a>
                    </div>
                </article>
                @endforeach
            </div>

            <div id="programEmpty" class="card empty-state" style="display: {{ $programs->isEmpty() ? 'block' : 'none' }}; margin-top: 16px;">
                <strong>Program tidak ditemukan</strong>
                Coba ubah kata kunci pencarian atau pilih kategori Semua.
            </div>

            <div class="schedule-grid">
                <div class="card">
                    <span class="badge badge-belum_lunas" style="margin-bottom: 10px;">Sesi Pagi</span>
                    <h3 style="font-size: 18px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 6px;">09.30 - 12.00 WIB</h3>
                    <p style="font-size: 13.5px; color: var(--rba-text-secondary);">Program biMBA (baca, tulis, hitung usia dini) bersama Bu Zul setiap Senin, Rabu, dan Jumat.</p>
                </div>
                <div class="card">
                    <span class="badge badge-info" style="margin-bottom: 10px;">Sore · Sesi 1</span>
                    <h3 style="font-size: 18px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 6px;">16.30 - 18.00 WIB</h3>
                    <p style="font-size: 13.5px; color: var(--rba-text-secondary);">Kelas Reguler (3-5 siswa) dan Private 1-on-1 untuk jenjang SD, SMP, dan SMA.</p>
                </div>
                <div class="card">
                    <span class="badge badge-aktif" style="margin-bottom: 10px;">Malam · Sesi 2</span>
                    <h3 style="font-size: 18px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 6px;">18.30 - 20.00 WIB</h3>
                    <p style="font-size: 13.5px; color: var(--rba-text-secondary);">Kelas Reguler SMP-SMA serta bimbingan intensif persiapan ujian sekolah dan UTBK PTN.</p>
                </div>
            </div>
        </div>
    </section>

    <section id="tentang" class="public-section">
        <div class="container">
            <div class="about-banner">
                <div style="max-width: 660px;">
                    <h2 class="section-title" style="margin-bottom: 10px;">Tentang Rumah Belajar Anakku</h2>
                    <p style="font-size: 14.5px; color: var(--rba-text-primary); line-height: 1.65;">
                        Berdiri sejak 2015 di Perumahan Sawangan Permai, Depok untuk mendampingi anak usia dini (biMBA), SD, SMP, hingga SMA dalam kelas kecil maksimal 5 siswa bersama 19 tentor ramah dan berpengalaman.
                    </p>
                </div>
                <div class="about-stats tabular">
                    <div class="about-stat-box">
                        <div class="about-stat-num">11+ Thn</div>
                        <div class="about-stat-label">Sejak 2015</div>
                    </div>
                    <div class="about-stat-box">
                        <div class="about-stat-num">69+</div>
                        <div class="about-stat-label">Siswa Aktif</div>
                    </div>
                    <div class="about-stat-box">
                        <div class="about-stat-num">19</div>
                        <div class="about-stat-label">Tentor Ahli</div>
                    </div>
                    <div class="about-stat-box">
                        <div class="about-stat-num">Rp 0</div>
                        <div class="about-stat-label">Biaya Daftar</div>
                    </div>
                </div>
            </div>

            <div class="team-grid">
                <div class="team-card">
                    <div class="team-avatar" style="background: #DBEAFE; color: #1E3A8A;">PH</div>
                    <h3 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading);">Pak Hendra</h3>
                    <div style="font-size: 12.5px; font-weight: 600; color: var(--rba-brand-primary); margin: 2px 0 6px;">Pemilik &amp; Tentor SMP</div>
                    <p style="font-size: 12.5px; color: var(--rba-text-muted);">Matematika &amp; IPA · 10+ tahun mendampingi siswa Depok.</p>
                </div>
                <div class="team-card">
                    <div class="team-avatar" style="background: #FEF3C7; color: #B45309;">BZ</div>
                    <h3 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading);">Bu Zul</h3>
                    <div style="font-size: 12.5px; font-weight: 600; color: var(--rba-brand-primary); margin: 2px 0 6px;">Koordinator biMBA</div>
                    <p style="font-size: 12.5px; color: var(--rba-text-muted);">Calistung usia dini dengan pendekatan bermain yang ceria.</p>
                </div>
                <div class="team-card">
                    <div class="team-avatar" style="background: #DCFCE7; color: #15803D;">DP</div>
                    <h3 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading);">Kak Dimas Pratama</h3>
                    <div style="font-size: 12.5px; font-weight: 600; color: var(--rba-brand-primary); margin: 2px 0 6px;">Tentor SMA &amp; UTBK</div>
                    <p style="font-size: 12.5px; color: var(--rba-text-muted);">Matematika, Fisika, dan persiapan masuk PTN favorit.</p>
                </div>
                <div class="team-card">
                    <div class="team-avatar" style="background: #FFEDD5; color: #C2410C;">BL</div>
                    <h3 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading);">Bu Linda</h3>
                    <div style="font-size: 12.5px; font-weight: 600; color: var(--rba-brand-primary); margin: 2px 0 6px;">Tentor Reguler SD-SMP</div>
                    <p style="font-size: 12.5px; color: var(--rba-text-muted);">Pendampingan tugas sekolah dan pemantapan materi dasar.</p>
                </div>
            </div>

            <div class="testimonial-banner">
                <div>
                    <h3 style="font-size: 24px; font-weight: 800; color: var(--rba-text-heading); line-height: 1.25;">Apa Kata Orang Tua?</h3>
                </div>
                <div>
                    <p style="font-size: 14.5px; font-weight: 500; color: var(--rba-text-heading); line-height: 1.6; margin-bottom: 8px;">
                        "Anak saya kini lebih percaya diri dan semangat belajar. Tutornya sabar, materinya mudah dipahami, dan tagihan SPP mudah dipantau lewat portal."
                    </p>
                    <div style="font-size: 12.5px; color: var(--rba-text-muted);">Ibu Ratna Sari · Orang tua siswa SMPN 10 Depok</div>
                </div>
                <div>
                    <div style="display: flex; gap: 4px; color: #F59E0B; margin-bottom: 6px;" aria-label="Rating 5 dari 5">
                        @for($i = 0; $i < 5; $i++)
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                        @endfor
                    </div>
                    <div style="font-size: 13px; font-weight: 700; color: var(--rba-text-heading);">Dipercaya orang tua,</div>
                    <div style="font-size: 12.5px; color: var(--rba-text-muted);">disukai anak-anak.</div>
                </div>
            </div>
        </div>
    </section>
</main>

<footer class="public-footer">
    <div class="container footer-grid">
        <div>
            <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" class="rba-logo-footer" style="margin-bottom: 12px;">
            <div class="footer-heading">Rumah Belajar Anakku</div>
            <p class="footer-text">Teman belajar, sahabat tumbuh anak.<br>Perumahan Sawangan Permai, Depok<br>&copy; 2026 Rumah Belajar Anakku</p>
        </div>
        <div>
            <div class="footer-heading">Yuk, ngobrol tentang kebutuhan si kecil</div>
            <p class="footer-text">WhatsApp: 0812-3456-7890<br>Email: halo@rumahbelajaranakku.id</p>
        </div>
        <div>
            <div class="footer-heading">Waktu Belajar</div>
            <p class="footer-text">Senin - Sabtu, 08.00 - 20.00 WIB<br>Belajar bersama, tumbuh bahagia.</p>
        </div>
    </div>
</footer>

<button type="button" class="wa-fab" onclick="openWaModal()" aria-label="Konsultasi via WhatsApp">
    <svg width="28" height="28" viewBox="0 0 32 32" fill="currentColor" aria-hidden="true">
        <path d="M16.004 2.667C8.65 2.667 2.67 8.645 2.67 16c0 2.353.615 4.65 1.783 6.673L2.667 29.333l6.827-1.79A13.27 13.27 0 0 0 16.004 29.333c7.352 0 13.33-5.978 13.33-13.333S23.356 2.667 16.004 2.667zm0 24.42c-2.067 0-4.088-.555-5.847-1.604l-.42-.249-4.05 1.062 1.081-3.948-.273-.435A11.035 11.035 0 0 1 4.918 16c0-6.114 4.974-11.087 11.086-11.087 6.113 0 11.086 4.973 11.086 11.087 0 6.113-4.973 11.087-11.086 11.087zm6.08-8.303c-.333-.167-1.972-.973-2.278-1.084-.305-.111-.528-.167-.75.167-.222.333-.861 1.084-1.055 1.306-.195.222-.389.25-.722.083-.333-.167-1.407-.519-2.68-1.654-.99-.884-1.66-1.975-1.854-2.309-.194-.333-.021-.514.146-.68.15-.15.333-.389.5-.583.167-.195.222-.334.333-.556.111-.222.056-.417-.028-.584-.083-.167-.75-1.806-1.028-2.473-.27-.649-.545-.561-.75-.571-.194-.01-.417-.012-.639-.012s-.583.083-.889.417c-.305.333-1.166 1.14-1.166 2.779s1.194 3.223 1.361 3.445c.167.222 2.35 3.588 5.694 5.032.795.344 1.416.549 1.9.703.799.254 1.525.218 2.1.132.641-.096 1.972-.806 2.25-1.584.278-.778.278-1.445.195-1.584-.084-.139-.306-.222-.64-.389z"/>
    </svg>
</button>

<div class="modal-backdrop" id="waModal" role="dialog" aria-modal="true" aria-labelledby="waModalTitle" onclick="if (event.target === this) closeWaModal()">
    <div class="modal-card">
        <div class="modal-header">
            <div>
                <h3 id="waModalTitle" style="font-size: 19px; font-weight: 700; color: var(--rba-text-heading);">Konsultasi via WhatsApp</h3>
                <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Hubungi admin RBA untuk tanya jadwal kelas, tarif, atau uji coba.</p>
            </div>
            <button type="button" class="modal-close" onclick="closeWaModal()" aria-label="Tutup modal">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div style="background: var(--rba-status-success-bg); border-radius: 12px; padding: 16px 18px; margin-bottom: 16px;">
            <div style="font-size: 12px; font-weight: 600; color: var(--rba-status-success);">WhatsApp Admin RBA</div>
            <div style="font-size: 22px; font-weight: 800; color: var(--rba-status-success); margin: 2px 0;">0812-3456-7890</div>
            <div style="font-size: 12px; color: #166534;">Senin - Sabtu, 08.00 - 20.00 WIB</div>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="waTopic">Topik Pertanyaan</label>
            <input type="text" id="waTopic" value="Halo admin RBA, saya ingin menanyakan jadwal kelas dan pendaftaran." oninput="updateWaHref()">
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeWaModal()">Tutup</button>
            <a id="waSendLink" href="https://wa.me/6281234567890?text=Halo%20admin%20RBA%2C%20saya%20ingin%20menanyakan%20jadwal%20kelas%20dan%20pendaftaran." target="_blank" rel="noopener" class="btn btn-success" onclick="updateWaHref()">
                <svg width="17" height="17" viewBox="0 0 32 32" fill="currentColor" aria-hidden="true"><path d="M16.004 2.667C8.65 2.667 2.67 8.645 2.67 16c0 2.353.615 4.65 1.783 6.673L2.667 29.333l6.827-1.79A13.27 13.27 0 0 0 16.004 29.333c7.352 0 13.33-5.978 13.33-13.333S23.356 2.667 16.004 2.667zm0 24.42c-2.067 0-4.088-.555-5.847-1.604l-.42-.249-4.05 1.062 1.081-3.948-.273-.435A11.035 11.035 0 0 1 4.918 16c0-6.114 4.974-11.087 11.086-11.087 6.113 0 11.086 4.973 11.086 11.087 0 6.113-4.973 11.087-11.086 11.087zm6.08-8.303c-.333-.167-1.972-.973-2.278-1.084-.305-.111-.528-.167-.75.167-.222.333-.861 1.084-1.055 1.306-.195.222-.389.25-.722.083-.333-.167-1.407-.519-2.68-1.654-.99-.884-1.66-1.975-1.854-2.309-.194-.333-.021-.514.146-.68.15-.15.333-.389.5-.583.167-.195.222-.334.333-.556.111-.222.056-.417-.028-.584-.083-.167-.75-1.806-1.028-2.473-.27-.649-.545-.561-.75-.571-.194-.01-.417-.012-.639-.012s-.583.083-.889.417c-.305.333-1.166 1.14-1.166 2.779s1.194 3.223 1.361 3.445c.167.222 2.35 3.588 5.694 5.032.795.344 1.416.549 1.9.703.799.254 1.525.218 2.1.132.641-.096 1.972-.806 2.25-1.584.278-.778.278-1.445.195-1.584-.084-.139-.306-.222-.64-.389z"/></svg>
                <span>Kirim Pesan WA</span>
            </a>
        </div>
    </div>
</div>

<script>
let activeCategory = 'all';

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

function openWaModal() {
    updateWaHref();
    document.getElementById('waModal').classList.add('open');
}

function closeWaModal() {
    document.getElementById('waModal').classList.remove('open');
}

function updateWaHref() {
    const text = encodeURIComponent(document.getElementById('waTopic').value || 'Halo admin RBA');
    document.getElementById('waSendLink').href = 'https://wa.me/6281234567890?text=' + text;
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeWaModal();
});

// Sync active underline in sticky navbar with the visible section while scrolling.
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
