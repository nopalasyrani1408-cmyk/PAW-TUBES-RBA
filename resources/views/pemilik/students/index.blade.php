@extends('layouts.app')
@section('title', 'Siswa · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Data Siswa</h1>
        <p class="page-sub">Cari keluarga berdasarkan email atau NIS, bantu pendaftaran (masuk antrean persetujuan), undang keluarga baru, atau catat siswa berhenti.</p>
    </div>
    <div class="tab-strip">
        <a href="{{ route('pemilik.students.index') }}" class="active">Data Siswa</a>
        <a href="{{ route('pemilik.users.index') }}">Akun Pengguna</a>
    </div>
</div>

@if(session('demo_invitation_url'))
    <div class="alert alert-success" role="status" style="flex-direction: column; align-items: flex-start; gap: 6px;">
        <strong>Pratinjau Tautan Undangan Keluarga (Mode Lokal):</strong>
        <a href="{{ session('demo_invitation_url') }}" style="text-decoration: underline; word-break: break-all;">{{ session('demo_invitation_url') }}</a>
    </div>
@endif

<details class="add-panel" id="bantu-daftar">
    <summary>
        <span>+ Daftarkan Siswa / Undang Wali Baru</span>
    </summary>
    <div class="add-panel-body">
        <p style="font-size: 13px; color: var(--rba-text-secondary); margin-bottom: 14px;">
            Masukkan email wali. Jika belum terdaftar, sistem mengirim tautan undangan aktivasi email dan menyimpan pilihan sebagai <strong>Draf</strong> (tidak memotong kuota). Jika akun sudah aktif, pengajuan masuk ke antrean <strong>Menunggu Persetujuan</strong> (tidak otomatis disetujui).
        </p>
        <form method="POST" action="{{ route('pemilik.students.assist') }}">
            @csrf
            <div class="form-grid">
                <div>
                    <label for="assistEmail">Email Wali *</label>
                    <input type="email" id="assistEmail" name="email_wali" value="{{ old('email_wali') }}" placeholder="contoh: wali1@rba.com atau baru@email.com" required>
                </div>
                <div>
                    <label for="assistWaliName">Nama Wali *</label>
                    <input type="text" id="assistWaliName" name="nama_wali" value="{{ old('nama_wali') }}" placeholder="Nama orang tua / wali" required>
                </div>
                <div>
                    <label for="assistWa">No. WhatsApp Wali *</label>
                    <input type="text" id="assistWa" name="no_wa_wali" value="{{ old('no_wa_wali') }}" placeholder="0812xxxxxxxx" required>
                </div>
                <div>
                    <label for="assistExistingStudent">Siswa Lama (Opsional)</label>
                    <select id="assistExistingStudent" name="student_id">
                        <option value="">-- Atau isi anak baru di samping --</option>
                        @foreach($students as $st)
                            <option value="{{ $st->id }}">{{ $st->nama_siswa }} ({{ $st->nis }} · {{ $st->wali->email ?? 'tanpa akun' }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="assistChildName">Nama Anak Baru</label>
                    <input type="text" id="assistChildName" name="nama_siswa" value="{{ old('nama_siswa') }}" placeholder="Isi jika anak belum terdaftar">
                </div>
                <div>
                    <label for="assistDob">Tanggal Lahir Anak</label>
                    <input type="date" id="assistDob" name="tanggal_lahir" value="{{ old('tanggal_lahir') }}" max="{{ now()->toDateString() }}">
                </div>
                <div>
                    <label for="assistJenjang">Jenjang</label>
                    <select id="assistJenjang" name="jenjang">
                        <option value="Bimba">biMBA</option>
                        <option value="SD">SD</option>
                        <option value="SMP" selected>SMP</option>
                        <option value="SMA">SMA</option>
                    </select>
                </div>
                <div>
                    <label for="assistProgram">Program Belajar *</label>
                    <select id="assistProgram" name="program_id" required>
                        @foreach($programs as $p)
                            <option value="{{ $p->id }}">{{ $p->nama_program }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="assistClass">Jadwal Kelas Pilihan</label>
                    <select id="assistClass" name="study_class_id">
                        <option value="">-- Penawaran / Tentukan di Antrean --</option>
                        @foreach($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->nama_kelas }} (Sisa {{ $c->availableSeatsCount() }}/{{ $c->kuota_maks }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="assistPeriode">Periode</label>
                    <input type="month" id="assistPeriode" name="periode_bulan" value="{{ old('periode_bulan', now()->addMonth()->format('Y-m')) }}">
                </div>
            </div>
            <button type="submit" class="btn btn-amber" style="margin-top: 14px;">Kirim ke Antrean / Undang Keluarga</button>
        </form>
    </div>
</details>

<details class="add-panel">
    <summary><span>+ Tambah Siswa</span><span class="text-muted" style="font-size: 12.5px; font-weight: 600;">Buka / Tutup</span></summary>
    <div class="add-panel-body">
        <form method="POST" action="{{ route('pemilik.students.store') }}">
            @csrf
            <div class="form-grid">
                <div><label>Nama Siswa *</label><input type="text" name="nama_siswa" placeholder="Nama lengkap siswa" required></div>
                <div><label>Tanggal Lahir</label><input type="date" name="tanggal_lahir" max="{{ now()->toDateString() }}"></div>
                <div><label>Jenjang *</label><select name="jenjang" required><option value="Bimba">biMBA</option><option value="SD">SD</option><option value="SMP">SMP</option><option value="SMA">SMA</option></select></div>
                <div><label>Asal Sekolah</label><input type="text" name="asal_sekolah" placeholder="Kosongkan jika belum sekolah"></div>
                <div><label>Nama Orang Tua *</label><input type="text" name="nama_ortu" placeholder="Nama orang tua / wali" required></div>
                <div><label>No. WA Orang Tua *</label><input type="text" name="no_wa_ortu" placeholder="0812xxxxxxxx" required></div>
                <div><label>Tanggal Bayar Bulanan *</label><select name="tanggal_gajian_ortu"><option value="25">Tanggal 25</option><option value="28">Tanggal 28</option><option value="1" selected>Tanggal 1</option><option value="5">Tanggal 5</option></select></div>
                <div><label>Akun Portal Keluarga</label><select name="user_id"><option value="">-- Tanpa Akun --</option>@foreach($walis as $w)<option value="{{ $w->id }}">{{ $w->name }} ({{ $w->email }})</option>@endforeach</select></div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top: 14px;">Simpan Data Siswa</button>
        </form>
    </div>
</details>

<form method="GET" action="{{ route('pemilik.students.index') }}" class="card" style="margin-bottom: 20px;">
    <div class="form-grid">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama siswa, NIS, orang tua, atau email wali">
        <select name="jenjang" aria-label="Filter jenjang">
            <option value="">Semua Jenjang</option>
            <option value="Bimba" {{ request('jenjang') == 'Bimba' ? 'selected' : '' }}>biMBA</option>
            <option value="SD" {{ request('jenjang') == 'SD' ? 'selected' : '' }}>SD</option>
            <option value="SMP" {{ request('jenjang') == 'SMP' ? 'selected' : '' }}>SMP</option>
            <option value="SMA" {{ request('jenjang') == 'SMA' ? 'selected' : '' }}>SMA</option>
        </select>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">Cari</button>
            <a href="{{ route('pemilik.students.index') }}" class="btn btn-outline">Reset</a>
        </div>
    </div>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>NIS</th>
                <th>Siswa &amp; Status</th>
                <th>Jenjang &amp; Sekolah</th>
                <th>Orang Tua &amp; Email</th>
                <th>Tagihan Aktif</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($students as $s)
            <tr>
                <td><span class="code-chip">{{ $s->nis }}</span></td>
                <td>
                    <div class="cell-student">
                        <div class="mini-avatar">{{ strtoupper(substr($s->nama_siswa, 0, 1)) }}</div>
                        <div>
                            <strong class="text-navy">{{ $s->nama_siswa }}</strong>
                            <div>
                                <span class="badge {{ $s->status_aktif && !$s->berhenti_at ? 'badge-lunas' : 'badge-berhenti' }}" style="height: 22px; font-size: 11px;">
                                    {{ $s->status_aktif && !$s->berhenti_at ? 'Aktif' : 'Berhenti' }}
                                </span>
                            </div>
                        </div>
                    </div>
                </td>
                <td>
                    <span class="badge {{ $s->jenjang === 'Bimba' ? 'badge-belum_lunas' : 'badge-info' }}">{{ $s->jenjang }}</span>
                    <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 4px;">{{ $s->asal_sekolah ?? 'Belum bersekolah / biMBA' }}</div>
                </td>
                <td>
                    <div style="font-weight: 600;">{{ $s->nama_ortu }}</div>
                    <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $s->wali->email ?? 'Belum ditautkan' }} &middot; {{ $s->no_wa_ortu }}</div>
                </td>
                <td>
                    @if($s->activeUnpaidBillings->isNotEmpty())
                        <span class="badge badge-belum_lunas">{{ $s->activeUnpaidBillings->count() }} Belum Lunas</span>
                    @else
                        <span class="badge badge-lunas">Bebas Tagihan</span>
                    @endif
                </td>
                <td>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <details>
                            <summary class="btn btn-outline btn-sm" style="display: inline-flex;">Edit</summary>
                            <form method="POST" action="{{ route('pemilik.students.update', $s) }}" style="margin-top: 8px; min-width: 240px; display: flex; flex-direction: column; gap: 6px;">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="user_id" value="{{ $s->user_id }}">
                                <input type="hidden" name="status_aktif" value="{{ $s->status_aktif ? '1' : '0' }}">
                                <input type="text" name="nama_siswa" value="{{ $s->nama_siswa }}" required style="height: 34px; font-size: 12px;">
                                <input type="date" name="tanggal_lahir" value="{{ $s->tanggal_lahir?->toDateString() }}" max="{{ now()->toDateString() }}" style="height: 34px; font-size: 12px;">
                                <select name="jenjang" required style="height: 34px; font-size: 12px;">
                                    @foreach(['Bimba' => 'biMBA', 'SD' => 'SD', 'SMP' => 'SMP', 'SMA' => 'SMA'] as $jk => $jl)
                                        <option value="{{ $jk }}" {{ $s->jenjang === $jk ? 'selected' : '' }}>{{ $jl }}</option>
                                    @endforeach
                                </select>
                                <input type="text" name="asal_sekolah" value="{{ $s->asal_sekolah }}" placeholder="Asal sekolah" style="height: 34px; font-size: 12px;">
                                <input type="text" name="nama_ortu" value="{{ $s->nama_ortu }}" required style="height: 34px; font-size: 12px;">
                                <input type="text" name="no_wa_ortu" value="{{ $s->no_wa_ortu }}" required style="height: 34px; font-size: 12px;">
                                <select name="tanggal_gajian_ortu" required style="height: 34px; font-size: 12px;">
                                    @foreach(['1', '5', '25', '28'] as $tgl)
                                        <option value="{{ $tgl }}" {{ (string) $s->tanggal_gajian_ortu === $tgl ? 'selected' : '' }}>Tgl {{ $tgl }}</option>
                                    @endforeach
                                </select>
                                <input type="text" name="alamat" value="{{ $s->alamat }}" placeholder="Alamat" style="height: 34px; font-size: 12px;">
                                <button type="submit" class="btn btn-primary btn-sm">Simpan Data</button>
                            </form>
                        </details>
                        @if($s->certificates->isNotEmpty())
                            <a href="{{ route('pemilik.certificate.show', $s->certificates->first()) }}" target="_blank" class="btn btn-soft btn-sm">Lihat Sertifikat</a>
                        @endif
                        @if($s->status_aktif && !$s->berhenti_at)
                            <details>
                                <summary class="btn btn-soft btn-sm" style="display: inline-flex;">Rapor</summary>
                                <form method="POST" action="{{ route('pemilik.students.rapor.store', $s) }}" style="margin-top: 8px; min-width: 240px; display: flex; flex-direction: column; gap: 6px;">
                                    @csrf
                                    <select name="study_class_id" style="height: 34px; font-size: 12px;">
                                        <option value="">Umum / Tanpa Kelas</option>
                                        @foreach($s->enrollments->whereIn('status', ['aktif', 'disetujui']) as $enrOpt)
                                            @if($enrOpt->studyClass)
                                                <option value="{{ $enrOpt->studyClass->id }}">{{ $enrOpt->studyClass->nama_kelas }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                    <input type="month" name="periode_bulan" value="{{ now()->format('Y-m') }}" required style="height: 34px; font-size: 12px;">
                                    <input type="number" name="nilai_rata" min="0" max="100" placeholder="Skor (0-100, opsional)" style="height: 34px; font-size: 12px;">
                                    <select name="pemahaman" required style="height: 34px; font-size: 12px;">
                                        <option value="Sangat Baik">Sangat Baik</option>
                                        <option value="Baik" selected>Baik</option>
                                        <option value="Cukup">Cukup</option>
                                        <option value="Perlu Pendampingan">Perlu Pendampingan</option>
                                    </select>
                                    <input type="text" name="catatan_tentor" placeholder="Catatan perkembangan (wajib)" required style="height: 34px; font-size: 12px;">
                                    <input type="text" name="rekomendasi_rumah" placeholder="Saran latihan di rumah" style="height: 34px; font-size: 12px;">
                                    <button type="submit" class="btn btn-primary btn-sm">Simpan Rapor</button>
                                </form>
                            </details>
                            <details>
                                <summary class="btn btn-outline btn-sm" style="display: inline-flex;">Sertifikat</summary>
                                <form method="POST" action="{{ route('pemilik.students.certificate.store', $s) }}" style="margin-top: 8px; min-width: 230px; display: flex; flex-direction: column; gap: 6px;">
                                    @csrf
                                    <select name="program_id" style="height: 34px; font-size: 12px;">
                                        <option value="">Umum</option>
                                        @foreach($programs as $pOpt)
                                            <option value="{{ $pOpt->id }}">{{ $pOpt->nama_program }}</option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="judul_pencapaian" placeholder="Misal: Lulus Calistung" required style="height: 34px; font-size: 12px;">
                                    <input type="text" name="periode_label" value="{{ now()->translatedFormat('F Y') }}" required style="height: 34px; font-size: 12px;">
                                    <button type="submit" class="btn btn-amber btn-sm">Terbitkan</button>
                                </form>
                            </details>
                            <details>
                                <summary class="btn btn-outline btn-sm" style="display: inline-flex;">Berhenti</summary>
                                <form method="POST" action="{{ route('pemilik.students.stop', $s) }}" style="margin-top: 8px; min-width: 220px; display: flex; flex-direction: column; gap: 6px;">
                                    @csrf
                                    <input type="date" name="berhenti_at" value="{{ now()->toDateString() }}" required style="height: 34px; font-size: 12px;">
                                    <input type="text" name="alasan_berhenti" placeholder="Alasan berhenti (wajib)" required style="height: 34px; font-size: 12px;">
                                    <button type="submit" class="btn btn-danger-soft btn-sm">Konfirmasi Berhenti</button>
                                </form>
                            </details>
                        @else
                            <form method="POST" action="{{ route('pemilik.students.reactivate', $s) }}">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm">Aktifkan Kembali</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('pemilik.students.destroy', $s) }}" onsubmit="return confirm('Hapus data siswa ini dari daftar siswa?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="empty-state"><strong>Belum ada data siswa</strong>Gunakan formulir di atas untuk menambahkan siswa atau membantu pendaftaran.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
