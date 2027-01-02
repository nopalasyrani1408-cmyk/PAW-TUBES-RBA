<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rumah Belajar Anakku (RBA) · Bimbingan Belajar di Sawangan Permai, Depok</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-editorial.css') }}?v=5">
</head>
<body class="ed-body">
@php
    $portalRoute = route('login');
    if (auth()->check()) {
        $portalRoute = auth()->user()->isPemilik() ? route('pemilik.dashboard') : route('wali.dashboard');
    }

    $photoVer = '2';
    $jenisMap = [
        'Reguler' => ['label' => 'Reguler', 'target' => 'Kelompok kecil 3-5 siswa · SD, SMP, SMA', 'photo' => 'images/editorial/prog-reguler.jpg', 'pos' => 'center 65%'],
        'Private' => ['label' => 'Privat', 'target' => 'Pendampingan 1-on-1 di ruang belajar RBA', 'photo' => 'images/editorial/prog-privat.jpg', 'pos' => 'center 40%'],
        'Private Online' => ['label' => 'Privat Online', 'target' => 'Belajar daring interaktif dari rumah', 'photo' => 'images/editorial/prog-online.jpg', 'pos' => 'center 45%'],
        'Home Visit' => ['label' => 'Home Visit', 'target' => 'Tentor datang langsung ke rumah siswa', 'photo' => 'images/editorial/prog-homevisit.jpg', 'pos' => 'center 60%'],
        'Bimba' => ['label' => 'biMBA', 'target' => 'Baca, tulis, dan hitung usia dini', 'photo' => 'images/editorial/prog-bimba.jpg', 'pos' => 'center 65%'],
    ];

    $firstProgram = $programs->first();
    $firstMeta = $firstProgram
        ? ($jenisMap[$firstProgram->jenis_program] ?? ['label' => $firstProgram->jenis_program, 'photo' => 'images/editorial/prog-reguler.jpg', 'pos' => 'center 65%'])
        : ['label' => 'Reguler', 'photo' => 'images/editorial/prog-reguler.jpg', 'pos' => 'center 65%'];
    $firstPhoto = asset($firstMeta['photo']) . '?v=' . $photoVer;
    $firstPos = $firstMeta['pos'];

    $scheduleItems = [];
    foreach ($programs as $p) {
        $pMeta = $jenisMap[$p->jenis_program] ?? ['label' => $p->jenis_program];
        foreach ($p->studyClasses as $cls) {
            $hour = (int) substr((string) ($cls->jam_mulai ?: '16:30'), 0, 2);
            if ($hour < 12) {
                $slotKey = 'pagi';
                $slotLabel = 'Pagi';
            } elseif ($hour < 18) {
                $slotKey = 'sore';
                $slotLabel = 'Sore';
            } else {
                $slotKey = 'malam';
                $slotLabel = 'Malam';
            }

            $seats = $cls->availableSeatsCount();
            $hasBookable = $p->butuh_penawaran || $cls->hasBookableSessions();
            $sessionDates = $cls->sessions->where('status', '!=', 'dibatalkan')->map(fn ($s) => [
                'tanggal' => $s->tanggal->translatedFormat('D, d M Y'),
                'jam' => str_replace(':', '.', $s->jam_mulai) . '-' . str_replace(':', '.', $s->jam_selesai) . ' WIB',
            ])->values()->all();

            $scheduleItems[] = [
                'program_id' => $p->id,
                'program_name' => $p->nama_program,
                'jenis_label' => $pMeta['label'],
                'butuh_penawaran' => (bool) $p->butuh_penawaran,
                'tarif_label' => $p->displayTarifLabel(),
                'satuan_label' => str_replace('per_', '', $p->satuan_tarif),
                'class_id' => $cls->id,
                'class_name' => $cls->nama_kelas,
                'jenjang' => $cls->jenjang,
                'hari' => $cls->hari,
                'jam_range' => str_replace(':', '.', $cls->jam_mulai) . '-' . str_replace(':', '.', $cls->jam_selesai) . ' WIB',
                'slot_key' => $slotKey,
                'slot_label' => $slotLabel,
                'moda_label' => $cls->moda === 'online' ? 'Daring (Google Meet)' : ($cls->moda === 'home_visit' ? 'Kunjungan ke rumah' : ($cls->ruang ?: 'Ruang RBA')),
                'periode' => $cls->periode_bulan ?: \App\Support\RbaPeriod::nextMonth(),
                'seats' => $seats,
                'kuota_maks' => (int) $cls->kuota_maks,
                'is_full' => $seats <= 0,
                'has_bookable' => $hasBookable,
                'dates' => $sessionDates,
                'select_url' => route('program.select', [
                    'program' => $p->id,
                    'study_class_id' => $cls->id,
                    'periode' => $cls->periode_bulan ?: \App\Support\RbaPeriod::nextMonth(),
                ]),
            ];
        }
    }

    $initialTestimonials = $testimonials->values();
    $quoteItems = $initialTestimonials->map(fn ($t) => [
        'isi' => $t->isi,
        'author' => $t->user->name ?? 'Wali Murid',
        'child' => $t->student ? ('Wali ' . strtok($t->student->nama_siswa, ' ') . ' (' . $t->student->jenjang . ')') : '',
    ])->values()->all();
@endphp

