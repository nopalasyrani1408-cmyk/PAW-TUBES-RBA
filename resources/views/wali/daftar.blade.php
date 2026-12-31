@extends('layouts.app')
@section('title', 'Daftar Kelas · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Daftar Kelas</h1>
        <p class="page-sub">Bandingkan tanggal pertemuan aktual, jam WIB, sisa kursi, dan total biaya sebelum mengajukan kelas. Belum ada tagihan sebelum Pemilik menyetujui.</p>
    </div>
</div>

@php
    $hasChildren = $students->isNotEmpty();
    $openEnrollment = $selectedStudent
        ? $enrollments->where('student_id', $selectedStudent->id)
            ->whereIn('status', ['menunggu_persetujuan', 'menunggu_respons_wali', 'disetujui'])
            ->first()
        : null;
    $step1Class = $hasChildren ? 'done' : 'active';
    $step2Class = !$hasChildren ? '' : ($openEnrollment ? 'done' : 'active');
    $step3Class = ($openEnrollment && in_array($openEnrollment->status, ['menunggu_persetujuan', 'menunggu_respons_wali'], true))
        ? 'active'
        : (($openEnrollment && $openEnrollment->status === 'disetujui') ? 'done' : '');
    $step4Class = ($openEnrollment && $openEnrollment->status === 'disetujui') ? 'active' : '';
@endphp

<div class="stepper" aria-label="Tahapan Pendaftaran Kelas">
    <span class="step-pill {{ $step1Class }}">1. Data Anak</span>
    <span class="step-pill {{ $step2Class }}">2. Pilih Jadwal</span>
    <span class="step-pill {{ $step3Class }}">3. Persetujuan Pemilik</span>
    <span class="step-pill {{ $step4Class }}">4. Pembayaran</span>
    <span class="step-pill">5. Selesai</span>
</div>

@if($students->isEmpty())
    @if($selectedProgram)
        <div class="alert alert-info" style="margin-bottom: 18px;">
            <div>
                <strong>Program pilihan Anda tersimpan: {{ $selectedProgram->nama_program }}</strong><br>
                Lengkapi data anak pertama di bawah ini (1 menit), lalu Anda langsung memilih jadwal kelas. Belum ada biaya di tahap ini.
            </div>
        </div>
    @endif

    <div class="card" style="max-width: 720px; margin-bottom: 24px;">
        <div class="card-header" style="margin-bottom: 10px;">
            <div>
                <h2 class="card-title">Langkah 1: Isi Profil Anak Pertama</h2>
                <p style="font-size: 13px; color: var(--rba-text-secondary); margin-top: 2px;">
                    Data anak diperlukan agar sistem menampilkan kelas yang sesuai jenjang belajarnya.
                </p>
            </div>
            <span class="badge badge-info">Langkah 1 dari 5</span>
        </div>

        <form method="POST" action="{{ route('wali.profil.child.store') }}">
            @csrf
            <div class="form-grid">
                <div class="form-group">
                    <label for="onboardingNamaSiswa">Nama Lengkap Anak *</label>
                    <input type="text" id="onboardingNamaSiswa" name="nama_siswa" value="{{ old('nama_siswa') }}" placeholder="Contoh: Budi Pratama" required>
                </div>
                <div class="form-group">
                    <label for="onboardingJenjang">Jenjang Belajar *</label>
                    <select id="onboardingJenjang" name="jenjang" required>
                        <option value="Bimba" {{ old('jenjang') === 'Bimba' ? 'selected' : '' }}>biMBA (Calistung / TK)</option>
                        <option value="SD" {{ old('jenjang', 'SD') === 'SD' ? 'selected' : '' }}>SD (Sekolah Dasar)</option>
                        <option value="SMP" {{ old('jenjang') === 'SMP' ? 'selected' : '' }}>SMP (Sekolah Menengah Pertama)</option>
                        <option value="SMA" {{ old('jenjang') === 'SMA' ? 'selected' : '' }}>SMA (Sekolah Menengah Atas)</option>
                    </select>
                </div>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label for="onboardingTglLahir">Tanggal Lahir Anak *</label>
                    <input type="date" id="onboardingTglLahir" name="tanggal_lahir" value="{{ old('tanggal_lahir', '2016-05-10') }}" required>
                </div>
                <div class="form-group">
                    <label for="onboardingTglBayar">Tanggal Pengingat SPP Bulanan *</label>
                    <select id="onboardingTglBayar" name="tanggal_gajian_ortu" required>
                        <option value="1" {{ (string) old('tanggal_gajian_ortu', '1') === '1' ? 'selected' : '' }}>Tanggal 1 setiap bulan</option>
                        <option value="5" {{ (string) old('tanggal_gajian_ortu') === '5' ? 'selected' : '' }}>Tanggal 5 setiap bulan</option>
                        <option value="25" {{ (string) old('tanggal_gajian_ortu') === '25' ? 'selected' : '' }}>Tanggal 25 setiap bulan</option>
                        <option value="28" {{ (string) old('tanggal_gajian_ortu') === '28' ? 'selected' : '' }}>Tanggal 28 setiap bulan</option>
                    </select>
                    <span class="helper-text">Tanggal pengingat SPP bulanan di bulan berikutnya, disesuaikan dengan tanggal gajian orang tua.</span>
                </div>
            </div>

            <div class="form-group">
                <label for="onboardingAlamat">Alamat Rumah (Opsional, wajib bila memilih Home Visit)</label>
                <input type="text" id="onboardingAlamat" name="alamat" value="{{ old('alamat') }}" placeholder="Contoh: Jl. Raya Sawangan No. 12, Depok">
            </div>

            <div class="form-group">
                <label for="onboardingCatatan">Catatan Belajar Anak (Opsional)</label>
                <input type="text" id="onboardingCatatan" name="catatan_belajar" value="{{ old('catatan_belajar') }}" placeholder="Contoh: Fokus berhitung pecahan atau persiapan ujian">
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 8px;">
                <button type="submit" class="btn btn-amber btn-lg">Simpan &amp; Lanjut Pilih Jadwal</button>
            </div>
        </form>
    </div>
@else
    @if($openEnrollment && in_array($openEnrollment->status, ['menunggu_persetujuan', 'menunggu_respons_wali'], true))
        <div class="alert alert-info" style="margin-bottom: 18px; align-items: flex-start;">
            <div>
                @if($openEnrollment->status === 'menunggu_respons_wali')
                    <strong>Langkah 3: Pemilik mengirimkan tawaran jadwal/tarif untuk {{ $openEnrollment->student->nama_siswa }} ({{ $openEnrollment->kode_pendaftaran }})</strong><br>
                    Periksa detail tawaran pada tabel <strong>Riwayat Pendaftaran</strong> di bawah, lalu klik <strong>Terima Tawaran</strong> atau <strong>Tolak Tanpa Tagihan</strong>.
                @else
                    <strong>Langkah 3: Pengajuan {{ $openEnrollment->kode_pendaftaran }} sedang ditinjau Pemilik</strong><br>
                    Kelas <strong>{{ $openEnrollment->studyClass->nama_kelas ?? $openEnrollment->program->nama_program }}</strong> untuk {{ $openEnrollment->student->nama_siswa }} sedang diperiksa ketersediaan kursinya.
                    Begitu disetujui, pemberitahuan akan masuk ke email <strong>{{ auth()->user()->email }}</strong> dan tombol <strong>Bayar Sekarang</strong> akan muncul otomatis di Beranda. Belum ada tagihan saat ini.
                @endif
            </div>
        </div>
    @endif

    <div class="grid-2-1" style="margin-bottom: 28px;">
        <div class="card">
            <form method="GET" action="{{ route('wali.daftar') }}" class="form-grid" style="align-items: end; margin-bottom: 20px; padding-bottom: 18px; border-bottom: 1px solid var(--rba-border-default);">
                <div>
                    <label for="filterStudent">Pilih Anak</label>
                    <select id="filterStudent" name="student_id" onchange="this.form.submit()">
                        @foreach($students as $st)
                            <option value="{{ $st->id }}" {{ $selectedStudent && $selectedStudent->id === $st->id ? 'selected' : '' }}>
                                {{ $st->nama_siswa }} ({{ $st->jenjang }}) {{ isset($lockedStudents[$st->id]) ? '[Terkunci: Belum Lunas]' : '[Siap Daftar]' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filterProgram">Pilih Program</label>
                    <select id="filterProgram" name="program_id" onchange="this.form.submit()">
                        @foreach($programs as $p)
                            <option value="{{ $p->id }}" {{ $selectedProgram && $selectedProgram->id === $p->id ? 'selected' : '' }}>
                                {{ $p->nama_program }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-outline">Tampilkan Jadwal</button>
            </form>

            @if($selectedStudent && isset($lockedStudents[$selectedStudent->id]))
                @php $blockingBill = $lockedStudents[$selectedStudent->id]; @endphp
                <div class="alert alert-danger" role="alert" style="flex-direction: column; align-items: flex-start; gap: 10px;">
                    <div>
                        <strong>Pengajuan untuk {{ $selectedStudent->nama_siswa }} sementara terkunci</strong><br>
                        {{ $selectedStudent->nama_siswa }} masih memiliki tagihan aktif <strong>Belum Lunas</strong> ({{ $blockingBill->kode_tagihan }} · Rp {{ number_format($blockingBill->total_bayar, 0, ',', '.') }}).
                        Saudara lain dalam akun yang sama tetap dapat mendaftar dengan memilih nama anak di atas.
                    </div>
                    <a href="{{ route('wali.tagihan.show', $blockingBill) }}" class="btn btn-primary btn-sm">Lihat Tagihan {{ $blockingBill->kode_tagihan }}</a>
                </div>
            @elseif($selectedProgram && $selectedStudent)
                <form method="POST" action="{{ route('wali.daftar.store') }}" id="enrollmentForm">
                    @csrf
                    <input type="hidden" name="student_id" value="{{ $selectedStudent->id }}">
                    <input type="hidden" name="program_id" value="{{ $selectedProgram->id }}">

                    <div style="margin-bottom: 14px;">
                        <h2 class="card-title">{{ $selectedProgram->nama_program }}</h2>
                        <p style="font-size: 13px; color: var(--rba-text-secondary); margin-top: 3px;">
                            {{ $selectedProgram->deskripsi }}
                        </p>
                        @if($selectedProgram->aturan_ganti_hari)
                            <div style="font-size: 12.5px; color: var(--rba-text-heading); background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); padding: 10px 12px; border-radius: 10px; margin-top: 10px;">
                                <strong>Aturan Ganti Hari:</strong> {{ $selectedProgram->aturan_ganti_hari }}
                            </div>
                        @endif
                    </div>

                    @if($selectedProgram->butuh_penawaran)
                        <div style="background: var(--rba-status-warning-bg); border: 1px solid #FCD34D; border-radius: 12px; padding: 14px 16px; margin-bottom: 16px;">
                            <strong style="color: var(--rba-status-warning); font-size: 13.5px;">Program Penawaran Tarif Jarak (Home Visit)</strong>
                            <p style="font-size: 12.5px; color: var(--rba-text-primary); margin-top: 4px;">
                                Tarif Rp 120.000 - Rp 175.000/pertemuan ditetapkan Pemilik berdasarkan alamat rumah Anda. Wali meninjau tarif final sebelum menyetujui (belum ada tagihan).
                            </p>
                        </div>
                        <div class="form-group">
                            <label for="alamatInput">Alamat Lengkap Rumah (Wajib untuk Home Visit) *</label>
                            <textarea id="alamatInput" name="alamat" rows="2" required placeholder="Tulis alamat lengkap beserta patokan">{{ old('alamat', $selectedStudent->alamat) }}</textarea>
                        </div>
                    @else
                        <div style="font-size: 13.5px; font-weight: 700; color: var(--rba-text-heading); margin-bottom: 10px;">
                            Pilih Jadwal Kelas yang Dibuka (Tanggal &amp; Jam WIB) *
                        </div>

                        @forelse($selectedProgram->studyClasses as $cls)
                            @php
                                $seats = $cls->availableSeatsCount();
                                $isFull = $seats <= 0;
                                $jenjangMatch = ($cls->jenjang === 'Semua' || $cls->jenjang === $selectedStudent->jenjang);
                                $disabled = $isFull || !$jenjangMatch;
                            @endphp
                            <label style="display: block; border: 1.5px solid {{ $disabled ? 'var(--rba-border-default)' : 'var(--rba-border-strong)' }}; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px; background: {{ $disabled ? 'var(--rba-bg-subtle)' : 'var(--rba-bg-surface)' }}; opacity: {{ $disabled ? '0.72' : '1' }}; cursor: {{ $disabled ? 'not-allowed' : 'pointer' }};">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
                                    <div style="display: flex; align-items: flex-start; gap: 10px;">
                                        <input type="radio" name="study_class_id" value="{{ $cls->id }}"
                                               style="width: 18px; height: 18px; margin-top: 2px;"
                                               data-class-name="{{ $cls->nama_kelas }}"
                                               data-tentor="{{ $cls->nama_tentor }}"
                                               data-room="{{ $cls->ruang }}"
                                               data-periode="{{ $cls->periode_bulan ?: now()->addMonth()->format('Y-m') }}"
                                               {{ $disabled ? 'disabled' : '' }}
                                               {{ (!$disabled && ((int) ($selectedStudyClassId ?? old('study_class_id')) === (int) $cls->id)) ? 'checked' : '' }}
                                               onchange="updateSummary()" required>
                                        <div>
                                            <div style="font-size: 15px; font-weight: 700; color: var(--rba-text-heading);">
                                                {{ $cls->nama_kelas }}
                                                <span class="badge badge-info" style="height: 22px; font-size: 11px; margin-left: 6px;">Jenjang {{ $cls->jenjang }}</span>
                                            </div>
                                            <div style="font-size: 12.5px; color: var(--rba-text-secondary); margin-top: 3px;">
                                                {{ $cls->hari }} &middot; {{ str_replace(':', '.', $cls->jam_mulai) }}-{{ str_replace(':', '.', $cls->jam_selesai) }} WIB &middot; Tentor: {{ $cls->nama_tentor }} &middot; {{ $cls->ruang }}
                                            </div>
                                        </div>
                                    </div>
                                    <span class="badge {{ $isFull ? 'badge-ditolak' : 'badge-lunas' }} tabular">
                                        {{ $isFull ? 'Penuh (0/' . $cls->kuota_maks . ')' : 'Tersisa ' . $seats . ' dari ' . $cls->kuota_maks . ' kursi' }}
                                    </span>
                                </div>

                                @if(!$jenjangMatch)
                                    <div class="helper-text error" style="margin-left: 28px;">Jenjang kelas ({{ $cls->jenjang }}) berbeda dengan jenjang {{ $selectedStudent->nama_siswa }} ({{ $selectedStudent->jenjang }}).</div>
                                @endif

                                @if($cls->sessions->isNotEmpty())
                                    <div style="margin-top: 10px; margin-left: 28px; padding: 10px 12px; background: var(--rba-bg-banner); border-radius: 8px; font-size: 12px; color: var(--rba-text-heading);">
                                        <strong>Daftar Tanggal Pertemuan Aktual ({{ $cls->sessions->count() }} sesi):</strong>
                                        <div style="margin-top: 4px; display: flex; flex-wrap: wrap; gap: 6px;">
                                            @foreach($cls->sessions->take(8) as $sess)
                                                <span style="background: #FFFFFF; border: 1px solid var(--rba-border-blue); padding: 3px 8px; border-radius: 6px;">
                                                    {{ $sess->tanggal->translatedFormat('D, d M') }} ({{ str_replace(':', '.', $sess->jam_mulai) }})
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                                @if($isFull)
                                    <div style="margin-top: 10px; margin-left: 28px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                        @if(in_array($cls->id, $waitlistClassIds ?? [], true))
                                            <span class="badge badge-info">Sudah di Daftar Tunggu</span>
                                        @else
                                            <button type="submit" formaction="{{ route('wali.waitlist.store') }}" formnovalidate name="study_class_id" value="{{ $cls->id }}" class="btn btn-outline btn-sm">
                                                Masuk Daftar Tunggu
                                            </button>
                                            <span style="font-size: 12px; color: var(--rba-text-muted);">Dihubungi lebih dulu saat kursi tersedia.</span>
                                        @endif
                                    </div>
                                @endif
                            </label>
                        @empty
                            <div class="empty-state" style="padding: 20px;">
                                <strong>Belum ada sesi jadwal dibuka untuk program ini</strong>
                                Hubungi RBA via WhatsApp untuk permintaan pembukaan kelas baru.
                            </div>
                        @endforelse
                    @endif

                    @if($selectedProgram->biaya_modul_opsional > 0)
                        <label class="checkbox-row" for="modulToggle" style="background: var(--rba-bg-subtle); padding: 12px 14px; border-radius: 10px; border: 1px solid var(--rba-border-default);">
                            <input type="checkbox" id="modulToggle" name="pilih_modul" value="1" {{ old('pilih_modul') ? 'checked' : '' }} onchange="updateSummary()">
                            <span>
                                <strong>Tambahkan Modul Cetak Opsional (+Rp {{ number_format($selectedProgram->biaya_modul_opsional, 0, ',', '.') }})</strong><br>
                                <span style="font-size: 12px; color: var(--rba-text-muted);">Opsional, tidak pernah ditambahkan otomatis tanpa pilihan Anda.</span>
                            </span>
                        </label>
                    @endif

                    @if(!$selectedProgram->butuh_penawaran)
                        <div class="form-grid" style="margin-bottom: 14px;">
                            <div>
                                <label for="paketSelect">Paket Pembayaran</label>
                                <select id="paketSelect" name="paket_bulan" onchange="updateSummary()">
                                    <option value="1" {{ (string) old('paket_bulan', '1') === '1' ? 'selected' : '' }}>1 Bulan (Normal)</option>
                                    <option value="3" {{ (string) old('paket_bulan') === '3' ? 'selected' : '' }}>3 Bulan (Hemat 5%)</option>
                                    <option value="6" {{ (string) old('paket_bulan') === '6' ? 'selected' : '' }}>1 Semester / 6 Bulan (Hemat 10%)</option>
                                </select>
                            </div>
                            <div>
                                <label for="promoInput">Kode Promo / Referral (Opsional)</label>
                                <input type="text" id="promoInput" name="promo_code" value="{{ old('promo_code') }}" placeholder="Contoh: RBAHEMAT" style="text-transform: uppercase;">
                            </div>
                        </div>
                    @endif

                    @if(!empty($eligibleSiblingDiscount))
                        <label class="checkbox-row" for="siblingToggle" style="background: var(--rba-status-success-bg); padding: 10px 14px; border-radius: 10px; border: 1px solid #BBF7D0; margin-bottom: 12px;">
                            <input type="checkbox" id="siblingToggle" name="use_sibling_discount" value="1" {{ old('use_sibling_discount') ? 'checked' : '' }} onchange="updateSummary()">
                            <span>
                                <strong style="color: var(--rba-status-success);">Gunakan Diskon Kakak-Adik (-Rp 25.000)</strong><br>
                                <span style="font-size: 12px; color: var(--rba-text-secondary);">Aktif karena keluarga Anda memiliki 2 anak atau lebih.</span>
                            </span>
                        </label>
                    @endif

                    @if((int) auth()->user()->referral_credit > 0)
                        <label class="checkbox-row" for="creditToggle" style="background: var(--rba-bg-banner); padding: 10px 14px; border-radius: 10px; border: 1px solid var(--rba-border-blue); margin-bottom: 12px;">
                            <input type="checkbox" id="creditToggle" name="use_referral_credit" value="1" {{ old('use_referral_credit') ? 'checked' : '' }} onchange="updateSummary()">
                            <span>
                                <strong class="text-navy">Pakai Saldo Referral (Tersedia Rp {{ number_format((int) auth()->user()->referral_credit, 0, ',', '.') }})</strong>
                            </span>
                        </label>
                    @endif

                    <div class="form-group">
                        <label for="periodeInput">Periode Belajar</label>
                        <input type="month" id="periodeInput" name="periode_bulan" value="{{ old('periode_bulan', $selectedPeriode ?? now()->addMonth()->format('Y-m')) }}" required>
                    </div>

                    <div class="form-group">
                        <label for="catatanWali">Catatan untuk Pemilik (Opsional)</label>
                        <textarea id="catatanWali" name="catatan_wali" rows="2" placeholder="Contoh: Fokus materi ujian semester atau preferensi jadwal">{{ old('catatan_wali') }}</textarea>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; padding-top: 8px; flex-wrap: wrap;">
                        <a href="{{ route('wali.dashboard') }}" class="btn btn-outline" onclick="return confirm('Kembali tanpa mengirim pengajuan? Tidak ada tagihan yang diterbitkan.')">Batal Tanpa Biaya</a>
                        <button type="submit" class="btn btn-amber btn-lg">
                            {{ $selectedProgram->butuh_penawaran ? 'Minta Penawaran Home Visit' : 'Ajukan Kelas' }}
                        </button>
                    </div>
                </form>
            @endif
        </div>

        <div class="card">
            <h2 class="card-title" style="margin-bottom: 12px;">Ringkasan Sebelum Mengirim</h2>
            <div style="font-size: 13px; color: var(--rba-text-secondary); display: flex; flex-direction: column; gap: 10px;">
                <div style="display: flex; justify-content: space-between; gap: 8px;"><span>Anak</span><strong class="text-navy">{{ $selectedStudent->nama_siswa ?? '-' }}</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 8px;"><span>Program</span><strong class="text-navy">{{ $selectedProgram->nama_program ?? '-' }}</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 8px;"><span>Kelas Dipilih</span><strong id="sumClass" class="text-navy">{{ $selectedProgram && $selectedProgram->butuh_penawaran ? 'Penawaran Pemilik' : 'Belum dipilih' }}</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 8px;"><span>Biaya Daftar Awal</span><strong class="text-green">Rp 0</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 8px;"><span>Tarif Layanan</span><strong class="tabular text-navy">{{ $selectedProgram ? $selectedProgram->displayTarifLabel() : 'Rp 0' }}</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 8px;"><span>Modul Opsional</span><strong id="sumModul" class="tabular">Rp 0</strong></div>
                <div style="display: flex; justify-content: space-between; gap: 8px;"><span>Diskon Paket / Saudara</span><strong id="sumDiskon" class="tabular text-green">- Rp 0</strong></div>
                <div style="border-top: 1px solid var(--rba-border-default); padding-top: 12px; display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-weight: 700; color: var(--rba-text-heading);">Estimasi Total</span>
                    <strong id="sumTotal" class="tabular text-blue" style="font-size: 20px;">Rp {{ number_format((int) ($selectedProgram->tarif ?? 0), 0, ',', '.') }}</strong>
                </div>
            </div>
            <p class="helper-text" style="margin-top: 12px;">
                Mengirim pengajuan tidak mengurangi kursi dan tidak menerbitkan tagihan sampai Pemilik menyetujui kelas Anda.
            </p>
        </div>
    </div>
@endif

<div class="card-header">
    <h2 class="card-title">Riwayat Pendaftaran</h2>
    <span class="badge badge-info">{{ $enrollments->count() }} pengajuan</span>
</div>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode</th>
                <th>Anak &amp; Program</th>
                <th>Kelas &amp; Periode</th>
                <th>Status</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($enrollments as $enr)
                @php
                    $initBill = $enr->billings->where('jenis_tagihan', 'pendaftaran_awal')->whereNull('cancelled_at')->first();
                @endphp
                <tr>
                    <td>
                        <span class="code-chip">{{ $enr->kode_pendaftaran }}</span>
                        <div style="font-size: 11.5px; color: var(--rba-text-muted); margin-top: 4px;">
                            {{ $enr->jalur_pendaftaran === 'bantuan_pemilik' ? 'Dibantu Pemilik' : 'Mandiri' }}
                        </div>
                    </td>
                    <td>
                        <div style="font-weight: 700;" class="text-navy">{{ $enr->student->nama_siswa }}</div>
                        <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $enr->program->nama_program }}</div>
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ $enr->studyClass->nama_kelas ?? 'Penawaran / Menunggu Kelas' }}</div>
                        @php
                            $periodeLabel = $enr->periode_bulan ?: '-';
                            if ($enr->periode_bulan && preg_match('/^\d{4}-\d{2}$/', $enr->periode_bulan)) {
                                $periodeLabel = \Carbon\Carbon::createFromFormat('Y-m', $enr->periode_bulan)->translatedFormat('F Y');
                            }
                        @endphp
                        <div style="font-size: 12px; color: var(--rba-text-muted);">Periode {{ $periodeLabel }} &middot; Rp {{ number_format((int) ($enr->tarif_disetujui ?: $enr->program->tarif), 0, ',', '.') }}</div>
                        @if($enr->status === 'menunggu_respons_wali')
                            <div style="margin-top: 6px; padding: 8px 10px; background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 8px; font-size: 12px;">
                                <strong>Tawaran Pemilik:</strong> {{ $enr->offeredStudyClass->nama_kelas ?? $enr->program->nama_program }}
                                (Rp {{ number_format((int) ($enr->offered_tarif ?? $enr->tarif_disetujui), 0, ',', '.') }})<br>
                                Catatan: {{ $enr->offered_note }}
                            </div>
                        @elseif($enr->alasan_keputusan)
                            <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 4px;">{{ $enr->alasan_keputusan }}</div>
                        @endif
                    </td>
                    <td><span class="badge badge-{{ $enr->status }}">{{ $enr->statusLabel() }}</span></td>
                    <td>
                        @if($enr->status === 'menunggu_respons_wali')
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <form method="POST" action="{{ route('wali.pengajuan.respond', $enr) }}">
                                    @csrf
                                    <button type="submit" name="keputusan" value="terima" class="btn btn-primary btn-sm">Terima Tawaran</button>
                                </form>
                                <form method="POST" action="{{ route('wali.pengajuan.respond', $enr) }}">
                                    @csrf
                                    <button type="submit" name="keputusan" value="tolak" class="btn btn-danger-soft btn-sm">Tolak Tanpa Tagihan</button>
                                </form>
                            </div>
                        @elseif($enr->status === 'disetujui' && $initBill && !$initBill->isLunas())
                            <a href="{{ route('wali.tagihan.qris', $initBill) }}" class="btn btn-amber btn-sm">Bayar Sekarang</a>
                        @elseif($enr->status === 'aktif')
                            <a href="{{ route('wali.jadwal', ['student_id' => $enr->student_id]) }}" class="btn btn-outline btn-sm">Lihat Jadwal</a>
                        @elseif($enr->status === 'menunggu_persetujuan')
                            <form method="POST" action="{{ route('wali.pengajuan.withdraw', $enr) }}" onsubmit="return confirm('Tarik pengajuan ini tanpa tagihan?')">
                                @csrf
                                <button type="submit" class="btn btn-danger-soft btn-sm">Batalkan Pengajuan</button>
                            </form>
                        @else
                            <span class="text-muted">-</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-state"><strong>Belum ada pengajuan kelas</strong>Pilih jadwal di atas untuk mengirim pengajuan pertama Anda.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection

