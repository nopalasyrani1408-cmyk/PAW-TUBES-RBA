@extends('layouts.app')
@section('title', 'Pendaftaran Kelas · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Pendaftaran Kelas</h1>
        <p class="page-sub">Diurutkan dari yang paling lama menunggu. Persetujuan menahan 1 kursi secara aman, menerbitkan 1 tagihan awal Belum Lunas, dan mengirim email + pop-up Bayar Sekarang.</p>
    </div>
    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
        <span class="badge badge-info">{{ ($pendingCounts['pengajuan'] ?? 0) }} Pengajuan</span>
        <span class="badge badge-neutral">{{ ($pendingCounts['trial'] ?? 0) }} Kelas Percobaan</span>
        <span class="badge badge-neutral">{{ ($pendingCounts['waitlist'] ?? 0) }} Daftar Tunggu</span>
    </div>
</div>

<form method="GET" action="{{ route('pemilik.enrollments.index') }}" class="card" style="margin-bottom: 20px;">
    <div class="form-grid">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode, nama siswa, kelas, atau periode">
        <select name="status" aria-label="Filter status pengajuan">
            <option value="">Semua Status</option>
            <option value="menunggu_persetujuan" {{ request('status') === 'menunggu_persetujuan' ? 'selected' : '' }}>Menunggu Persetujuan</option>
            <option value="menunggu_respons_wali" {{ request('status') === 'menunggu_respons_wali' ? 'selected' : '' }}>Menunggu Respons Wali</option>
            <option value="disetujui" {{ request('status') === 'disetujui' ? 'selected' : '' }}>Disetujui (Menunggu Bayar)</option>
            <option value="aktif" {{ request('status') === 'aktif' ? 'selected' : '' }}>Aktif (Lunas)</option>
            <option value="ditolak" {{ request('status') === 'ditolak' ? 'selected' : '' }}>Ditolak</option>
            <option value="draf" {{ request('status') === 'draf' ? 'selected' : '' }}>Draf Menunggu Aktivasi</option>
        </select>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">Filter</button>
            <a href="{{ route('pemilik.enrollments.index') }}" class="btn btn-outline">Reset</a>
        </div>
    </div>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Kode &amp; Jalur</th>
                <th>Siswa &amp; Kelayakan</th>
                <th>Program &amp; Kelas Pilihan</th>
                <th>Status</th>
                <th>Keputusan Pemilik</th>
            </tr>
        </thead>
        <tbody>
            @forelse($enrollments as $e)
                @php
                    $eligibleClasses = $classes->filter(fn ($c) => $c->program_id === $e->program_id);
                    $hasUnpaid = $e->student && $e->student->activeUnpaidBillings->isNotEmpty();
                @endphp
                <tr>
                    <td>
                        <span class="code-chip">{{ $e->kode_pendaftaran }}</span>
                        <div style="font-size: 11.5px; color: var(--rba-text-muted); margin-top: 4px;">
                            {{ $e->jalur_pendaftaran === 'bantuan_pemilik' ? 'Bantuan Pemilik' : 'Daftar Mandiri' }}<br>
                            {{ $e->created_at?->diffForHumans() }}
                        </div>
                    </td>
                    <td>
                        <strong class="text-navy">{{ $e->student->nama_siswa ?? '-' }}</strong>
                        <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $e->student->jenjang ?? '-' }} &middot; {{ $e->catatan_wali ?: '-' }}</div>
                        @if($e->student && $e->student->no_wa_ortu)
                            @php
                                $waDigits = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $e->student->no_wa_ortu));
                                $waMsg = "Halo {$e->student->nama_ortu}, terkait pengajuan {$e->kode_pendaftaran} untuk {$e->student->nama_siswa} di RBA.";
                            @endphp
                            <a href="https://wa.me/{{ $waDigits }}?text={{ urlencode($waMsg) }}" target="_blank" rel="noopener" style="display: inline-block; font-size: 11.5px; font-weight: 700; color: var(--rba-status-success); margin-top: 3px; text-decoration: underline;">Chat WA Wali</a>
                        @endif
                        @if($hasUnpaid && in_array($e->status, ['draf', 'menunggu_persetujuan'], true))
                            <div class="process-note danger">Anak ini punya tagihan Belum Lunas (persetujuan ditahan).</div>
                        @endif
                    </td>
                    <td>
                        <div style="font-weight: 700;">{{ $e->program->nama_program ?? '-' }}</div>
                        <div style="font-size: 12.5px; color: var(--rba-brand-primary); font-weight: 600;">
                            {{ $e->studyClass->nama_kelas ?? 'Menunggu Penawaran / Pilih Kelas' }}
                            @if($e->studyClass)
                                (Sisa {{ $e->studyClass->availableSeatsCount() }}/{{ $e->studyClass->kuota_maks }})
                            @endif
                        </div>
                        <div style="font-size: 12px; color: var(--rba-text-muted);">
                            Periode {{ $e->periode_bulan ?: '-' }} &middot; Rp {{ number_format((int) ($e->tarif_disetujui ?: $e->program->tarif), 0, ',', '.') }}
                            @if($e->pilih_modul) + Modul Rp {{ number_format($e->biaya_modul_disetujui, 0, ',', '.') }} @endif
                        </div>
                    </td>
                    <td>
                        <span class="badge badge-{{ $e->status }}">{{ $e->statusLabel() }}</span>
                        @if($e->reserved_until && $e->status === 'disetujui')
                            <div style="font-size: 11.5px; color: var(--rba-status-warning); margin-top: 4px;">
                                Tempat disimpan sampai {{ $e->reserved_until->translatedFormat('d M H.i') }} WIB
                            </div>
                        @endif
                    </td>
                    <td>
                        @if($e->status === 'menunggu_persetujuan')
                            <div style="display: flex; flex-direction: column; gap: 8px; min-width: 220px;">
                                @if($e->program?->butuh_penawaran && $e->offer_accepted_version === null)
                                    <div style="font-size: 12px; color: var(--rba-status-warning); background: var(--rba-status-warning-bg); border: 1px solid #FCD34D; border-radius: 8px; padding: 8px 10px;">
                                        Program <strong>Home Visit</strong> wajib melalui <strong>Tawarkan Alternatif</strong> (tarif final &amp; jumlah kunjungan) agar disetujui Wali sebelum tagihan terbit.
                                    </div>
                                @elseif($eligibleClasses->isNotEmpty())
                                    <form method="POST" action="{{ route('pemilik.enrollments.approve', $e) }}" style="display: flex; gap: 6px; flex-wrap: wrap;">
                                        @csrf
                                        <select name="study_class_id" style="flex: 1; min-width: 150px; height: 34px; font-size: 12.5px;" required>
                                            @foreach($eligibleClasses as $c)
                                                <option value="{{ $c->id }}" {{ $e->study_class_id == $c->id ? 'selected' : '' }}>
                                                    {{ $c->nama_kelas }} (Sisa {{ $c->availableSeatsCount() }})
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm">Setujui &amp; Kirim Email</button>
                                    </form>
                                @else
                                    <div style="font-size: 12px; color: var(--rba-status-warning); background: var(--rba-status-warning-bg); border: 1px solid #FCD34D; border-radius: 8px; padding: 8px 10px;">
                                        Belum ada kelas dibuka untuk program <strong>{{ $e->program->jenis_program ?? 'ini' }}</strong>.
                                        <a href="{{ route('pemilik.classes.index') }}" style="color: var(--rba-brand-primary); font-weight: 700; text-decoration: underline;">Buat kelas</a>
                                        dulu atau kirim penawaran lewat <strong>Tawarkan Alternatif</strong>.
                                    </div>
                                @endif

                                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                    <details>
                                        <summary class="btn btn-outline btn-sm" style="display: inline-flex;">Tawarkan Alternatif</summary>
                                        <form method="POST" action="{{ route('pemilik.enrollments.alternative', $e) }}" style="margin-top: 6px; display: flex; flex-direction: column; gap: 6px;">
                                            @csrf
                                            <select name="offered_study_class_id" style="height: 34px; font-size: 12px;">
                                                <option value="">Tetap / Sesuai Penawaran</option>
                                                @foreach($eligibleClasses as $c)
                                                    <option value="{{ $c->id }}">{{ $c->nama_kelas }} (Sisa {{ $c->availableSeatsCount() }})</option>
                                                @endforeach
                                            </select>
                                            <input type="number" name="offered_tarif" value="{{ (int) ($e->tarif_disetujui ?: $e->program->tarif) }}" min="0" placeholder="Tarif tawaran (Rp)" style="height: 34px; font-size: 12px;">
                                            <input type="month" name="offered_periode_bulan" value="{{ $e->periode_bulan ?: \App\Support\RbaPeriod::nextMonth() }}" title="Periode tawaran" style="height: 34px; font-size: 12px;">
                                            @if($e->program?->satuan_tarif === 'per_pertemuan')
                                                <input type="number" name="jumlah_kunjungan" value="{{ (int) ($e->jumlah_kunjungan ?: $e->program->jumlah_pertemuan ?: 4) }}" min="1" max="20" placeholder="Jumlah kunjungan" style="height: 34px; font-size: 12px;">
                                            @endif
                                            <input type="text" name="offered_note" placeholder="Catatan / alasan alternatif (wajib)" required style="height: 34px; font-size: 12px;">
                                            <button type="submit" class="btn btn-amber btn-sm">Kirim Tawaran ke Wali</button>
                                        </form>
                                    </details>

                                    <details>
                                        <summary class="btn btn-danger-soft btn-sm" style="display: inline-flex;">Tolak</summary>
                                        <form method="POST" action="{{ route('pemilik.enrollments.reject', $e) }}" style="margin-top: 6px; display: flex; gap: 6px;">
                                            @csrf
                                            <input type="text" name="alasan_keputusan" placeholder="Alasan penolakan (wajib)" required style="height: 34px; font-size: 12px;">
                                            <button type="submit" class="btn btn-danger btn-sm">Tolak</button>
                                        </form>
                                    </details>
                                </div>
                            </div>
                        @elseif($e->status === 'aktif')
                            <span class="text-green" style="font-size: 12.5px; font-weight: 700;">Aktif (Sudah Lunas)</span>
                        @elseif($e->status === 'disetujui')
                            <span class="text-amber" style="font-size: 12.5px; font-weight: 700;">Menunggu Pembayaran Wali</span>
                        @else
                            <span class="text-muted" style="font-size: 12px;">{{ $e->alasan_keputusan ?: '-' }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-state"><strong>Belum ada pengajuan masuk</strong>Pengajuan mandiri dari Portal Keluarga atau bantuan Pemilik akan muncul di sini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="grid-2" style="margin-top: 24px;" data-reveal>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Permintaan Kelas Percobaan</h2>
            <span class="badge badge-info">{{ $trialRequests->count() }}</span>
        </div>
        @forelse($trialRequests as $tr)
            @php
                $trWa = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $tr->no_wa));
                $trMsg = "Halo {$tr->nama_wali}, terima kasih telah mengajukan kelas percobaan RBA untuk {$tr->nama_anak} ({$tr->jenjang}). Kapan jadwal yang cocok untuk sesi trial?";
            @endphp
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 12px 14px; margin-bottom: 10px;">
                <div style="display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                    <div>
                        <strong class="text-navy">{{ $tr->nama_anak }} ({{ $tr->jenjang }})</strong>
                        <div style="font-size: 12px; color: var(--rba-text-muted);">Wali: {{ $tr->nama_wali }} &middot; {{ $tr->program->nama_program ?? 'Rekomendasi' }}</div>
                        @if($tr->jadwal_pilihan)
                            <div style="font-size: 12px; color: var(--rba-text-secondary);">Preferensi: {{ $tr->jadwal_pilihan }}</div>
                        @endif
                    </div>
                    <span class="badge {{ $tr->status === 'selesai' ? 'badge-lunas' : ($tr->status === 'dibatalkan' ? 'badge-ditolak' : 'badge-belum_lunas') }}">{{ ucfirst($tr->status) }}</span>
                </div>
                <form method="POST" action="{{ route('pemilik.trial.status', $tr) }}" style="margin-top: 8px; display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                    @csrf
                    <a href="https://wa.me/{{ $trWa }}?text={{ urlencode($trMsg) }}" target="_blank" rel="noopener" class="btn btn-success btn-sm">WA 1-Klik</a>
                    <select name="status" style="height: 34px; font-size: 12px; width: 130px;">
                        @foreach(['menunggu', 'dijadwalkan', 'selesai', 'dibatalkan'] as $st)
                            <option value="{{ $st }}" {{ $tr->status === $st ? 'selected' : '' }}>{{ ucfirst($st) }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-outline btn-sm">Simpan</button>
                </form>
            </div>
        @empty
            <div class="empty-state" style="padding: 18px;">Belum ada permintaan kelas percobaan.</div>
        @endforelse
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Daftar Tunggu Kelas Penuh</h2>
            <span class="badge badge-info">{{ $waitlists->count() }}</span>
        </div>
        @forelse($waitlists as $wl)
            @php
                $wlPhone = $wl->user->no_hp ?? ($wl->student->no_wa_ortu ?? '');
                $wlWa = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $wlPhone));
                $wlMsg = "Halo {$wl->user->name}, kursi untuk daftar tunggu {$wl->studyClass->nama_kelas} ({$wl->student->nama_siswa}) kini tersedia. Apakah masih berminat?";
            @endphp
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 12px 14px; margin-bottom: 10px;">
                <div style="display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                    <div>
                        <strong class="text-navy">{{ $wl->student->nama_siswa ?? '-' }}</strong>
                        <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $wl->studyClass->nama_kelas ?? '-' }} &middot; Wali: {{ $wl->user->name ?? '-' }}</div>
                    </div>
                    <span class="badge {{ $wl->status === 'terdaftar' ? 'badge-lunas' : ($wl->status === 'dibatalkan' ? 'badge-ditolak' : 'badge-belum_lunas') }}">{{ ucfirst($wl->status) }}</span>
                </div>
                <form method="POST" action="{{ route('pemilik.waitlist.status', $wl) }}" style="margin-top: 8px; display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                    @csrf
                    @if($wlWa)
                        <a href="https://wa.me/{{ $wlWa }}?text={{ urlencode($wlMsg) }}" target="_blank" rel="noopener" class="btn btn-success btn-sm">WA 1-Klik</a>
                    @endif
                    <select name="status" style="height: 34px; font-size: 12px; width: 130px;">
                        @foreach(['menunggu', 'dihubungi', 'terdaftar', 'dibatalkan'] as $wst)
                            <option value="{{ $wst }}" {{ $wl->status === $wst ? 'selected' : '' }}>{{ ucfirst($wst) }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-outline btn-sm">Simpan</button>
                </form>
            </div>
        @empty
            <div class="empty-state" style="padding: 18px;">Belum ada siswa dalam daftar tunggu.</div>
        @endforelse
    </div>
</div>
@endsection