<header class="ed-nav" id="edNav">
    <div class="ed-container ed-nav-inner">
        <a href="#beranda" class="ed-nav-brand">
            <img src="{{ asset('images/logo-rba.png') }}" alt="Rumah Belajar Anakku" class="ed-logo" width="76" height="46">
        </a>

        <nav class="ed-nav-links" aria-label="Navigasi utama">
            <a href="#beranda" class="ed-nav-link active" data-ed-section="beranda">Beranda</a>
            <a href="#program" class="ed-nav-link" data-ed-section="program">Program</a>
            <a href="#jadwal" class="ed-nav-link" data-ed-section="jadwal">Jadwal</a>
            <a href="#tentang" class="ed-nav-link" data-ed-section="tentang">Tentang Kami</a>
        </nav>

        <div class="ed-nav-actions">
            <button type="button" class="ed-btn ed-btn-ghost ed-btn-sm" onclick="openEdModal('waModal', this)">
                <svg width="18" height="18" viewBox="0 0 32 32" fill="#166534" aria-hidden="true">
                    <path d="M16.004 2.667C8.65 2.667 2.67 8.645 2.67 16c0 2.353.615 4.65 1.783 6.673L2.667 29.333l6.827-1.79A13.27 13.27 0 0 0 16.004 29.333c7.352 0 13.33-5.978 13.33-13.333S23.356 2.667 16.004 2.667zm0 24.42c-2.067 0-4.088-.555-5.847-1.604l-.42-.249-4.05 1.062 1.081-3.948-.273-.435A11.035 11.035 0 0 1 4.918 16c0-6.114 4.974-11.087 11.086-11.087 6.113 0 11.086 4.973 11.086 11.087 0 6.113-4.973 11.087-11.086 11.087zm6.08-8.303c-.333-.167-1.972-.973-2.278-1.084-.305-.111-.528-.167-.75.167-.222.333-.861 1.084-1.055 1.306-.195.222-.389.25-.722.083-.333-.167-1.407-.519-2.68-1.654-.99-.884-1.66-1.975-1.854-2.309-.194-.333-.021-.514.146-.68.15-.15.333-.389.5-.583.167-.195.222-.334.333-.556.111-.222.056-.417-.028-.584-.083-.167-.75-1.806-1.028-2.473-.27-.649-.545-.561-.75-.571-.194-.01-.417-.012-.639-.012s-.583.083-.889.417c-.305.333-1.166 1.14-1.166 2.779s1.194 3.223 1.361 3.445c.167.222 2.35 3.588 5.694 5.032.795.344 1.416.549 1.9.703.799.254 1.525.218 2.1.132.641-.096 1.972-.806 2.25-1.584.278-.778.278-1.445.195-1.584-.084-.139-.306-.222-.64-.389z"/>
                </svg>
                <span>Konsultasi WA</span>
            </button>
            @auth
                <a href="{{ $portalRoute }}" class="ed-btn ed-btn-navy ed-btn-sm">Portal Saya</a>
            @else
                <a href="{{ route('login') }}" class="ed-btn ed-btn-navy ed-btn-sm">Masuk</a>
            @endauth
        </div>

        <button type="button" class="ed-mobile-toggle" id="edMobileBtn" aria-label="Buka menu navigasi" aria-expanded="false" onclick="toggleEdMenu()">
            <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>
    </div>

    <div class="ed-mobile-drawer" id="edMobileDrawer">
        <a href="#beranda" onclick="toggleEdMenu(false)">Beranda</a>
        <a href="#program" onclick="toggleEdMenu(false)">Program</a>
        <a href="#jadwal" onclick="toggleEdMenu(false)">Jadwal</a>
        <a href="#tentang" onclick="toggleEdMenu(false)">Tentang Kami</a>
        <button type="button" class="ed-drawer-link" onclick="toggleEdMenu(false); openEdModal('waModal', this)">Konsultasi WA</button>
        <div style="margin-top: 14px;">
            @auth
                <a href="{{ $portalRoute }}" class="ed-btn ed-btn-navy" style="width: 100%; border-bottom: none; justify-content: center;">Portal Saya</a>
            @else
                <a href="{{ route('login') }}" class="ed-btn ed-btn-navy" style="width: 100%; border-bottom: none; justify-content: center;">Masuk</a>
            @endauth
        </div>
    </div>
</header>

