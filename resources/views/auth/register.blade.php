<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun Keluarga · Rumah Belajar Anakku (RBA)</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-rba.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/rba-style.css') }}?v=12">
</head>
<body>
<div class="login-shell">
    <div class="login-left">
        <div class="login-left-top">
            <a href="{{ route('beranda') }}">
                <img src="{{ asset('images/logo-rba.png') }}" alt="Logo Rumah Belajar Anakku" width="80" height="52" style="height: 52px; width: auto;">
            </a>
            <a href="{{ route('beranda') }}" class="btn btn-outline btn-sm">Kembali ke Beranda</a>
        </div>

        <div style="text-align: center; margin: 24px 0;">
            <img src="{{ asset('images/login-illustration.svg') }}" alt="Ilustrasi siswa belajar bersama" width="360" height="270" style="width: 100%; max-width: 360px; height: auto; margin: 0 auto 24px;">
            <h1 style="font-size: 30px; font-weight: 800; color: var(--rba-text-heading); letter-spacing: -0.02em; margin-bottom: 10px;">
                Buat Akun Keluarga RBA
            </h1>
            <p style="font-size: 14.5px; color: var(--rba-text-secondary); max-width: 420px; margin: 0 auto;">
                Satu akun keluarga dapat menampung lebih dari satu anak. Akun baru dari halaman ini otomatis terdaftar sebagai akun Keluarga (Wali Murid).
            </p>
        </div>

        <div style="font-size: 12.5px; color: var(--rba-text-muted); text-align: center;">
            Rumah Belajar Anakku &middot; Sawangan Permai, Depok
        </div>
    </div>

    <div class="login-right">
        <div class="login-card">
            <div style="margin-bottom: 18px;">
                <span class="badge badge-info" style="margin-bottom: 10px;">Khusus Wali Murid</span>
                <h2 style="font-size: 26px; font-weight: 800; color: var(--rba-text-heading); margin-bottom: 4px;">Daftar Akun Baru</h2>
                <p style="font-size: 14px; color: var(--rba-text-muted);">Lengkapi data kontak wali untuk menerima tautan aktivasi dan notifikasi email.</p>
            </div>

            @if(!empty($selectedProgram))
                <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 12px; padding: 12px 14px; margin-bottom: 16px; font-size: 12.5px; color: var(--rba-text-heading);">
                    <strong>Program tersimpan: {{ $selectedProgram->nama_program }}</strong>
                    @if(!empty($selectedStudyClass))
                        <div>Kelas: {{ $selectedStudyClass->nama_kelas }} ({{ str_replace(':', '.', $selectedStudyClass->jam_mulai) }}-{{ str_replace(':', '.', $selectedStudyClass->jam_selesai) }} WIB)</div>
                    @endif
                    @if(!empty($selectedPeriode))
                        <div>Periode: {{ \App\Support\RbaPeriod::formatLabel($selectedPeriode) }}</div>
                    @endif
                    <span style="color: var(--rba-text-secondary); display: block; margin-top: 4px;">Setelah daftar dan aktivasi email, Anda langsung diarahkan mengisi data anak dan memilih jadwal kelas.</span>
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    @if($errors->count() === 1)
                        <span>{{ $errors->first() }}</span>
                    @else
                        <ul style="margin-left: 16px;">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            <form method="POST" action="{{ route('register.post') }}" id="registerForm">
                @csrf
                <div class="form-group">
                    <label for="nameInput">Nama Lengkap Wali *</label>
                    <input type="text" id="nameInput" name="name" value="{{ old('name') }}" placeholder="Contoh: Ibu Siti Aminah" autocomplete="name" required autofocus>
                    @error('name')<div class="helper-text error">{{ $message }}</div>@enderror
                </div>

                <div class="form-group">
                    <label for="emailInput">Email Aktif *</label>
                    <input type="email" id="emailInput" name="email" value="{{ old('email') }}" placeholder="contoh: ibu.siti@email.com" autocomplete="email" required>
                    <div class="helper-text info">Tautan aktivasi sekali pakai dan semua notifikasi dikirim ke email ini.</div>
                    @error('email')<div class="helper-text error">{{ $message }}</div>@enderror
                </div>

                <div class="form-group">
                    <label for="phoneInput">Nomor WhatsApp *</label>
                    <input type="tel" id="phoneInput" name="no_hp" value="{{ old('no_hp') }}" placeholder="0812xxxxxxxx" autocomplete="tel" maxlength="20" required>
                    @error('no_hp')<div class="helper-text error">{{ $message }}</div>@enderror
                </div>

                <div class="form-group">
                    <label for="passInput">Kata Sandi *</label>
                    <div style="position: relative;">
                        <input type="password" id="passInput" name="password" placeholder="Masukkan kata sandi" autocomplete="new-password" minlength="8" required style="padding-right: 78px;" oninput="checkPasswordMatch()">
                        <button type="button" onclick="togglePassword('passInput', 'togglePassBtn')" id="togglePassBtn" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: var(--rba-bg-banner); color: var(--rba-brand-primary); border: none; padding: 5px 10px; border-radius: 6px; font-size: 12px; font-weight: 600;">Lihat</button>
                    </div>
                    <div class="helper-text info" id="passwordLengthHint">Minimal 8 karakter</div>
                    @error('password')<div class="helper-text error">{{ $message }}</div>@enderror
                </div>

                <div class="form-group">
                    <label for="passConfirmInput">Konfirmasi Kata Sandi *</label>
                    <div style="position: relative;">
                        <input type="password" id="passConfirmInput" name="password_confirmation" placeholder="Ulangi kata sandi" autocomplete="new-password" minlength="8" required style="padding-right: 78px;" oninput="checkPasswordMatch()">
                        <button type="button" onclick="togglePassword('passConfirmInput', 'toggleConfirmBtn')" id="toggleConfirmBtn" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: var(--rba-bg-banner); color: var(--rba-brand-primary); border: none; padding: 5px 10px; border-radius: 6px; font-size: 12px; font-weight: 600;">Lihat</button>
                    </div>
                    <div class="helper-text error" id="passwordMismatchHint" style="display: none;">Kata sandi belum sama</div>
                </div>

                <div class="form-group">
                    <label for="refInput">Kode Referral Teman (Opsional)</label>
                    <input type="text" id="refInput" name="referral_code" value="{{ old('referral_code', request('ref')) }}" placeholder="Contoh: RBA-RATNA1" maxlength="24" style="text-transform: uppercase;">
                    <div class="helper-text">Dapatkan saldo potongan Rp 25.000 jika mendaftar dengan kode referral wali aktif.</div>
                </div>

                <label class="checkbox-row" for="acceptTerms">
                    <input type="checkbox" id="acceptTerms" name="accept_terms" value="1" {{ old('accept_terms') ? 'checked' : '' }} required>
                    <span>
                        Saya menyetujui
                        <button type="button" onclick="openDocModal('termsModal', this)" style="background: none; border: none; color: var(--rba-brand-primary); font-weight: 700; padding: 0; text-decoration: underline;">Ketentuan Layanan RBA (v2.0)</button>
                        dan
                        <button type="button" onclick="openDocModal('privacyModal', this)" style="background: none; border: none; color: var(--rba-brand-primary); font-weight: 700; padding: 0; text-decoration: underline;">kebijakan privasi</button>.
                    </span>
                </label>

                <button type="submit" class="btn btn-amber btn-lg btn-block">Daftar sebagai Wali Murid</button>
            </form>

            <div class="auth-switch-prompt">
                Sudah punya akun? <a href="{{ route('login') }}">Masuk di sini</a>
            </div>
        </div>
    </div>
