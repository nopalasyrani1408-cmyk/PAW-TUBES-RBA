@extends('layouts.app')
@section('title', 'Beranda · Rumah Belajar Anakku (RBA)')

@section('content')
@if($announcements->isNotEmpty())
    <div class="announce-strip" data-reveal>
        <div style="flex: 1; min-width: 240px;">
            <span class="badge badge-info" style="margin-bottom: 6px;">Pengumuman RBA</span>
            <div style="font-size: 14px; font-weight: 800; color: var(--rba-text-heading);">{{ $announcements->first()->judul }}</div>
            <p style="font-size: 13px; color: var(--rba-text-secondary); margin-top: 3px; line-height: 1.55;">{{ $announcements->first()->isi }}</p>
        </div>
        <span style="font-size: 12px; color: var(--rba-text-muted);">{{ $announcements->first()->published_at?->translatedFormat('d M Y') }}</span>
    </div>
@endif

<div class="child-switcher">
    <div class="child-pills" role="navigation" aria-label="Pilih profil anak">
        <span style="font-size: 13px; font-weight: 700; color: var(--rba-text-secondary); margin-right: 4px;">Profil Anak:</span>
        @forelse($students as $st)
            @php
                $unpaidCnt = (int) ($unpaidByStudent[$st->id] ?? 0);
                $paidCnt = (int) ($paidByStudent[$st->id] ?? 0);
                $hasPendingOffer = $st->enrollments->contains('status', 'menunggu_respons_wali');
                $hasPendingApproval = $st->enrollments->contains('status', 'menunggu_persetujuan');

                if ($unpaidCnt > 0) {
                    $pillBadgeClass = 'badge-belum_lunas';
                    $pillBadgeText = $unpaidCnt . ' Belum Lunas';
                } elseif ($hasPendingOffer) {
                    $pillBadgeClass = 'badge-info';
                    $pillBadgeText = 'Ada Tawaran Baru';
                } elseif ($hasPendingApproval) {
                    $pillBadgeClass = 'badge-belum_lunas';
                    $pillBadgeText = 'Menunggu Persetujuan';
                } elseif ($paidCnt > 0) {
                    $pillBadgeClass = 'badge-lunas';
                    $pillBadgeText = 'Lunas';
                } else {
                    $pillBadgeClass = 'badge-neutral';
                    $pillBadgeText = 'Belum Ada Tagihan';
                }
            @endphp
            <a href="{{ route('wali.dashboard', ['student_id' => $st->id]) }}"
               class="child-pill {{ $selectedStudent && $selectedStudent->id === $st->id ? 'active' : '' }}">
                <span>{{ $st->nama_siswa }} ({{ $st->jenjang }})</span>
                <span class="badge {{ $pillBadgeClass }}" style="height: 22px; font-size: 11px;">
                    {{ $pillBadgeText }}
                </span>
            </a>
        @empty
            <span class="text-muted" style="font-size: 13px;">Belum ada data anak.</span>
        @endforelse
    </div>
    <a href="{{ route('wali.profil') }}#tambah-anak" class="btn btn-outline btn-sm">+ Tambah Anak</a>
</div>

@if($students->isEmpty())
    <div class="card empty-state" style="margin-bottom: 24px;">
        <strong>Belum ada profil anak di akun keluarga Anda</strong>
        Tambahkan profil anak pertama agar dapat memilih program dan jadwal kelas yang tersedia.
        <div style="margin-top: 14px;">
            <a href="{{ route('wali.profil') }}#tambah-anak" class="btn btn-amber">Tambah Anak Pertama</a>
        </div>
    </div>