<main>
    @if(session('success'))
        <div class="ed-container" style="padding-top: 16px;">
            <div class="ed-flash" role="status">{{ session('success') }}</div>
        </div>
    @endif

    <section id="beranda" class="ed-hero-wrap">
        <div class="ed-hero-frame">
            <img src="{{ asset('images/editorial/hero-tutoring.jpg') }}?v={{ $photoVer }}"
                 alt="Tentor mendampingi siswa belajar di meja belajar"
                 class="ed-hero-photo"
                 width="1600"
                 height="1068"
                 fetchpriority="high">
            <div class="ed-hero-scrim" aria-hidden="true"></div>
            <div class="ed-hero-content">
                <div class="ed-hero-copy">
                    <p class="ed-hero-label">Bimbel di Sawangan Permai, Depok</p>
                    <h1 class="ed-hero-title">
                        Belajar lebih nyaman, anak makin <span class="ed-highlighter">percaya diri</span>.
                    </h1>
                    <p class="ed-hero-desc">
                        Dari biMBA hingga SMA, temukan kelas yang sesuai dengan kebutuhan dan waktu belajar anak.
                    </p>
                    <div class="ed-hero-actions">
                        <a href="#program" class="ed-btn ed-btn-yellow">Cari Kelas</a>
                        <a href="#jadwal" class="ed-text-link">Lihat Jadwal</a>
                    </div>
                    <p class="ed-hero-note">Tanpa biaya pendaftaran</p>
                </div>
            </div>
        </div>
    </section>

    <section class="ed-reasons" aria-label="Alasan memilih RBA">
        <div class="ed-container ed-grid-12" style="align-items: start;">
            <div class="ed-reasons-head">
                <h2 class="ed-section-title" style="font-size: clamp(1.85rem, 2.9vw, 2.5rem);">
                    Lebih banyak ruang untuk bertanya.
                </h2>
            </div>
            <div class="ed-reasons-facts">
                <div class="ed-fact">
                    <div class="ed-fact-num">Sejak 2015</div>
                    <p class="ed-fact-label">Mendampingi siswa di Sawangan Permai, Depok.</p>
                </div>
                <div class="ed-fact">
                    <div class="ed-fact-num tabular">3-5 siswa</div>
                    <p class="ed-fact-label">Per kelas reguler agar tentor fokus membimbing.</p>
                </div>
                <div class="ed-fact">
                    <div class="ed-fact-num tabular">Rp0</div>
                    <p class="ed-fact-label">Biaya pendaftaran di seluruh program RBA.</p>
                </div>
            </div>
        </div>
    </section>

    <section id="program" class="ed-section">
        <div class="ed-container">
            <div class="ed-catalog-head">
                <div>
                    <h2 class="ed-section-title">Kelas mana yang cocok untuk anak?</h2>
                    <p class="ed-section-sub" style="margin-top: 10px;">
                        Bandingkan tarif langsung dari daftar, lalu buka baris program untuk melihat manfaat dan jadwal yang tersedia.
                    </p>
                </div>
                @if($activePromos->isNotEmpty())
                    <div style="font-size: 13.5px; color: var(--ed-navy); font-weight: 600;">
                        Kode promo tersedia:
                        @foreach($activePromos as $pr)
                            <span style="background: var(--ed-cream); border: 1px solid #FDE68A; border-radius: 999px; padding: 4px 10px; margin-left: 4px; display: inline-block; font-weight: 800;">{{ $pr->kode }}</span>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="ed-catalog-controls">
                <div class="ed-search-row">
                    <div class="ed-search-box">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="search" id="edProgSearch" placeholder="Cari program, misal Reguler atau biMBA" aria-label="Cari program" oninput="applyProgramFilter()">
                    </div>
                    <button type="button" class="ed-btn ed-btn-outline ed-btn-sm" onclick="resetProgramFilter()">Atur Ulang</button>
                </div>

                <div class="ed-filter-pills" role="tablist" aria-label="Filter kategori program">
                    <button type="button" role="tab" aria-selected="true" class="ed-pill active" data-cat="all" onclick="setProgramCategory('all', this)">Semua</button>
                    <button type="button" role="tab" aria-selected="false" class="ed-pill" data-cat="Reguler" onclick="setProgramCategory('Reguler', this)">Reguler</button>
                    <button type="button" role="tab" aria-selected="false" class="ed-pill" data-cat="Private" onclick="setProgramCategory('Private', this)">Privat</button>
                    <button type="button" role="tab" aria-selected="false" class="ed-pill" data-cat="Private Online" onclick="setProgramCategory('Private Online', this)">Privat Online</button>
                    <button type="button" role="tab" aria-selected="false" class="ed-pill" data-cat="Home Visit" onclick="setProgramCategory('Home Visit', this)">Home Visit</button>
                    <button type="button" role="tab" aria-selected="false" class="ed-pill" data-cat="Bimba" onclick="setProgramCategory('Bimba', this)">biMBA</button>
                </div>
            </div>

            <div class="ed-grid-12">
                <div class="ed-catalog-photo-col">
                    <div class="ed-catalog-photo-sticky">
                        <div class="ed-photo-frame">
                            <img id="edCatalogPhoto"
                                 src="{{ $firstPhoto }}"
                                 alt="Kegiatan belajar {{ $firstProgram->nama_program ?? 'program RBA' }}"
                                 style="object-position: {{ $firstPos }};"
                                 width="600"
                                 height="800"
                                 loading="lazy">
                        </div>
                    </div>
                </div>

                <div class="ed-catalog-list-col" id="edProgramList">
                    @foreach($programs as $p)
                        @php
                            $meta = $jenisMap[$p->jenis_program] ?? ['label' => $p->jenis_program, 'target' => 'Program belajar RBA', 'photo' => 'images/editorial/prog-reguler.jpg', 'pos' => 'center 65%'];
                            $photoUrl = asset($meta['photo']) . '?v=' . $photoVer;
                            $isFirst = $loop->first;
                            $openClasses = $p->studyClasses->filter(fn ($c) => $c->availableSeatsCount() > 0)->count();
                            $unitLabel = str_replace('per_', '', $p->satuan_tarif);
                        @endphp
                        <article class="ed-prog-row {{ $isFirst ? 'is-active' : '' }}"
                                 data-program-id="{{ $p->id }}"
                                 data-jenis="{{ $p->jenis_program }}"
                                 data-search="{{ strtolower($p->nama_program . ' ' . $meta['label'] . ' ' . $meta['target'] . ' ' . ($p->deskripsi ?? '')) }}"
                                 data-photo="{{ $photoUrl }}"
                                 data-pos="{{ $meta['pos'] }}"
                                 data-alt="Kegiatan belajar {{ $p->nama_program }}">
                            <button type="button"
                                    class="ed-prog-trigger"
                                    aria-expanded="{{ $isFirst ? 'true' : 'false' }}"
                                    aria-controls="prog-panel-{{ $p->id }}"
                                    onclick="toggleProgramRow({{ $p->id }})">
                                <div class="ed-prog-title-wrap">
                                    <div class="ed-prog-name">{{ $p->nama_program }}</div>
                                    <div class="ed-prog-target">{{ $meta['target'] }}</div>
                                </div>
                                <div class="ed-prog-right">
                                    <div class="ed-prog-price tabular">
                                        <strong>{{ $p->displayTarifLabel() }}</strong>
                                        <span>per {{ $unitLabel }}</span>
                                    </div>
                                    <span class="ed-prog-chevron" aria-hidden="true">
                                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                                    </span>
                                </div>
                            </button>

                            <div class="ed-prog-panel" id="prog-panel-{{ $p->id }}">
                                <div class="ed-prog-mobile-photo">
                                    <img src="{{ $photoUrl }}" alt="Kegiatan belajar {{ $p->nama_program }}" style="object-position: {{ $meta['pos'] }};" width="600" height="375" loading="lazy">
                                </div>
                                <p class="ed-prog-desc">{{ $p->deskripsi }}</p>
                                <div class="ed-prog-meta">
                                    <span>Jumlah sesi: <strong>{{ $p->jumlah_pertemuan }} pertemuan</strong></span>
                                    <span>Kelas tersedia: <strong>{{ $openClasses > 0 ? $openClasses . ' kelas dibuka' : 'Hubungi / cek jadwal' }}</strong></span>
                                    @if($p->biaya_modul_opsional > 0)
                                        <span>Modul opsional: <strong>Rp {{ number_format($p->biaya_modul_opsional, 0, ',', '.') }}</strong></span>
                                    @endif
                                </div>
                                <div class="ed-prog-actions">
                                    <button type="button" class="ed-btn ed-btn-blue ed-btn-sm" onclick="jumpToSchedule({{ $p->id }})">Lihat Jadwal</button>
                                    @if($p->butuh_penawaran)
                                        <a href="{{ route('program.select', $p) }}" class="ed-btn ed-btn-outline ed-btn-sm">Minta Penawaran</a>
                                    @else
                                        <a href="{{ route('program.select', $p) }}" class="ed-btn ed-btn-outline ed-btn-sm">Pilih {{ $meta['label'] }}</a>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @endforeach

                    <div id="edProgramEmpty" class="ed-empty-box" style="display: none;">
                        <strong>Program belum ditemukan</strong>
                        <p style="margin-bottom: 14px;">Coba kata kunci lain atau tampilkan semua kategori program.</p>
                        <button type="button" class="ed-btn ed-btn-outline ed-btn-sm" onclick="resetProgramFilter()">Hapus Filter</button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="jadwal" class="ed-schedule-band">
        <div class="ed-container">
            <h2 class="ed-section-title">Cari waktu belajar yang pas</h2>
            <p class="ed-section-sub" style="margin-top: 10px;">
                Lihat jam WIB, sisa kursi, dan daftar tanggal pertemuan sebelum mengajukan kelas. Pilihan program dan jadwal Anda tetap tersimpan saat masuk.
            </p>

            <div class="ed-sched-controls">
                <div class="ed-field">
                    <label for="schedProgram">Program</label>
                    <select id="schedProgram" onchange="renderPublicSchedule()">
                        <option value="all">Semua Program</option>
                        @foreach($programs as $p)
                            <option value="{{ $p->id }}">{{ $p->nama_program }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ed-field">
                    <label for="schedSlot">Waktu Belajar</label>
                    <select id="schedSlot" onchange="renderPublicSchedule()">
                        <option value="all">Semua Waktu (Pagi, Sore, Malam)</option>
                        <option value="pagi">Pagi (sebelum 12.00 WIB)</option>
                        <option value="sore">Sore (12.00-17.59 WIB)</option>
                        <option value="malam">Malam (18.00+ WIB)</option>
                    </select>
                </div>
                <button type="button" class="ed-btn ed-btn-outline ed-btn-sm" onclick="resetPublicSchedule()">Atur Ulang</button>
            </div>

            <div id="edScheduleList" class="ed-sched-list" aria-live="polite"></div>
        </div>
    </section>

    <section id="cara-daftar" class="ed-section">
        <div class="ed-container ed-grid-12" style="align-items: center;">
            <div class="ed-steps-col">
                <h2 class="ed-section-title">Cara mendaftar di RBA</h2>
                <ol class="ed-steps-list" style="list-style: none;">
                    <li class="ed-step-row">
                        <span class="ed-step-num tabular">01</span>
                        <p class="ed-step-text">Pilih program dan lihat jadwal.</p>
                    </li>
                    <li class="ed-step-row">
                        <span class="ed-step-num tabular">02</span>
                        <p class="ed-step-text">Masuk atau buat akun, pilih anak, lalu ajukan kelas.</p>
                    </li>
                    <li class="ed-step-row">
                        <span class="ed-step-num tabular">03</span>
                        <p class="ed-step-text">Tunggu persetujuan pemilik atau tinjau jadwal alternatif.</p>
                    </li>
                    <li class="ed-step-row">
                        <span class="ed-step-num tabular">04</span>
                        <p class="ed-step-text">Setelah disetujui, bayar melalui QRIS Midtrans atau transfer bank. Jadwal aktif setelah pembayaran terkonfirmasi.</p>
                    </li>
                </ol>
                <div style="margin-top: 20px;">
                    <button type="button" class="ed-text-link" style="background: none; border: none; font-family: inherit;" onclick="openEdModal('waModal', this)">Butuh bantuan mendaftar?</button>
                </div>
            </div>

            <div class="ed-steps-photo-col">
                <div class="ed-steps-photo">
                    <img src="{{ asset('images/editorial/steps-register.jpg') }}?v={{ $photoVer }}"
                         alt="Orang tua dan anak memeriksa buku catatan belajar bersama di rumah"
                         width="600"
                         height="800"
                         loading="lazy">
                </div>
            </div>
        </div>
    </section>

    <section id="tentang" class="ed-container" style="padding-bottom: 24px;">
        <div class="ed-about-top ed-grid-12">
            <div class="ed-about-intro">
                <h2 class="ed-section-title" style="font-size: clamp(1.85rem, 2.8vw, 2.45rem); margin-bottom: 16px;">Tentang Rumah Belajar Anakku</h2>
                <p style="font-size: 16.5px; color: var(--ed-ink); line-height: 1.65; max-width: 540px;">
                    Rumah Belajar Anakku hadir di Perumahan Sawangan Permai, Depok sejak 2015 untuk mendampingi anak usia dini (biMBA), SD, SMP, dan SMA. Orang tua dapat membandingkan jadwal terbuka, memantau persetujuan kursi, dan membayar SPP melalui QRIS Midtrans atau transfer bank dari satu portal keluarga.
                </p>
            </div>

            @if($tutors->isNotEmpty())
                <div class="ed-tutors-col">
                    <h3 style="font-size: 15px; font-weight: 800; color: var(--ed-navy); margin-bottom: 8px;">Tentor Aktif RBA</h3>
                    <div class="ed-tutor-list">
                        @foreach($tutors as $tutor)
                            @php
                                $initials = collect(explode(' ', trim($tutor->nama)))
                                    ->filter()
                                    ->take(2)
                                    ->map(fn ($w) => strtoupper(substr($w, 0, 1)))
                                    ->join('');
                            @endphp
                            <div class="ed-tutor-item">
                                <span class="ed-tutor-mono" aria-hidden="true">{{ $initials }}</span>
                                <div>
                                    <div class="ed-tutor-name">{{ $tutor->nama }}</div>
                                    <div class="ed-tutor-role">{{ $tutor->spesialisasi ?: 'Pengajar RBA' }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        @if($initialTestimonials->isNotEmpty())
            <div class="ed-quote-band">
                <h2 style="font-size: 15px; font-weight: 800; color: var(--ed-muted);">Ulasan Wali Murid</h2>
                <blockquote class="ed-quote-text" id="edQuoteText">"{{ $initialTestimonials[0]->isi }}"</blockquote>
                <p class="ed-quote-author" id="edQuoteAuthor">
                    <strong>{{ $initialTestimonials[0]->user->name ?? 'Wali Murid' }}</strong>
                    @if($initialTestimonials[0]->student)
                        <span> · Wali {{ strtok($initialTestimonials[0]->student->nama_siswa, ' ') }} ({{ $initialTestimonials[0]->student->jenjang }})</span>
                    @endif
                </p>
                @if($initialTestimonials->count() > 1)
                    <div class="ed-quote-controls">
                        <button type="button" class="ed-btn ed-btn-outline ed-btn-sm" onclick="stepQuote(-1)" aria-label="Ulasan sebelumnya">Sebelumnya</button>
                        <button type="button" class="ed-btn ed-btn-outline ed-btn-sm" onclick="stepQuote(1)" aria-label="Ulasan berikutnya">Berikutnya</button>
                        <span id="edQuoteCounter" style="font-size: 13px; color: var(--ed-subtle); margin-left: 6px;">1 / {{ $initialTestimonials->count() }}</span>
                    </div>
                @endif
            </div>
        @endif

        <div class="ed-cta-navy">
            <div>
                <h2>Masih bingung memilih kelas?</h2>
                <p>Tanyakan kesesuaian jenjang, ketersediaan kursi, atau jadwal Home Visit langsung dengan tim RBA.</p>
            </div>
            <div class="ed-cta-navy-actions">
                <button type="button" class="ed-btn ed-btn-yellow" onclick="openEdModal('waModal', this)">
                    <svg width="20" height="20" viewBox="0 0 32 32" fill="currentColor" aria-hidden="true">
                        <path d="M16.004 2.667C8.65 2.667 2.67 8.645 2.67 16c0 2.353.615 4.65 1.783 6.673L2.667 29.333l6.827-1.79A13.27 13.27 0 0 0 16.004 29.333c7.352 0 13.33-5.978 13.33-13.333S23.356 2.667 16.004 2.667zm0 24.42c-2.067 0-4.088-.555-5.847-1.604l-.42-.249-4.05 1.062 1.081-3.948-.273-.435A11.035 11.035 0 0 1 4.918 16c0-6.114 4.974-11.087 11.086-11.087 6.113 0 11.086 4.973 11.086 11.087 0 6.113-4.973 11.087-11.086 11.087zm6.08-8.303c-.333-.167-1.972-.973-2.278-1.084-.305-.111-.528-.167-.75.167-.222.333-.861 1.084-1.055 1.306-.195.222-.389.25-.722.083-.333-.167-1.407-.519-2.68-1.654-.99-.884-1.66-1.975-1.854-2.309-.194-.333-.021-.514.146-.68.15-.15.333-.389.5-.583.167-.195.222-.334.333-.556.111-.222.056-.417-.028-.584-.083-.167-.75-1.806-1.028-2.473-.27-.649-.545-.561-.75-.571-.194-.01-.417-.012-.639-.012s-.583.083-.889.417c-.305.333-1.166 1.14-1.166 2.779s1.194 3.223 1.361 3.445c.167.222 2.35 3.588 5.694 5.032.795.344 1.416.549 1.9.703.799.254 1.525.218 2.1.132.641-.096 1.972-.806 2.25-1.584.278-.778.278-1.445.195-1.584-.084-.139-.306-.222-.64-.389z"/>
                    </svg>
                    <span>Konsultasi via WhatsApp</span>
                </button>
                <button type="button" class="ed-btn ed-btn-on-navy" onclick="openEdModal('trialModal', this)">Coba Kelas Gratis</button>
            </div>
        </div>
    </section>
</main>

@php
    $dynName = $rbaSettings['name'] ?? 'Rumah Belajar Anakku (RBA)';
    $dynAddr = $rbaSettings['address'] ?? 'Perumahan Sawangan Permai, Depok';
    $dynWa = $rbaSettings['whatsapp'] ?? '0812-3456-7890';
    $dynWaDigits = \App\Support\RbaPeriod::toWhatsappDigits($dynWa);
    $dynEmail = $rbaSettings['email'] ?? 'halo@rumahbelajaranakku.id';
    $dynWaHours = $rbaSettings['wa_hours'] ?? 'Senin - Sabtu, 08.00 - 20.00 WIB';
@endphp
<footer class="ed-footer">
    <div class="ed-container">
        <div class="ed-footer-grid">
            <div>
                <img src="{{ asset('images/logo-rba.png') }}" alt="{{ $dynName }}" class="ed-footer-logo" width="76" height="44">
                <p>Bimbingan belajar di {{ $dynAddr }} untuk jenjang biMBA hingga SMA.</p>
            </div>
            <div>
                <h3>Navigasi</h3>
                <div class="ed-footer-links">
                    <a href="#beranda">Beranda</a>
                    <a href="#program">Program</a>
                    <a href="#jadwal">Jadwal</a>
                    <a href="#cara-daftar">Cara Mendaftar</a>
                    <a href="#tentang">Tentang Kami</a>
                </div>
            </div>
            <div>
                <h3>Jam Belajar</h3>
                <p>Senin - Jumat (WIB)<br>biMBA: 09.30-12.00<br>Sore: 16.30-18.00<br>Malam: 18.30-20.00</p>
            </div>
            <div>
                <h3>Kontak &amp; Layanan WA</h3>
                <div class="ed-footer-links">
                    <span>WhatsApp: {{ $dynWa }}</span>
                    <span>Layanan WA: {{ $dynWaHours }}</span>
                    <span>Email: {{ $dynEmail }}</span>
                    <button type="button" class="ed-footer-link" onclick="openEdModal('termsModal', this)">Ketentuan Layanan</button>
                </div>
            </div>
        </div>
        <div class="ed-footer-bottom">
            <span>&copy; {{ now()->year }} {{ $dynName }}.</span>
        </div>
    </div>
</footer>

<div class="ed-modal-backdrop" id="waModal" role="dialog" aria-modal="true" aria-labelledby="waModalTitle" onclick="if (event.target === this) closeEdModal('waModal')">
    <div class="ed-modal-card">
        <div class="ed-modal-head">
            <div>
                <h3 id="waModalTitle" style="font-size: 20px; font-weight: 800; color: var(--ed-navy);">Konsultasi via WhatsApp</h3>
                <p style="font-size: 14px; color: var(--ed-muted); margin-top: 2px;">Tanyakan jadwal kelas, tarif Home Visit, atau bantuan pendaftaran.</p>
            </div>
            <button type="button" class="ed-modal-close" onclick="closeEdModal('waModal')" aria-label="Tutup modal WhatsApp">&times;</button>
        </div>
        <div style="background: var(--ed-green-bg); border-radius: 14px; padding: 16px 18px; margin-bottom: 16px;">
            <div style="font-size: 12.5px; font-weight: 700; color: var(--ed-green);">WhatsApp Resmi RBA</div>
            <div class="tabular" style="font-size: 22px; font-weight: 800; color: var(--ed-green); margin: 2px 0;">{{ $dynWa }}</div>
            <div style="font-size: 12.5px; color: var(--ed-green);">{{ $dynWaHours }}</div>
        </div>
        <div class="ed-field">
            <label for="waTopic">Topik Pertanyaan</label>
            <input type="text" id="waTopic" value="Halo admin RBA, saya ingin menanyakan jadwal kelas dan pendaftaran." oninput="updateWaHref()">
        </div>
        <div class="ed-modal-foot">
            <button type="button" class="ed-btn ed-btn-outline ed-btn-sm" onclick="closeEdModal('waModal')">Tutup</button>
            <a id="waSendLink" href="https://wa.me/{{ $dynWaDigits }}?text=Halo%20admin%20RBA%2C%20saya%20ingin%20menanyakan%20jadwal%20kelas%20dan%20pendaftaran." target="_blank" rel="noopener" class="ed-btn ed-btn-yellow ed-btn-sm" onclick="updateWaHref()">Kirim Pesan WA</a>
        </div>
    </div>
</div>

<div class="ed-modal-backdrop" id="trialModal" role="dialog" aria-modal="true" aria-labelledby="trialModalTitle" onclick="if (event.target === this) closeEdModal('trialModal')">
    <div class="ed-modal-card wide">
        <div class="ed-modal-head">
            <div>
                <h3 id="trialModalTitle" style="font-size: 20px; font-weight: 800; color: var(--ed-navy);">Daftar Kelas Percobaan (1x Pertemuan)</h3>
                <p style="font-size: 14px; color: var(--ed-muted); margin-top: 2px;">Coba suasana belajar sebelum memilih paket bulanan. Tanpa biaya awal.</p>
            </div>
            <button type="button" class="ed-modal-close" onclick="closeEdModal('trialModal')" aria-label="Tutup form kelas percobaan">&times;</button>
        </div>
        <form method="POST" action="{{ route('trial.store') }}">
            @csrf
            <div class="ed-modal-form-grid">
                <div class="ed-field"><label for="trWali">Nama Wali *</label><input id="trWali" type="text" name="nama_wali" required placeholder="Nama orang tua"></div>
                <div class="ed-field"><label for="trWa">No. WhatsApp *</label><input id="trWa" type="tel" name="no_wa" required placeholder="0812xxxxxxxx"></div>
                <div class="ed-field"><label for="trAnak">Nama Anak *</label><input id="trAnak" type="text" name="nama_anak" required placeholder="Nama lengkap anak"></div>
                <div class="ed-field">
                    <label for="trJenjang">Jenjang *</label>
                    <select id="trJenjang" name="jenjang" required>
                        <option value="Bimba">biMBA</option>
                        <option value="SD" selected>SD</option>
                        <option value="SMP">SMP</option>
                        <option value="SMA">SMA</option>
                    </select>
                </div>
                <div class="ed-field">
                    <label for="trProg">Program Diminati</label>
                    <select id="trProg" name="program_id">
                        <option value="">Bantu Rekomendasikan</option>
                        @foreach($programs as $p)
                            <option value="{{ $p->id }}">{{ $p->nama_program }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ed-field"><label for="trJadwal">Preferensi Hari / Sesi</label><input id="trJadwal" type="text" name="jadwal_pilihan" placeholder="Contoh: Selasa Sore 16.30"></div>
            </div>
            <div class="ed-field">
                <label for="trCatatan">Catatan (Opsional)</label>
                <input id="trCatatan" type="text" name="catatan" placeholder="Mata pelajaran yang ingin difokuskan">
            </div>
            <div class="ed-modal-foot">
                <button type="button" class="ed-btn ed-btn-outline ed-btn-sm" onclick="closeEdModal('trialModal')">Batal</button>
                <button type="submit" class="ed-btn ed-btn-yellow ed-btn-sm">Kirim Permintaan Trial</button>
            </div>
        </form>
    </div>
</div>

<div class="ed-modal-backdrop" id="termsModal" role="dialog" aria-modal="true" aria-labelledby="termsModalTitle" onclick="if (event.target === this) closeEdModal('termsModal')">
    <div class="ed-modal-card wide">
        <div class="ed-modal-head">
            <div>
                <h3 id="termsModalTitle" style="font-size: 20px; font-weight: 800; color: var(--ed-navy);">Ketentuan Layanan RBA (v2.0)</h3>
                <p style="font-size: 14px; color: var(--ed-muted); margin-top: 2px;">Aturan pendaftaran, jadwal kelas, pemesanan tempat, dan pembayaran.</p>
            </div>
            <button type="button" class="ed-modal-close" onclick="closeEdModal('termsModal')" aria-label="Tutup ketentuan">&times;</button>
        </div>
        <div style="font-size: 14px; line-height: 1.7; color: var(--ed-ink); white-space: pre-line; background: var(--ed-bg); padding: 16px; border-radius: 12px; border: 1px solid var(--ed-line);">{{ $termsText }}</div>
        <div class="ed-modal-foot">
            <button type="button" class="ed-btn ed-btn-navy ed-btn-sm" onclick="closeEdModal('termsModal')">Mengerti</button>
        </div>
    </div>
</div>

<script>
const ED_SCHEDULES = @json($scheduleItems);
const ED_QUOTES = @json($quoteItems);
const ED_MONTH_NAMES = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

let activeCat = 'all';
let activeQuoteIdx = 0;
let edModalTrigger = null;

function esc(val) {
    return String(val ?? '').replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
}

function formatMonthLabel(ym) {
    if (!ym || !/^\d{4}-\d{2}$/.test(ym)) return ym || '-';
    const parts = ym.split('-');
    return ED_MONTH_NAMES[parseInt(parts[1], 10) - 1] + ' ' + parts[0];
}

// Header compact state on scroll and active section tracking.
const edNav = document.getElementById('edNav');
window.addEventListener('scroll', () => {
    if (edNav) edNav.classList.toggle('is-scrolled', window.scrollY > 24);
}, { passive: true });

function toggleEdMenu(forceState) {
    const drawer = document.getElementById('edMobileDrawer');
    const btn = document.getElementById('edMobileBtn');
    if (!drawer || !btn) return;
    const isOpen = typeof forceState === 'boolean' ? forceState : !drawer.classList.contains('open');
    drawer.classList.toggle('open', isOpen);
    btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
}

// Program catalog filter and single-open accordion synced with sticky photo.
function setProgramCategory(cat, btn) {
    activeCat = cat;
    document.querySelectorAll('.ed-pill[data-cat]').forEach(el => {
        const match = el === btn;
        el.classList.toggle('active', match);
        el.setAttribute('aria-selected', match ? 'true' : 'false');
    });
    applyProgramFilter();
}

function applyProgramFilter() {
    const q = (document.getElementById('edProgSearch').value || '').trim().toLowerCase();
    const rows = Array.from(document.querySelectorAll('.ed-prog-row'));
    let visibleRows = [];

    rows.forEach(row => {
        const okCat = activeCat === 'all' || row.dataset.jenis === activeCat;
        const okQuery = !q || (row.dataset.search || '').includes(q);
        const show = okCat && okQuery;
        row.style.display = show ? 'block' : 'none';
        if (show) visibleRows.push(row);
    });

    document.getElementById('edProgramEmpty').style.display = visibleRows.length === 0 ? 'block' : 'none';

    const hasActiveVisible = visibleRows.some(r => r.classList.contains('is-active'));
    if (!hasActiveVisible && visibleRows.length > 0) {
        toggleProgramRow(visibleRows[0].dataset.programId);
    }
}

function resetProgramFilter() {
    document.getElementById('edProgSearch').value = '';
    const allBtn = document.querySelector('.ed-pill[data-cat="all"]');
    setProgramCategory('all', allBtn);
}

function toggleProgramRow(programId) {
    const rows = document.querySelectorAll('.ed-prog-row');
    let chosen = null;

    rows.forEach(row => {
        const isMatch = String(row.dataset.programId) === String(programId);
        row.classList.toggle('is-active', isMatch);
        const trigger = row.querySelector('.ed-prog-trigger');
        if (trigger) trigger.setAttribute('aria-expanded', isMatch ? 'true' : 'false');
        if (isMatch) chosen = row;
    });

    if (chosen) {
        const img = document.getElementById('edCatalogPhoto');
        if (img && img.src !== chosen.dataset.photo) {
            img.style.opacity = '0.35';
            setTimeout(() => {
                img.src = chosen.dataset.photo;
                img.style.objectPosition = chosen.dataset.pos || 'center center';
                img.alt = chosen.dataset.alt || 'Kegiatan belajar RBA';
                img.style.opacity = '1';
            }, 90);
        } else if (img) {
            img.style.objectPosition = chosen.dataset.pos || 'center center';
        }
    }
}

function jumpToSchedule(programId) {
    const sel = document.getElementById('schedProgram');
    if (sel) sel.value = String(programId);
    renderPublicSchedule();
    document.getElementById('jadwal')?.scrollIntoView({ behavior: 'smooth' });
}

// Public schedule preview with program and time-slot filtering.
function renderPublicSchedule() {
    const list = document.getElementById('edScheduleList');
    if (!list) return;

    const progFilter = document.getElementById('schedProgram').value;
    const slotFilter = document.getElementById('schedSlot').value;

    const filtered = ED_SCHEDULES.filter(item => {
        if (progFilter !== 'all' && String(item.program_id) !== String(progFilter)) return false;
        if (slotFilter !== 'all' && item.slot_key !== slotFilter) return false;
        return true;
    });

    if (filtered.length === 0) {
        list.innerHTML = `<div class="ed-empty-box" style="border-bottom: 1px solid var(--ed-blue-line);">`
            + `<strong>Jadwal belum tersedia pada filter ini</strong>`
            + `<p style="margin-bottom: 14px;">Ubah pilihan waktu atau hubungi RBA untuk menanyakan kelas baru dan penawaran Home Visit.</p>`
            + `<div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">`
            + `<button type="button" class="ed-btn ed-btn-outline ed-btn-sm" onclick="resetPublicSchedule()">Tampilkan Semua</button>`
            + `<button type="button" class="ed-btn ed-btn-navy ed-btn-sm" onclick="openEdModal('waModal', this)">Hubungi RBA</button>`
            + `</div></div>`;
        return;
    }

    list.innerHTML = filtered.map(item => {
        const seatHtml = !item.has_bookable
            ? `<div class="ed-sched-seat full">Belum ada tanggal</div>`
            : (item.is_full
                ? `<div class="ed-sched-seat full">Penuh (0/${item.kuota_maks})</div>`
                : `<div class="ed-sched-seat open tabular">Sisa ${item.seats} dari ${item.kuota_maks} kursi</div>`);

        const waTopicText = `Halo admin RBA, saya ingin menanyakan alternatif kelas untuk ${item.class_name} (jenjang ${item.jenjang}, periode ${formatMonthLabel(item.periode)}).`;
        const actionHtml = (item.is_full || !item.has_bookable)
            ? `<button type="button" class="ed-btn ed-btn-outline ed-btn-sm" data-wa-topic="${esc(waTopicText)}" onclick="openEdModal('waModal', this, this.dataset.waTopic)">Tanya Jadwal Lain</button>`
            : `<a href="${esc(item.select_url)}" class="ed-btn ed-btn-yellow ed-btn-sm">${item.butuh_penawaran ? 'Minta Penawaran' : 'Pilih Jadwal'}</a>`;

        const datesHtml = item.dates.length > 0
            ? `<details class="ed-sched-dates"><summary>Lihat ${item.dates.length} tanggal pertemuan</summary><div class="ed-date-chips">`
              + item.dates.map(d => `<span class="ed-date-chip">${esc(d.tanggal)} · ${esc(d.jam)}</span>`).join('')
              + `</div></details>`
            : '';

        return `<article class="ed-sched-row">`
            + `<div><div class="ed-sched-time tabular">${esc(item.jam_range)}</div><div class="ed-sched-slot">${esc(item.slot_label)} · ${esc(formatMonthLabel(item.periode))}</div></div>`
            + `<div><div class="ed-sched-name">${esc(item.class_name)}</div>`
            + `<div class="ed-sched-info">${esc(item.jenis_label)} · Jenjang ${esc(item.jenjang)} · ${esc(item.hari)} · ${esc(item.moda_label)}</div>`
            + `${datesHtml}</div>`
            + `<div class="tabular">${seatHtml}<div class="ed-sched-price">${esc(item.tarif_label)}/${esc(item.satuan_label)}</div></div>`
            + `<div class="ed-sched-action">${actionHtml}</div>`
            + `</article>`;
    }).join('');
}

function resetPublicSchedule() {
    document.getElementById('schedProgram').value = 'all';
    document.getElementById('schedSlot').value = 'all';
    renderPublicSchedule();
}

// Single-quote testimonial switcher.
function stepQuote(delta) {
    if (ED_QUOTES.length <= 1) return;
    activeQuoteIdx = (activeQuoteIdx + delta + ED_QUOTES.length) % ED_QUOTES.length;
    const q = ED_QUOTES[activeQuoteIdx];
    document.getElementById('edQuoteText').textContent = '"' + q.isi + '"';
    const authorEl = document.getElementById('edQuoteAuthor');
    authorEl.innerHTML = '<strong>' + esc(q.author) + '</strong>' + (q.child ? '<span> · ' + esc(q.child) + '</span>' : '');
    const counter = document.getElementById('edQuoteCounter');
    if (counter) counter.textContent = (activeQuoteIdx + 1) + ' / ' + ED_QUOTES.length;
}

// Modal helpers with keyboard Escape and focus restore.
const ED_WA_DIGITS = @json($dynWaDigits);

function openEdModal(id, trigger, customTopic) {
    edModalTrigger = trigger || document.activeElement;
    if (id === 'waModal') {
        const topicInput = document.getElementById('waTopic');
        if (topicInput) {
            topicInput.value = customTopic || 'Halo admin RBA, saya ingin menanyakan jadwal kelas dan pendaftaran.';
        }
        updateWaHref();
    }
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.add('open');
    const first = el.querySelector('button, a[href], input, select, textarea');
    if (first) first.focus();
}

function closeEdModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
    if (edModalTrigger && typeof edModalTrigger.focus === 'function') edModalTrigger.focus();
}

function updateWaHref() {
    const input = document.getElementById('waTopic');
    const link = document.getElementById('waSendLink');
    if (!input || !link) return;
    link.href = 'https://wa.me/' + ED_WA_DIGITS + '?text=' + encodeURIComponent(input.value || 'Halo admin RBA');
}

document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    ['waModal', 'trialModal', 'termsModal'].forEach(closeEdModal);
    toggleEdMenu(false);
});

// Active nav highlighting on scroll.
const edSections = ['beranda', 'program', 'jadwal', 'tentang'].map(id => document.getElementById(id)).filter(Boolean);
const edNavLinks = document.querySelectorAll('.ed-nav-link');
if ('IntersectionObserver' in window) {
    const secObs = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (!entry.isIntersecting) return;
            edNavLinks.forEach(l => l.classList.toggle('active', l.dataset.edSection === entry.target.id));
        });
    }, { rootMargin: '-30% 0px -55% 0px' });
    edSections.forEach(s => secObs.observe(s));
}

renderPublicSchedule();
</script>
</body>
</html>