</div>

<div class="modal-backdrop" id="termsModal" role="dialog" aria-modal="true" aria-labelledby="termsTitle" onclick="if (event.target === this) closeDocModal('termsModal')">
    <div class="modal-card wide">
        <div class="modal-header">
            <h3 id="termsTitle" style="font-size: 19px; font-weight: 700; color: var(--rba-text-heading);">Ketentuan Layanan RBA (v2.0)</h3>
            <button type="button" class="modal-close" onclick="closeDocModal('termsModal')" aria-label="Tutup ketentuan">&times;</button>
        </div>
        <div style="font-size: 13.5px; line-height: 1.7; color: var(--rba-text-primary); white-space: pre-line; background: var(--rba-bg-subtle); padding: 16px; border-radius: 12px; border: 1px solid var(--rba-border-default);">{{ $termsText }}</div>
        <div class="modal-footer">
            <button type="button" class="btn btn-primary" onclick="closeDocModal('termsModal')">Kembali ke Formulir</button>
        </div>
    </div>
</div>

<div class="modal-backdrop" id="privacyModal" role="dialog" aria-modal="true" aria-labelledby="privacyTitle" onclick="if (event.target === this) closeDocModal('privacyModal')">
    <div class="modal-card wide">
        <div class="modal-header">
            <h3 id="privacyTitle" style="font-size: 19px; font-weight: 700; color: var(--rba-text-heading);">Kebijakan Privasi RBA</h3>
            <button type="button" class="modal-close" onclick="closeDocModal('privacyModal')" aria-label="Tutup kebijakan privasi">&times;</button>
        </div>
        <div style="font-size: 13.5px; line-height: 1.7; color: var(--rba-text-primary); white-space: pre-line; background: var(--rba-bg-subtle); padding: 16px; border-radius: 12px; border: 1px solid var(--rba-border-default);">{{ $privacyText ?? \App\Models\AppSetting::privacyText() }}</div>
        <div class="modal-footer">
            <button type="button" class="btn btn-primary" onclick="closeDocModal('privacyModal')">Kembali ke Formulir</button>
        </div>
    </div>
</div>

<script>
let lastDocTrigger = null;

function togglePassword(inputId, btnId) {
    const input = document.getElementById(inputId);
    const btn = document.getElementById(btnId);
    const showing = input.type === 'text';
    input.type = showing ? 'password' : 'text';
    btn.textContent = showing ? 'Lihat' : 'Tutup';
}

function checkPasswordMatch() {
    const p1 = document.getElementById('passInput').value;
    const p2 = document.getElementById('passConfirmInput').value;
    const hint = document.getElementById('passwordMismatchHint');
    hint.style.display = (p2.length > 0 && p1 !== p2) ? 'block' : 'none';
}

function openDocModal(id, trigger) {
    lastDocTrigger = trigger || document.activeElement;
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.add('open');
    const focusable = el.querySelector('button');
    if (focusable) focusable.focus();
}

function closeDocModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
    if (lastDocTrigger && typeof lastDocTrigger.focus === 'function') {
        lastDocTrigger.focus();
    }
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeDocModal('termsModal');
        closeDocModal('privacyModal');
    }
});
</script>
</body>
</html>
