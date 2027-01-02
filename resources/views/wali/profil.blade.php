@extends('layouts.app')
@section('title', 'Profil · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Profil &amp; Data Anak</h1>
        <p class="page-sub">Kelola kontak orang tua, ubah atau hapus profil anak, atur kata sandi, dan kirim ulasan layanan RBA.</p>
    </div>
</div>

<div class="grid-2" style="margin-bottom: 24px;">
    <div class="card">
        <h2 class="card-title" style="margin-bottom: 14px;">Kontak Wali Murid</h2>
        <form method="POST" action="{{ route('wali.profil.update') }}">
            @csrf
            <div class="form-group">
                <label for="profName">Nama Lengkap Wali *</label>
                <input type="text" id="profName" name="name" value="{{ old('name', $user->name) }}" required>
            </div>
            <div class="form-group">
                <label for="profEmail">Email Terverifikasi</label>
                <input type="email" id="profEmail" value="{{ $user->email }}" disabled>
                <div class="helper-text">Perubahan alamat email akses memerlukan verifikasi ulang melalui Pemilik RBA.</div>
            </div>
            <div class="form-group">
                <label for="profPhone">Nomor WhatsApp *</label>
                <input type="tel" id="profPhone" name="no_hp" value="{{ old('no_hp', $user->no_hp) }}" required>
            </div>
            <button type="submit" class="btn btn-primary">Simpan Kontak</button>
        </form>
    </div>

    <div class="card">
        <h2 class="card-title" style="margin-bottom: 14px;">Ubah Kata Sandi</h2>
        <form method="POST" action="{{ route('wali.profil.password') }}">
            @csrf
            <div class="form-group">
                <label for="curPass">Kata Sandi Saat Ini *</label>
                <input type="password" id="curPass" name="current_password" required>
            </div>
            <div class="form-group">
                <label for="newPass">Kata Sandi Baru *</label>
                <input type="password" id="newPass" name="password" minlength="8" required oninput="checkProfilPass()">
                <div class="helper-text info">Minimal 8 karakter</div>
            </div>
            <div class="form-group">
                <label for="newPassConfirm">Konfirmasi Kata Sandi Baru *</label>
                <input type="password" id="newPassConfirm" name="password_confirmation" minlength="8" required oninput="checkProfilPass()">
                <div class="helper-text error" id="profilMismatchHint" style="display: none;">Kata sandi belum sama</div>
            </div>
            <button type="submit" class="btn btn-navy">Perbarui Kata Sandi</button>
        </form>
    </div>
</div>

<div class="card" id="tambah-anak" style="margin-bottom: 24px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">Daftar Anak di Akun Keluarga ({{ $students->count() }})</h2>
            <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Satu akun keluarga dapat memiliki lebih dari satu anak. Sekolah dapat dikosongkan bila belum bersekolah.</p>
        </div>
    </div>

    <div class="grid-2" style="margin-bottom: 18px;">
        @forelse($students as $st)
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 14px 16px;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap;">
                    <div>
                        <strong class="text-navy">{{ $st->nama_siswa }}</strong>
                        @if(!$st->status_aktif)
                            <span class="badge badge-neutral" style="height: 20px; font-size: 10.5px; margin-left: 6px;">Nonaktif</span>
                        @endif
                        <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 2px;">
                            {{ $st->nis }} &middot; {{ $st->jenjang }} &middot; {{ $st->asal_sekolah ?: 'Belum bersekolah / biMBA' }}
                        </div>
                        @if($st->tanggal_lahir)
                            <div style="font-size: 12px; color: var(--rba-text-muted);">Lahir: {{ $st->tanggal_lahir->translatedFormat('d M Y') }} &middot; SPP tgl {{ $st->tanggal_gajian_ortu }}</div>
                        @endif
                    </div>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        @if($st->status_aktif)
                            <a href="{{ route('wali.daftar', ['student_id' => $st->id]) }}" class="btn btn-outline btn-sm">Pilih Kelas</a>
                        @endif
                        @if(($st->billings_count ?? 0) === 0 && ($st->active_enrollments_count ?? 0) === 0)
                            <form method="POST" action="{{ route('wali.profil.child.destroy', $st) }}" onsubmit="return confirm('Hapus profil {{ $st->nama_siswa }} dari daftar?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                            </form>
                        @elseif($st->status_aktif && ($st->unpaid_billings_count ?? 0) === 0)
                            <form method="POST" action="{{ route('wali.profil.child.deactivate', $st) }}" onsubmit="return confirm('Nonaktifkan {{ $st->nama_siswa }}? Riwayat kuitansi tetap tersimpan dan SPP berikutnya berhenti.')">
                                @csrf
                                <button type="submit" class="btn btn-danger-soft btn-sm">Nonaktifkan</button>
                            </form>
                        @endif
                    </div>
                </div>

                <details style="margin-top: 10px;">
                    <summary style="cursor: pointer; font-size: 12.5px; font-weight: 700; color: var(--rba-brand-primary);">Edit Profil Anak</summary>
                    <form method="POST" action="{{ route('wali.profil.child.update', $st) }}" style="margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--rba-border-default);">
                        @csrf
                        @method('PUT')
                        <div class="form-grid" style="gap: 10px;">
                            <div>
                                <label style="font-size: 12px;">Nama Lengkap *</label>
                                <input type="text" name="nama_siswa" value="{{ $st->nama_siswa }}" required style="height: 36px; font-size: 13px;">
                            </div>
                            <div>
                                <label style="font-size: 12px;">Tanggal Lahir *</label>
                                <input type="date" name="tanggal_lahir" value="{{ $st->tanggal_lahir?->toDateString() }}" max="{{ now()->toDateString() }}" required style="height: 36px; font-size: 13px;">
                            </div>
                            <div>
                                <label style="font-size: 12px;">Jenjang *</label>
                                <select name="jenjang" required style="height: 36px; font-size: 13px;">
                                    @foreach(['Bimba' => 'biMBA', 'SD' => 'SD', 'SMP' => 'SMP', 'SMA' => 'SMA'] as $jk => $jl)
                                        <option value="{{ $jk }}" {{ $st->jenjang === $jk ? 'selected' : '' }}>{{ $jl }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="font-size: 12px;">Asal Sekolah</label>
                                <input type="text" name="asal_sekolah" value="{{ $st->asal_sekolah }}" style="height: 36px; font-size: 13px;">
                            </div>
                            <div>
                                <label style="font-size: 12px;">Tanggal Bayar Bulanan *</label>
                                <select name="tanggal_gajian_ortu" required style="height: 36px; font-size: 13px;">
                                    @foreach(['1', '5', '25', '28'] as $tgl)
                                        <option value="{{ $tgl }}" {{ (string) $st->tanggal_gajian_ortu === $tgl ? 'selected' : '' }}>Tanggal {{ $tgl }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="font-size: 12px;">Alamat</label>
                                <input type="text" name="alamat" value="{{ $st->alamat }}" style="height: 36px; font-size: 13px;">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm" style="margin-top: 10px;">Simpan Perubahan</button>
                    </form>
                </details>
            </div>
        @empty
            <div class="empty-state" style="grid-column: 1 / -1;"><strong>Belum ada anak terdaftar</strong>Isi formulir di bawah untuk menambahkan profil anak pertama.</div>
        @endforelse
    </div>

    <div style="border-top: 1px solid var(--rba-border-default); padding-top: 18px;">
        <h3 style="font-size: 15.5px; font-weight: 700; color: var(--rba-text-heading); margin-bottom: 12px;">+ Tambah Profil Anak Baru</h3>
        <form method="POST" action="{{ route('wali.profil.child.store') }}">
            @csrf
            <div class="form-grid">
                <div>
                    <label for="childName">Nama Lengkap Anak *</label>
                    <input type="text" id="childName" name="nama_siswa" value="{{ old('nama_siswa') }}" placeholder="Nama lengkap anak" required>
                </div>
                <div>
                    <label for="childDob">Tanggal Lahir *</label>
                    <input type="date" id="childDob" name="tanggal_lahir" value="{{ old('tanggal_lahir') }}" max="{{ now()->toDateString() }}" required>
                </div>
                <div>
                    <label for="childJenjang">Jenjang *</label>
                    <select id="childJenjang" name="jenjang" required>
                        <option value="" disabled {{ old('jenjang') ? '' : 'selected' }}>-- Pilih Jenjang --</option>
                        <option value="Bimba" {{ old('jenjang') === 'Bimba' ? 'selected' : '' }}>biMBA</option>
                        <option value="SD" {{ old('jenjang') === 'SD' ? 'selected' : '' }}>SD</option>
                        <option value="SMP" {{ old('jenjang') === 'SMP' ? 'selected' : '' }}>SMP</option>
                        <option value="SMA" {{ old('jenjang') === 'SMA' ? 'selected' : '' }}>SMA</option>
                    </select>
                </div>
                <div>
                    <label for="childSchool">Asal Sekolah (Opsional)</label>
                    <input type="text" id="childSchool" name="asal_sekolah" value="{{ old('asal_sekolah') }}" placeholder="Kosongkan jika belum bersekolah">
                </div>
                <div>
                    <label for="childPayday">Tanggal Bayar Bulanan *</label>
                    <select id="childPayday" name="tanggal_gajian_ortu" required>
                        <option value="1">Tanggal 1</option>
                        <option value="5">Tanggal 5</option>
                        <option value="25">Tanggal 25</option>
                        <option value="28">Tanggal 28</option>
                    </select>
                </div>
                <div>
                    <label for="childAddr">Alamat (Wajib jika Home Visit)</label>
                    <input type="text" id="childAddr" name="alamat" value="{{ old('alamat') }}" placeholder="Alamat rumah">
                </div>
            </div>
            <button type="submit" class="btn btn-amber" style="margin-top: 14px;">Simpan Profil Anak</button>
        </form>
    </div>
</div>

<div class="grid-2" style="margin-bottom: 24px;">
    <div class="card">
        <h2 class="card-title" style="margin-bottom: 6px;">Kode Referral Keluarga</h2>
        <p style="font-size: 13px; color: var(--rba-text-secondary); margin-bottom: 12px;">Ajak teman mendaftar memakai kode ini. Saldo potongan otomatis bertambah Rp 25.000 saat tagihan pertamanya Lunas.</p>
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; background: var(--rba-bg-banner); border: 1px dashed var(--rba-brand-primary); border-radius: 12px; padding: 12px 16px; margin-bottom: 10px;">
            <strong class="text-navy" style="font-size: 18px;">{{ $user->referral_code }}</strong>
            <button type="button" class="btn btn-primary btn-sm" onclick="copyWithToast('{{ $user->referral_code }}', 'Kode referral disalin!')">Salin</button>
        </div>
        <div style="font-size: 12.5px; color: var(--rba-text-secondary);">
            Saldo tersedia: <strong class="text-green tabular">Rp {{ number_format((int) $user->referral_credit, 0, ',', '.') }}</strong> &middot; Teman bergabung: <strong>{{ $referredUsersCount }}</strong>
        </div>
    </div>

    <div class="card">
        <h2 class="card-title" style="margin-bottom: 6px;">Ulasan Layanan RBA</h2>
        @if($canWriteTestimonial)
            <p style="font-size: 12.5px; color: var(--rba-text-muted); margin-bottom: 10px;">Bagikan pengalaman Anda. Pemilik akan meninjau sebelum menampilkannya di halaman utama website.</p>
            <form method="POST" action="{{ route('wali.profil.testimonial.store') }}">
                @csrf
                <div class="form-grid" style="margin-bottom: 10px;">
                    <div>
                        <label for="testiStudent">Profil Anak</label>
                        <select id="testiStudent" name="student_id">
                            @foreach($students as $st)
                                <option value="{{ $st->id }}" {{ $myTestimonial && $myTestimonial->student_id === $st->id ? 'selected' : '' }}>{{ $st->nama_siswa }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="testiRating">Rating *</label>
                        <select id="testiRating" name="rating" required>
                            @for($r = 5; $r >= 1; $r--)
                                <option value="{{ $r }}" {{ ($myTestimonial->rating ?? 5) === $r ? 'selected' : '' }}>{{ $r }} Bintang</option>
                            @endfor
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <textarea name="isi" rows="2" required minlength="15" placeholder="Tulis pengalaman belajar anak Anda di RBA...">{{ old('isi', $myTestimonial->isi ?? '') }}</textarea>
                </div>
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <button type="submit" class="btn btn-primary btn-sm">{{ $myTestimonial ? 'Perbarui Ulasan' : 'Kirim Ulasan' }}</button>
                    @if($myTestimonial)
                        <span class="badge {{ $myTestimonial->is_published ? 'badge-lunas' : 'badge-belum_lunas' }}">
                            {{ $myTestimonial->is_published ? 'Tampil di Website' : 'Menunggu Moderasi' }}
                        </span>
                    @endif
                </div>
            </form>
        @else
            <div class="empty-state" style="padding: 18px 12px;">Fitur ulasan terbuka setelah memiliki minimal 1 kelas aktif atau tagihan Lunas.</div>
        @endif
    </div>
</div>

<div class="card">
    <h2 class="card-title" style="margin-bottom: 4px;">Riwayat Email Notifikasi Akun Anda</h2>
    <p style="font-size: 12px; color: var(--rba-text-muted); margin-bottom: 12px;">
        Status <strong>Terkirim</strong> berarti email sudah dikirim oleh sistem. Status <strong>Mode Uji</strong> berarti notifikasi belum dikirim ke Gmail asli.
    </p>
    @forelse($emailLogs as $log)
        <div style="padding: 10px 14px; background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
            <div>
                <strong style="font-size: 13px; color: var(--rba-text-heading);">{{ $log->subject }}</strong>
                <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $log->created_at->translatedFormat('d M Y · H.i') }} WIB &middot; {{ $log->recipient_email }}</div>
            </div>
            <span class="badge {{ $log->status === 'sent' ? 'badge-lunas' : 'badge-ditolak' }}">
                {{ $log->status === 'sent' ? ((trim((string) config('services.google_script_mail.url', '')) !== '' || trim((string) config('services.brevo.api_key', '')) !== '' || !in_array(config('mail.default'), ['log', 'array'], true)) ? 'Terkirim' : 'Mode Uji') : 'Gagal' }}
            </span>
        </div>
    @empty
        <div class="empty-state" style="padding: 20px;">Belum ada riwayat email notifikasi.</div>
    @endforelse
</div>
@endsection

@push('scripts')
<script>
function checkProfilPass() {
    const p1 = document.getElementById('newPass').value;
    const p2 = document.getElementById('newPassConfirm').value;
    document.getElementById('profilMismatchHint').style.display = (p2.length > 0 && p1 !== p2) ? 'block' : 'none';
}
</script>
@endpush