@else
    @php
        $selectedUnpaid = $selectedBillings->where('status', 'belum_lunas')->first();
        $bannerEnrollment = $approvedEnrollment ?? ($latestEnrollment && $latestEnrollment->status === 'disetujui' ? $latestEnrollment : null);
        $approvedBill = $bannerEnrollment
            ? $bannerEnrollment->billings->where('jenis_tagihan', 'pendaftaran_awal')->where('status', 'belum_lunas')->whereNull('cancelled_at')->first()
            : null;
    @endphp

    <div class="welcome-banner" style="align-items: center;">
        <div style="max-width: 680px;">
            @if($approvedBill)
                <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;">
                    <span class="badge badge-lunas">Kelas Disetujui Pemilik</span>
                    @if($bannerEnrollment->reserved_until)
                        <span class="badge badge-belum_lunas">Batas Reservasi: {{ $bannerEnrollment->reserved_until->translatedFormat('d M Y · H.i') }} WIB</span>
                    @endif
                </div>
                <h1 class="page-title" style="font-size: 22px;">
                    {{ $bannerEnrollment->studyClass->nama_kelas ?? $bannerEnrollment->program->nama_program }} untuk {{ $selectedStudent->nama_siswa }} Siap Dibayar (Rp {{ number_format($approvedBill->total_bayar, 0, ',', '.') }})
                </h1>
                <p class="page-sub" style="color: var(--rba-text-primary); margin-top: 6px;">
                    Pengajuan program baru untuk {{ $selectedStudent->nama_siswa }} terkunci sementara sampai tagihan ini Lunas. Saudara dalam akun yang sama tetap bisa mendaftar.
                </p>
            @elseif($latestEnrollment && $latestEnrollment->status === 'menunggu_respons_wali')
                <span class="badge badge-info" style="margin-bottom: 10px;">Tawaran Jadwal / Tarif Alternatif</span>
                <h1 class="page-title" style="font-size: 22px;">Pemilik Menawarkan Alternatif untuk {{ $selectedStudent->nama_siswa }}</h1>
                <p class="page-sub" style="color: var(--rba-text-primary); margin-top: 6px;">
                    Bandingkan jadwal dan biaya baru pada menu Daftar Kelas sebelum memutuskan. Belum ada tagihan yang terbit.
                </p>
            @elseif($latestEnrollment && $latestEnrollment->status === 'menunggu_persetujuan')
                <span class="badge badge-belum_lunas" style="margin-bottom: 10px;">Menunggu Persetujuan Pemilik</span>
                <h1 class="page-title" style="font-size: 22px;">Pengajuan {{ $latestEnrollment->kode_pendaftaran }} Sedang Ditinjau</h1>
                <p class="page-sub" style="color: var(--rba-text-primary); margin-top: 6px;">
                    Pengajuan <strong>{{ $latestEnrollment->studyClass->nama_kelas ?? $latestEnrollment->program->nama_program }}</strong> sedang diperiksa Pemilik. Begitu disetujui, pemberitahuan akan dikirim ke email <strong>{{ auth()->user()->email }}</strong> dan pop-up <strong>Bayar Sekarang</strong> akan muncul di halaman ini.
                </p>
            @else
                <span class="badge badge-info" style="margin-bottom: 10px;">Ringkasan {{ $selectedStudent->nama_siswa }}</span>
                <h1 class="page-title" style="font-size: 22px;">Halo, {{ $selectedStudent->nama_siswa }} ({{ $selectedStudent->jenjang }})</h1>
                <p class="page-sub" style="color: var(--rba-text-primary); margin-top: 6px;">
                    Pantau jadwal pertemuan aktual WIB, status pengajuan kelas, dan tagihan SPP dalam satu halaman.
                </p>
            @endif
        </div>

        <div class="header-actions">
            @if($approvedBill && !$approvedBill->isPaymentLocked())
                <a href="{{ route('wali.tagihan.qris', $approvedBill) }}" class="btn btn-amber btn-lg">Bayar Sekarang</a>
            @elseif($latestEnrollment && $latestEnrollment->status === 'menunggu_respons_wali')
                <a href="{{ route('wali.daftar') }}" class="btn btn-amber">Tinjau Tawaran</a>
            @elseif($selectedUnpaid)
                <a href="{{ route('wali.tagihan.show', $selectedUnpaid) }}" class="btn btn-amber">Lihat Tagihan Belum Lunas</a>
            @elseif($latestEnrollment && $latestEnrollment->status === 'menunggu_persetujuan')
                <a href="{{ route('wali.daftar', ['student_id' => $selectedStudent->id]) }}" class="btn btn-amber">Pantau Status Pengajuan</a>
            @else
                <a href="{{ route('wali.daftar', ['student_id' => $selectedStudent->id]) }}" class="btn btn-amber">Ajukan Kelas Baru</a>
            @endif

            @if($selectedBillings->where('status', 'lunas')->isNotEmpty())
                <a href="{{ route('wali.jadwal', ['student_id' => $selectedStudent->id]) }}" class="btn btn-outline">Lihat Jadwal</a>
            @endif
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Jadwal Terdekat · {{ $selectedStudent->nama_siswa }}</h2>
                <a href="{{ route('wali.jadwal', ['student_id' => $selectedStudent->id]) }}" class="btn btn-outline btn-sm">Lihat Jadwal</a>
            </div>
            @forelse($upcomingSessions as $sess)
                <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 14px 16px; margin-bottom: 10px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <span style="font-size: 13px; font-weight: 700; color: var(--rba-brand-primary);">
                            {{ $sess->tanggal->translatedFormat('l, d M Y') }} &middot; {{ $sess->jamRangeWib() }}
                        </span>
                        <span class="badge badge-neutral">{{ ucfirst($sess->status) }}</span>
                    </div>
                    <div style="font-size: 14.5px; font-weight: 700; color: var(--rba-text-heading); margin-top: 4px;">
                        {{ $sess->studyClass->nama_kelas }} &middot; {{ $sess->mata_pelajaran }}
                    </div>
                    <div style="font-size: 12.5px; color: var(--rba-text-muted); margin-top: 2px;">
                        {{ $sess->nama_tentor }} &middot; {{ $sess->ruang_atau_moda }}
                    </div>
                </div>
            @empty
                <div class="empty-state" style="padding: 24px 12px;">
                    <strong>Belum ada jadwal sesi mendatang</strong>
                    Ajukan kelas baru atau selesaikan pembayaran kelas yang telah disetujui.
                </div>
            @endforelse
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Ringkasan Tagihan Aktif</h2>
                <a href="{{ route('wali.tagihan') }}" class="btn btn-outline btn-sm">Lihat Semua</a>
            </div>

            @forelse($allBillings->take(4) as $b)
                <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 14px 16px; margin-bottom: 10px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <strong class="text-navy" style="font-size: 13.5px;">{{ $b->kode_tagihan }} · {{ $b->student->nama_siswa }}</strong>
                        <span class="badge badge-{{ $b->status }}">{{ $b->paymentStatusLabel() }}</span>
                    </div>
                    @php
                        $billPeriode = $b->periode_bulan;
                        if ($b->periode_bulan && preg_match('/^\d{4}-\d{2}$/', $b->periode_bulan)) {
                            $billPeriode = \Carbon\Carbon::createFromFormat('Y-m', $b->periode_bulan)->translatedFormat('F Y');
                        }
                    @endphp
                    <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 3px;">
                        {{ $b->program->nama_program }} &middot; Periode {{ $billPeriode }}
                        @if($b->jatuh_tempo) &middot; Batas bayar {{ $b->jatuh_tempo->translatedFormat('d M Y') }} @endif
                    </div>
                    @if($b->processNoteLabel())
                        <div class="process-note {{ $b->payment_process_status === 'bukti_ditolak' ? 'danger' : 'info' }}">{{ $b->processNoteLabel() }}</div>
                    @endif
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-top: 10px; flex-wrap: wrap;">
                        <strong class="tabular text-navy" style="font-size: 16px;">Rp {{ number_format($b->total_bayar, 0, ',', '.') }}</strong>
                        <div style="display: flex; gap: 6px;">
                            @if($b->isLunas())
                                <a href="{{ route('wali.tagihan.receipt', $b) }}" class="btn btn-outline btn-sm">Unduh Kuitansi</a>
                            @elseif($b->isPaymentLocked())
                                <a href="{{ route('wali.tagihan.show', $b) }}" class="btn btn-outline btn-sm">Lihat Status</a>
                            @else
                                <a href="{{ route('wali.tagihan.qris', $b) }}" class="btn btn-primary btn-sm">Bayar Sekarang</a>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="empty-state" style="padding: 24px 12px;">
                    <strong>Belum ada tagihan aktif</strong>
                    Tagihan hanya terbit setelah kelas disetujui Pemilik atau SPP bulanan diterbitkan.
                </div>
            @endforelse

            @if($students->count() > 1)
                @php
                    $lockedNames = $students->filter(fn ($s) => ($unpaidByStudent[$s->id] ?? 0) > 0)->pluck('nama_siswa');
                    $freeStudent = $students->first(fn ($s) => ($unpaidByStudent[$s->id] ?? 0) === 0);
                @endphp
                @if($lockedNames->isNotEmpty() && $freeStudent)
                    <div style="background: var(--rba-status-warning-bg); border: 1px solid #FCD34D; border-radius: 12px; padding: 12px 14px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 12px;">
                        <div style="font-size: 12.5px; color: var(--rba-status-warning); font-weight: 600; flex: 1;">
                            Status daftar per anak: {{ $lockedNames->join(', ') }} terkunci (Belum Lunas) &middot; {{ $freeStudent->nama_siswa }} tetap bisa daftar.
                        </div>
                        <a href="{{ route('wali.daftar', ['student_id' => $freeStudent->id]) }}" class="btn btn-primary btn-sm">+ Ajukan {{ strtok($freeStudent->nama_siswa, ' ') }}</a>
                    </div>
                @endif
            @endif
        </div>
    </div>

    @if($sessionTrackers->isNotEmpty())
        <div class="card" style="margin-top: 20px;" data-reveal>
            <div class="card-header">
                <div>
                    <h2 class="card-title">Sisa Pertemuan Paket Aktif · {{ $selectedStudent->nama_siswa }}</h2>
                    <p style="font-size: 12.5px; color: var(--rba-text-muted); margin-top: 2px;">Pantau pertemuan yang sudah terpakai agar perpanjangan kelas tidak terlambat.</p>
                </div>
                <a href="{{ route('wali.daftar', ['student_id' => $selectedStudent->id]) }}" class="btn btn-outline btn-sm">Lanjut Periode Berikutnya</a>
            </div>
            <div class="grid-2" style="margin-bottom: 0;">
                @foreach($sessionTrackers as $tr)
                    <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 14px 16px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                            <strong class="text-navy" style="font-size: 13.5px;">{{ $tr['class_name'] }}</strong>
                            <span class="badge {{ $tr['remaining'] <= 1 ? 'badge-belum_lunas' : 'badge-lunas' }}">
                                Sisa {{ $tr['remaining'] }} dari {{ $tr['total'] }} sesi
                            </span>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill {{ $tr['remaining'] <= 1 ? 'amber' : 'green' }}" data-bar-width="{{ $tr['percent'] }}%"></div>
                        </div>
                        <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 6px;">
                            Terpakai {{ $tr['used'] }} sesi
                            @if($tr['remaining'] <= 1)
                                &middot; <strong style="color: var(--rba-status-warning);">Segera perpanjang paket agar belajar tidak terputus.</strong>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="grid-2" style="margin-top: 20px;" data-reveal>
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Rapor &amp; Sertifikat · {{ $selectedStudent->nama_siswa }}</h2>
                <a href="{{ route('wali.jadwal', ['student_id' => $selectedStudent->id]) }}#rapor-anak" class="btn btn-outline btn-sm">Lihat Semua</a>
            </div>
            @if($latestReports->isNotEmpty())
                @foreach($latestReports as $rep)
                    <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; padding: 12px 14px; margin-bottom: 8px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                            <strong class="text-navy" style="font-size: 13px;">Periode {{ $rep->periode_bulan }} &middot; {{ $rep->pemahaman }}</strong>
                            @if($rep->nilai_rata !== null)
                                <span class="badge badge-info tabular">Skor {{ $rep->nilai_rata }}/100</span>
                            @endif
                        </div>
                        <p style="font-size: 12.5px; color: var(--rba-text-secondary); margin-top: 4px;">{{ $rep->catatan_tentor }}</p>
                    </div>
                @endforeach
            @else
                <div class="empty-state" style="padding: 18px 12px;">Belum ada rapor perkembangan diterbitkan.</div>
            @endif
            @if($certificates->isNotEmpty())
                <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 10px;">
                    @foreach($certificates as $cert)
                        <a href="{{ route('wali.certificate.show', $cert) }}" class="btn btn-soft btn-sm">Sertifikat: {{ $cert->judul_pencapaian }}</a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="card">
            <h2 class="card-title" style="margin-bottom: 6px;">Ajak Teman &amp; Hemat SPP</h2>
            <p style="font-size: 13px; color: var(--rba-text-secondary); margin-bottom: 12px;">
                Bagikan kode referral Anda kepada orang tua lain. Setiap teman yang mendaftar dan melunasi bulan pertama memberi saldo potongan <strong>Rp 25.000</strong>.
            </p>
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; background: var(--rba-bg-banner); border: 1px dashed var(--rba-brand-primary); border-radius: 12px; padding: 12px 16px; margin-bottom: 12px; flex-wrap: wrap;">
                <div>
                    <div style="font-size: 11.5px; color: var(--rba-text-muted);">Kode Referral Anda</div>
                    <strong class="text-navy" style="font-size: 18px; letter-spacing: 0.04em;">{{ auth()->user()->referral_code }}</strong>
                </div>
                <button type="button" class="btn btn-primary btn-sm" onclick="copyWithToast('{{ auth()->user()->referral_code }}', 'Kode referral disalin!')">Salin Kode</button>
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 12.5px; color: var(--rba-text-secondary); flex-wrap: wrap; gap: 8px;">
                <span>Saldo Potongan: <strong class="text-green tabular">Rp {{ number_format((int) auth()->user()->referral_credit, 0, ',', '.') }}</strong></span>
                <span>Teman Bergabung: <strong class="text-navy">{{ $referralCount }} keluarga</strong></span>
            </div>
        </div>
    </div>
