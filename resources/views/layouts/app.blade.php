<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rumah Belajar Anakku (RBA) · Portal Manajemen Bimbel</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=9">
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar()"></div>

<div class="app-shell">
    <aside class="sidebar" id="mainSidebar" aria-label="Navigasi Portal">
        <div class="sidebar-brand">
            <a href="{{ route('beranda') }}">
                <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" class="rba-logo-sidebar">
            </a>
            @auth
                <span class="sidebar-role-caption">
                    @if(auth()->user()->isPemilik())
                        Portal Pemilik
                    @else
                        Portal Wali Murid
                    @endif
                </span>
            @endauth
        </div>

        <nav class="sidebar-nav">
            @auth
                @if(auth()->user()->isPemilik())
                    <div class="sidebar-section-label">Utama</div>
                    <a href="{{ route('pemilik.dashboard') }}" class="nav-link {{ request()->routeIs('pemilik.dashboard') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>
                        <span>Dashboard</span>
                    </a>

                    <div class="sidebar-section-label">Data Master</div>
                    <a href="{{ route('pemilik.students.index') }}" class="nav-link {{ request()->routeIs('pemilik.students.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        <span>Data Siswa</span>
                    </a>
                    <a href="{{ route('pemilik.programs.index') }}" class="nav-link {{ request()->routeIs('pemilik.programs.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                        <span>Program &amp; Tarif</span>
                    </a>
                    <a href="{{ route('pemilik.classes.index') }}" class="nav-link {{ request()->routeIs('pemilik.classes.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                        <span>Kelas &amp; Kuota</span>
                    </a>

                    <div class="sidebar-section-label">Transaksi &amp; Laporan</div>
                    <a href="{{ route('pemilik.enrollments.index') }}" class="nav-link {{ request()->routeIs('pemilik.enrollments.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><polyline points="16 11 18 13 22 9"/></svg>
                        <span>Penempatan Kelas</span>
                    </a>
                    <a href="{{ route('pemilik.billings.index') }}" class="nav-link {{ request()->routeIs('pemilik.billings.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        <span>Tagihan Bulanan</span>
                    </a>
                    <a href="{{ route('pemilik.verifikasi') }}" class="nav-link {{ request()->routeIs('pemilik.verifikasi*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        <span>Verifikasi Pembayaran</span>
                    </a>
                    <a href="{{ route('pemilik.reports.index') }}" class="nav-link {{ request()->routeIs('pemilik.reports.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        <span>Laporan Keuangan</span>
                    </a>

                    <div class="sidebar-section-label">Akun &amp; Publik</div>
                    <a href="{{ route('pemilik.users.index') }}" class="nav-link {{ request()->routeIs('pemilik.users.*') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 2l8 4v6c0 5.5-3.8 9.7-8 11-4.2-1.3-8-5.5-8-11V6l8-4z"/></svg>
                        <span>Kelola Akun</span>
                    </a>

                @elseif(auth()->user()->isWali())
                    <div class="sidebar-section-label">Menu Wali Murid</div>
                    <a href="{{ route('wali.dashboard') }}" class="nav-link {{ request()->routeIs('wali.dashboard') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                        <span>Progress &amp; Jadwal Anak</span>
                    </a>
                    <a href="{{ route('wali.daftar') }}" class="nav-link {{ request()->routeIs('wali.daftar') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <span>Daftar Program Baru</span>
                    </a>
                    <a href="{{ route('wali.tagihan') }}" class="nav-link {{ request()->routeIs('wali.tagihan') ? 'active' : '' }}">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        <span>Tagihan &amp; Bukti Bayar</span>
                    </a>
                @endif
            @endauth

            <a href="{{ route('beranda') }}" class="nav-link">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                <span>Beranda Publik</span>
            </a>
        </nav>

        <div class="sidebar-bottom">
            <div class="sidebar-location">
                Lokasi Bimbel
                <strong>Sawangan Permai, Depok</strong>
            </div>
            @auth
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="sidebar-logout-btn">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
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
                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <div>
                    <div class="topbar-title">Rumah Belajar Anakku (RBA)</div>
                    <div class="topbar-loc">{{ now()->translatedFormat('l, d F Y') }} &middot; Sawangan Permai, Depok</div>
                </div>
            </div>

            <div class="topbar-user">
                @auth
                    <div class="avatar-circle">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</div>
                    <div style="line-height: 1.25;">
                        <div style="font-size: 13.5px; font-weight: 700; color: var(--rba-text-primary);">{{ auth()->user()->name }}</div>
                        <span class="role-chip">{{ auth()->user()->isPemilik() ? 'Pemilik' : 'Wali Murid' }}</span>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm">Keluar</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn btn-navy btn-sm">Masuk</a>
                @endauth
            </div>
        </header>

        <main class="content">
            @if(session('success'))
                <div class="alert alert-success" role="status">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <span>{{ session('success') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger" role="alert">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <span>{{ session('error') }}</span>
                </div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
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

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('mainSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const btn = document.getElementById('menuToggleBtn');
    const isOpen = sidebar.classList.toggle('open');
    backdrop.classList.toggle('show', isOpen);
    if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        const sidebar = document.getElementById('mainSidebar');
        if (sidebar && sidebar.classList.contains('open')) toggleSidebar();
    }
});
</script>
</body>
</html>
