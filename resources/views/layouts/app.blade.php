<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Rumah Belajar Anakku (RBA) · Portal Manajemen Bimbel')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=16">
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar()"></div>

<div class="app-shell">
    <aside class="sidebar" id="mainSidebar" aria-label="Navigasi Portal">
        <div class="sidebar-brand">
            <a href="{{ route('beranda') }}">
                <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" class="rba-logo-sidebar" width="80" height="48">
            </a>
            @auth
                <span class="sidebar-role-caption">
                    {{ auth()->user()->isPemilik() ? 'Panel Pemilik' : 'Portal Wali Murid' }}
                </span>
            @endauth
        </div>

        <nav class="sidebar-nav">
            @auth
                @if(auth()->user()->isPemilik())
                    <div class="sidebar-section-label">Utama</div>
                    <a href="{{ route('pemilik.dashboard') }}" class="nav-link {{ request()->routeIs('pemilik.dashboard') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>
                        <span>Ringkasan</span>
                    </a>

                    <div class="sidebar-section-label">Kegiatan Belajar</div>
                    <a href="{{ route('pemilik.students.index') }}" class="nav-link {{ request()->routeIs('pemilik.students.*', 'pemilik.users.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        <span>Siswa</span>
                    </a>
                    <a href="{{ route('pemilik.classes.index') }}" class="nav-link {{ request()->routeIs('pemilik.programs.*', 'pemilik.classes.*', 'pemilik.resources.*', 'pemilik.tutors.*', 'pemilik.materials.*', 'pemilik.sessions.*', 'pemilik.session-requests.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                        <span>Kelas &amp; Jadwal</span>
                    </a>
                    <a href="{{ route('pemilik.enrollments.index') }}" class="nav-link {{ request()->routeIs('pemilik.enrollments.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        <span>Pendaftaran</span>
                        @if(($navBadges['pendaftaran'] ?? 0) > 0)
                            <span class="nav-badge">{{ $navBadges['pendaftaran'] }}</span>
                        @endif
                    </a>

                    <div class="sidebar-section-label">Keuangan &amp; Akun</div>
                    <a href="{{ route('pemilik.reports.index') }}" class="nav-link {{ request()->routeIs('pemilik.billings.*', 'pemilik.verifikasi*', 'pemilik.reports.*', 'pemilik.expenses.*', 'pemilik.corrections.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        <span>Keuangan</span>
                        @if(($navBadges['keuangan'] ?? 0) > 0)
                            <span class="nav-badge">{{ $navBadges['keuangan'] }}</span>
                        @endif
                    </a>
                    <a href="{{ route('pemilik.settings.index') }}" class="nav-link {{ request()->routeIs('pemilik.settings.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.01a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h.01a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.01a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                        <span>Pengaturan</span>
                    </a>

                @elseif(auth()->user()->isWali())
                    <div class="sidebar-section-label">Menu Utama</div>
                    <a href="{{ route('wali.dashboard') }}" class="nav-link {{ request()->routeIs('wali.dashboard') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                        <span>Beranda</span>
                    </a>
                    <a href="{{ route('wali.daftar') }}" class="nav-link {{ request()->routeIs('wali.daftar*', 'wali.pengajuan.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <span>Daftar Kelas</span>
                        @if(($navBadges['daftar'] ?? 0) > 0)
                            <span class="nav-badge">{{ $navBadges['daftar'] }}</span>
                        @endif
                    </a>
                    <a href="{{ route('wali.jadwal') }}" class="nav-link {{ request()->routeIs('wali.jadwal*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                        <span>Jadwal Belajar</span>
                    </a>
                    <a href="{{ route('wali.tagihan') }}" class="nav-link {{ request()->routeIs('wali.tagihan*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        <span>Tagihan &amp; Bayar</span>
                        @if(($navBadges['tagihan'] ?? 0) > 0)
                            <span class="nav-badge">{{ $navBadges['tagihan'] }}</span>
                        @endif
                    </a>
                    <a href="{{ route('wali.profil') }}" class="nav-link {{ request()->routeIs('wali.profil*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <span>Profil &amp; Anak</span>
                    </a>
                @endif
            @endauth

            <a href="{{ route('beranda') }}" class="nav-link">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                <span>Halaman Utama</span>
            </a>
        </nav>

        <div class="sidebar-bottom">
            @auth
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="sidebar-logout-btn">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        <span>Keluar</span>
                    </button>
                </form>
            @endauth
        </div>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="menuToggleBtn" onclick="toggleSidebar()" aria-label="Buka menu navigasi" aria-expanded="false">
                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <div>
                    <div class="topbar-title">
                        @auth
                            {{ auth()->user()->isPemilik() ? 'Panel Pemilik · Rumah Belajar Anakku' : 'Portal Wali Murid · Rumah Belajar Anakku' }}
                        @else
                            Rumah Belajar Anakku (RBA)
                        @endauth
                    </div>
                    <div class="topbar-loc">{{ now()->translatedFormat('l, d F Y') }} &middot; WIB &middot; Sawangan Permai, Depok</div>
                </div>
            </div>

            <div class="topbar-user">
                @auth
                    <div class="avatar-circle" aria-hidden="true">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</div>
                    <div style="line-height: 1.25;">
                        <div style="font-size: 13.5px; font-weight: 700; color: var(--rba-text-primary);">{{ auth()->user()->name }}</div>
                        <span class="role-chip">{{ auth()->user()->isPemilik() ? 'Pemilik' : 'Wali Murid' }}</span>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="btn btn-navy btn-sm">Masuk</a>
                @endauth
            </div>
        </header>

        <main class="content">
            @if(session('success'))
                <div class="alert alert-success" role="status">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <span>{{ session('success') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger" role="alert">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <span>{{ session('error') }}</span>
                </div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <ul style="margin-left: 16px;">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

<div class="copy-toast" id="copyToast" role="status" aria-live="polite"></div>

<script>
let lastModalTrigger = null;

function copyWithToast(text, label) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(() => showToast(label || 'Berhasil disalin')).catch(() => showToast(text));
    } else {
        showToast(label || 'Salin manual: ' + text);
    }
}