@endif

{{-- Priority 1: Approved Class Pop-up (Revisi #5 & FR-12) --}}
@if($approvalPopup)
    @php
        $apEnr = $approvalPopup['enrollment'];
        $apBill = $approvalPopup['billing'];
        $apFirst = $apEnr->studyClass?->sessions?->first();
    @endphp
    <div class="modal-backdrop open" id="approvalPopupModal" role="dialog" aria-modal="true" aria-labelledby="apModalTitle">
        <div class="modal-card wide">
            <div class="modal-header">
                <div>
                    <span class="badge badge-lunas" style="margin-bottom: 8px;">Kelas Disetujui Pemilik</span>
                    <h2 id="apModalTitle" style="font-size: 20px; font-weight: 800; color: var(--rba-text-heading);">
                        Kelas {{ $apEnr->student->nama_siswa }} Disetujui
                    </h2>
                </div>
            </div>
            <p style="font-size: 14px; color: var(--rba-text-primary); line-height: 1.6; margin-bottom: 14px;">
                <strong>{{ $apEnr->studyClass->nama_kelas ?? $apEnr->program->nama_program }}</strong>
                @if($apFirst)
                    mulai {{ $apFirst->tanggal->translatedFormat('l, d F Y') }} pukul {{ str_replace(':', '.', $apFirst->jam_mulai) }} WIB.
                @endif
                Total <strong class="tabular">Rp {{ number_format($apBill->total_bayar, 0, ',', '.') }}</strong>.
                @if($apEnr->reserved_until)
                    Kursi tersedia untuk {{ $apEnr->student->nama_siswa }} hingga {{ $apEnr->reserved_until->translatedFormat('d F Y') }} pukul {{ $apEnr->reserved_until->format('H.i') }} WIB.
                @endif
            </p>
            <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 10px; padding: 12px 14px; font-size: 12.5px; color: var(--rba-text-heading); margin-bottom: 8px;">
                <strong>{{ $apBill->kode_tagihan }} · Status: Belum Lunas</strong><br>
                Salinan pemberitahuan juga telah dikirim ke email {{ auth()->user()->email }}.
            </div>
            <div class="modal-footer" style="justify-content: space-between;">
                <form method="POST" action="{{ route('wali.popup.approval.dismiss', $apEnr) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline">Nanti</button>
                </form>
                <a href="{{ route('wali.tagihan.qris', $apBill) }}" class="btn btn-amber btn-lg">Bayar Sekarang</a>
            </div>
        </div>
    </div>
@elseif($sppPopupGroups->isNotEmpty())
    {{-- Priority 2: Monthly SPP Reminder Pop-up grouped per child (Revisi #7 & FR-12) --}}
    <div class="modal-backdrop open" id="sppPopupModal" role="dialog" aria-modal="true" aria-labelledby="sppModalTitle">
        <div class="modal-card wide">
            <div class="modal-header">
                <div>
                    <span class="badge badge-belum_lunas" style="margin-bottom: 8px;">Pengingat Tagihan SPP Bulanan</span>
                    <h2 id="sppModalTitle" style="font-size: 20px; font-weight: 800; color: var(--rba-text-heading);">Tagihan SPP Aktif Keluarga</h2>
                    <p style="font-size: 13px; color: var(--rba-text-muted); margin-top: 2px;">Dikelompokkan per anak dan diurutkan dari batas bayar terdekat. Muncul maksimal 1x per hari.</p>
                </div>
            </div>
            @foreach($sppPopupGroups as $studentId => $bills)
                @php $st = $bills->first()->student; @endphp
                <div style="margin-bottom: 12px;">
                    <div style="font-size: 13px; font-weight: 700; color: var(--rba-text-heading); margin-bottom: 6px;">
                        {{ $st->nama_siswa }} ({{ $st->jenjang }})
                    </div>
                    @foreach($bills as $sb)
                        @php
                            $sbPeriode = $sb->periode_bulan;
                            if ($sb->periode_bulan && preg_match('/^\d{4}-\d{2}$/', $sb->periode_bulan)) {
                                $sbPeriode = \Carbon\Carbon::createFromFormat('Y-m', $sb->periode_bulan)->translatedFormat('F Y');
                            }
                        @endphp
                        <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; padding: 12px 14px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px;">
                            <div>
                                <div style="font-size: 13px; font-weight: 700; color: var(--rba-text-primary);">{{ $sb->program->nama_program }} · {{ $sb->kode_tagihan }}</div>
                                <div style="font-size: 12px; color: var(--rba-text-muted);">
                                    Periode {{ $sbPeriode }}
                                    @if($sb->jatuh_tempo) &middot; Batas bayar {{ $sb->jatuh_tempo->translatedFormat('d M Y') }} @endif
                                </div>
                                @if($sb->payment_process_status === 'bukti_ditolak' && $sb->rejection_reason)
                                    <div style="font-size: 11.5px; color: var(--rba-status-danger); margin-top: 2px;">Alasan ditolak: {{ $sb->rejection_reason }}</div>
                                @elseif($sb->payment_process_status === 'bukti_sedang_diperiksa')
                                    <div style="font-size: 11.5px; color: var(--rba-brand-primary); margin-top: 2px;">Bukti sedang diperiksa. Anda tidak perlu membayar lagi.</div>
                                @elseif($sb->payment_process_status === 'perlu_pemeriksaan_selisih')
                                    <div style="font-size: 11.5px; color: var(--rba-status-warning); margin-top: 2px;">Transaksi sedang ditinjau Pemilik.</div>
                                @endif
                            </div>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <strong class="tabular text-navy">Rp {{ number_format($sb->total_bayar, 0, ',', '.') }}</strong>
                                @if($sb->payment_process_status === 'bukti_sedang_diperiksa')
                                    <a href="{{ route('wali.tagihan.show', $sb) }}" class="btn btn-outline btn-sm">Lihat Status</a>
                                @elseif($sb->payment_process_status === 'perlu_pemeriksaan_selisih')
                                    <a href="{{ route('wali.tagihan.show', $sb) }}" class="btn btn-soft btn-sm">Hubungi Pemilik</a>
                                @elseif($sb->payment_process_status === 'bukti_ditolak')
                                    <a href="{{ route('wali.tagihan.transfer', $sb) }}" class="btn btn-danger-soft btn-sm">Perbaiki Bukti</a>
                                @else
                                    <a href="{{ route('wali.tagihan.show', $sb) }}" class="btn btn-amber btn-sm">Bayar</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach
            <div class="modal-footer">
                <form method="POST" action="{{ route('wali.popup.spp.dismiss') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline">Nanti (Tetap di Beranda)</button>
                </form>
            </div>
        </div>
    </div>
@endif
@endsection