@push('scripts')
<script>
const baseTarif = {{ (int) ($selectedProgram->tarif ?? 0) }};
const modulFee = {{ (int) ($selectedProgram->biaya_modul_opsional ?? 0) }};
const refCredit = {{ (int) auth()->user()->referral_credit }};

function updateSummary() {
    const picked = document.querySelector('input[name="study_class_id"]:checked');
    const sumClass = document.getElementById('sumClass');
    const sumModul = document.getElementById('sumModul');
    const sumDiskon = document.getElementById('sumDiskon');
    const sumTotal = document.getElementById('sumTotal');
    const modulCb = document.getElementById('modulToggle');
    const paketEl = document.getElementById('paketSelect');
    const sibCb = document.getElementById('siblingToggle');
    const credCb = document.getElementById('creditToggle');
    const periodeEl = document.getElementById('periodeInput');

    if (picked && sumClass) {
        sumClass.textContent = picked.dataset.className;
        if (picked.dataset.periode && periodeEl) {
            periodeEl.value = picked.dataset.periode;
        }
    }

    const months = paketEl ? parseInt(paketEl.value || '1', 10) : 1;
    const baseSub = baseTarif * months;
    const addModul = modulCb && modulCb.checked ? modulFee : 0;
    let diskon = 0;
    if (months === 3) diskon += Math.round(baseSub * 0.05);
    if (months === 6) diskon += Math.round(baseSub * 0.10);
    if (sibCb && sibCb.checked) diskon += 25000;
    if (credCb && credCb.checked) diskon += Math.min(refCredit, Math.max(0, baseSub + addModul - diskon));

    if (sumModul) sumModul.textContent = 'Rp ' + addModul.toLocaleString('id-ID');
    if (sumDiskon) sumDiskon.textContent = '- Rp ' + diskon.toLocaleString('id-ID');
    if (sumTotal) sumTotal.textContent = 'Rp ' + Math.max(0, baseSub + addModul - diskon).toLocaleString('id-ID');
}
updateSummary();
</script>
@endpush