function showToast(msg) {
    const t = document.getElementById('copyToast');
    if (!t) return;
    t.textContent = msg;
    t.classList.add('show');
    clearTimeout(window.__toastTimer);
    window.__toastTimer = setTimeout(() => t.classList.remove('show'), 2200);
}

// Progressive reveal & animated progress bars / counters (one-shot, reduced-motion safe)
(function initMotion() {
    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const reveals = document.querySelectorAll('[data-reveal]');
    const bars = document.querySelectorAll('[data-bar-width]');
    const counters = document.querySelectorAll('[data-count]');

    if (prefersReduced || !('IntersectionObserver' in window)) {
        reveals.forEach(el => el.classList.add('is-visible'));
        bars.forEach(el => { el.style.width = el.dataset.barWidth; });
        return;
    }

    // Reveal immediately with CSS animation fallback so no section is ever stuck hidden.
    reveals.forEach(el => el.classList.add('is-visible'));
    setTimeout(() => {
        bars.forEach(el => { el.style.width = el.dataset.barWidth; });
    }, 180);

    counters.forEach(el => {
        const target = parseInt(el.dataset.count || '0', 10);
        const prefix = el.dataset.countPrefix || '';
        const suffix = el.dataset.countSuffix || '';
        const start = performance.now();
        const duration = 550;
        function step(now) {
            const p = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - p, 3);
            const val = Math.round(target * eased);
            el.textContent = prefix + val.toLocaleString('id-ID') + suffix;
            if (p < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    });

    if (window.location.hash) {
        const targetEl = document.querySelector(window.location.hash);
        if (targetEl && targetEl.tagName === 'DETAILS') {
            targetEl.open = true;
        }
    }
})();

function toggleSidebar() {
    const sidebar = document.getElementById('mainSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const btn = document.getElementById('menuToggleBtn');
    const isOpen = sidebar.classList.toggle('open');
    backdrop.classList.toggle('show', isOpen);
    if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
}

function openModal(id, triggerEl) {
    lastModalTrigger = triggerEl || document.activeElement;
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.add('open');
    const focusable = modal.querySelector('button, a[href], input, select, textarea');
    if (focusable) focusable.focus();
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.classList.remove('open');
    if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
        lastModalTrigger.focus();
    }
}

document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    document.querySelectorAll('.modal-backdrop.open').forEach(m => {
        m.classList.remove('open');
        if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
            lastModalTrigger.focus();
        }
    });
    const sidebar = document.getElementById('mainSidebar');
    if (sidebar && sidebar.classList.contains('open')) toggleSidebar();
});
</script>
@stack('scripts')
</body>
</html>
