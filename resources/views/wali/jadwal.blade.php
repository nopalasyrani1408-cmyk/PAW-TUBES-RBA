@extends('layouts.app')
@section('title', 'Jadwal · Rumah Belajar Anakku (RBA)')

@section('content')
@php
    $tones = ['tone-blue', 'tone-amber', 'tone-green', 'tone-indigo'];
    $classToneMap = [];
    $classLegend = [];
    $toneIdx = 0;

    foreach ($sessions as $s) {
        $cid = $s->study_class_id;
        if (!isset($classToneMap[$cid])) {
            $classToneMap[$cid] = $tones[$toneIdx % count($tones)];
            $toneIdx++;
            $classLegend[$cid] = [
                'id' => $cid,
                'name' => $s->studyClass->nama_kelas ?? 'Kelas',
                'tone' => $classToneMap[$cid],
                'count' => 0,
            ];
        }
        $classLegend[$cid]['count']++;
    }

    $todayStr = \App\Support\RbaPeriod::now()->toDateString();
    $nowTime = \App\Support\RbaPeriod::now()->format('H:i');
    $nextSession = $sessions->first(fn ($s) => $s->status === 'terjadwal' && ($s->tanggal->toDateString() > $todayStr || ($s->tanggal->toDateString() === $todayStr && $s->jam_selesai >= $nowTime)));
    $sessionsByDate = $sessions->groupBy(fn ($s) => $s->tanggal->toDateString());

    $defaultCalDate = $nextSession?->tanggal ?? $sessions->first()?->tanggal ?? now();
    $initialYear = (int) $defaultCalDate->format('Y');
    $initialMonth = (int) $defaultCalDate->format('n') - 1;

    $calendarSessions = $sessions->map(function ($sess) use ($enrollmentMap, $attendancesBySession, $classToneMap, $selectedStudent) {
        $enr = $enrollmentMap->get($sess->study_class_id);
        $isPaid = $enr && $enr->status === 'aktif';
        $jenisProgram = $sess->studyClass->program->jenis_program ?? 'Reguler';
        $isFutureH1 = $sess->tanggal->copy()->startOfDay()->gt(now()->startOfDay());
        $att = $attendancesBySession->get($sess->id);
        $rawName = $sess->studyClass->nama_kelas ?? 'Kelas';
        $shortName = trim((string) preg_replace('/\s*\(.*?\)\s*/', '', $rawName));

        return [
            'id' => $sess->id,
            'date' => $sess->tanggal->toDateString(),
            'date_label' => $sess->tanggal->translatedFormat('l, d F Y'),
            'time' => $sess->jamRangeWib(),
            'jam_short' => str_replace(':', '.', $sess->jam_mulai),
            'jam_mulai' => $sess->jam_mulai,
            'jam_selesai' => $sess->jam_selesai,
            'class_id' => $sess->study_class_id,
            'class_name' => $rawName,
            'short_name' => $shortName ?: $rawName,
            'tone' => $classToneMap[$sess->study_class_id] ?? 'tone-blue',
            'subject' => $sess->mata_pelajaran,
            'materi' => $sess->materi_harian,
            'tentor' => $sess->nama_tentor,
            'room' => $sess->ruang_atau_moda,
            'moda' => $sess->studyClass->moda ?? 'tatap_muka',
            'online_url' => ($sess->studyClass->moda === 'online' && $isPaid) ? $sess->studyClass->tautan_kelas : null,
            'status' => $sess->status,
            'status_label' => ucwords(str_replace('_', ' ', $sess->status)),
            'attendance' => $att ? ucfirst($att->status_kehadiran) : null,
            'note' => $sess->catatan_perubahan,
            'is_paid' => $isPaid,
            'jenis_program' => $jenisProgram,
            'is_future_h1' => $isFutureH1,
            'request_url' => route('wali.jadwal.request', $sess),
            'wa_url' => $selectedStudent ? 'https://wa.me/6281234567890?text=' . urlencode('Halo RBA, saya ingin konfirmasi jadwal hari H untuk ' . $selectedStudent->nama_siswa) : null,
        ];
    })->values();
@endphp

<div class="page-header">
    <div>
        <h1 class="page-title">Jadwal Kelas</h1>
        <p class="page-sub">Pantau pertemuan dalam tampilan kalender bulanan atau agenda per tanggal, lengkap dengan materi, rapor, dan sertifikat.</p>
    </div>
    <div class="header-actions cert-actions">
        @if($selectedStudent)
            <a href="{{ route('wali.jadwal.ics', ['student_id' => $selectedStudent->id]) }}" class="btn btn-outline btn-sm">Simpan Kalender (.ics)</a>
        @endif
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">Cetak Jadwal</button>
    </div>
</div>

@if($students->isEmpty())
    <div class="card empty-state">
        <strong>Belum ada profil anak terdaftar</strong>
        Tambahkan profil anak terlebih dahulu untuk melihat jadwal kelas.
        <div style="margin-top: 12px;">
            <a href="{{ route('wali.daftar') }}" class="btn btn-amber btn-sm">Daftar Kelas</a>
        </div>
    </div>
@else
    <div class="card sched-toolbar">
        <div class="sched-toolbar-left">
            @if($students->count() > 1)
                <form method="GET" action="{{ route('wali.jadwal') }}" style="margin: 0;">
                    <select name="student_id" class="sched-child-select" aria-label="Pilih anak" onchange="this.form.submit()">
                        @foreach($students as $st)
                            <option value="{{ $st->id }}" {{ $selectedStudent && $selectedStudent->id === $st->id ? 'selected' : '' }}>{{ $st->nama_siswa }} ({{ $st->jenjang }})</option>
                        @endforeach
                    </select>
                </form>
            @elseif($selectedStudent)
                <span class="badge badge-info">{{ $selectedStudent->nama_siswa }} ({{ $selectedStudent->jenjang }})</span>
            @endif

            @if(count($classLegend) > 1)
                <div class="sched-class-pills" role="group" aria-label="Filter kelas">
                    <button type="button" class="sched-class-pill active" data-filter-class="all" onclick="filterScheduleClass('all', this)">
                        Semua ({{ $sessions->count() }})
                    </button>
                    @foreach($classLegend as $cl)
                        <button type="button" class="sched-class-pill" data-filter-class="{{ $cl['id'] }}" onclick="filterScheduleClass('{{ $cl['id'] }}', this)">
                            <span class="sched-dot {{ $cl['tone'] }}" aria-hidden="true"></span>
                            <span>{{ $cl['name'] }}</span>
                        </button>
                    @endforeach
                </div>
            @elseif(count($classLegend) === 1)
                @php $onlyClass = reset($classLegend); @endphp
                <span class="sched-class-pill active" style="cursor: default;">
                    <span class="sched-dot {{ $onlyClass['tone'] }}" aria-hidden="true"></span>
                    <span>{{ $onlyClass['name'] }}</span>
                </span>
            @endif
        </div>

        <div class="sched-view-switch" role="tablist" aria-label="Mode tampilan jadwal">
            <button type="button" id="btnViewCalendar" class="sched-view-btn active" role="tab" aria-selected="true" onclick="switchScheduleView('calendar')">Kalender</button>
            <button type="button" id="btnViewAgenda" class="sched-view-btn" role="tab" aria-selected="false" onclick="switchScheduleView('agenda')">Agenda</button>
        </div>
    </div>

    @if($nextSession)
        @php
            $nextEnr = $enrollmentMap->get($nextSession->study_class_id);
            $nextPaid = $nextEnr && $nextEnr->status === 'aktif';
        @endphp
        <div class="sched-next-banner" data-reveal>
            <div>
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                    <span class="badge badge-info" style="height: 22px; font-size: 11px;">Pertemuan Terdekat</span>
                    <span style="font-size: 12.5px; font-weight: 700; color: var(--rba-brand-primary);">
                        {{ $nextSession->tanggal->translatedFormat('l, d M Y') }} &middot; {{ $nextSession->jamRangeWib() }}
                    </span>
                </div>
                <div style="font-size: 15px; font-weight: 800; color: var(--rba-text-heading);">
                    {{ $nextSession->studyClass->nama_kelas }} &middot; {{ $nextSession->mata_pelajaran }}
                </div>
                <div style="font-size: 12.5px; color: var(--rba-text-secondary); margin-top: 2px;">
                    Tentor: {{ $nextSession->nama_tentor }} &middot; {{ $nextSession->ruang_atau_moda }}
                </div>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                @if($nextSession->studyClass->moda === 'online' && $nextSession->studyClass->tautan_kelas && $nextPaid)
                    <a href="{{ $nextSession->studyClass->tautan_kelas }}" target="_blank" rel="noopener" class="btn btn-primary btn-sm">Buka Kelas Online</a>
                @endif
                <button type="button" class="btn btn-outline btn-sm" onclick="openSessionModal({{ $nextSession->id }})">Detail Pertemuan</button>
            </div>
        </div>
    @endif

    @if($sessions->isEmpty())
        <div class="card empty-state" style="margin-bottom: 24px;">
            <strong>Belum ada jadwal kelas aktif</strong>
            Ajukan kelas baru atau selesaikan pembayaran pendaftaran agar jadwal muncul di kalender ini.
            <div style="margin-top: 12px;">
                <a href="{{ route('wali.daftar', ['student_id' => $selectedStudent?->id]) }}" class="btn btn-amber btn-sm">Daftar Kelas</a>
            </div>
        </div>
    @else
        {{-- Monthly Calendar View (Default) --}}
        <section id="viewCalendar" class="card sched-cal-card" aria-label="Kalender jadwal bulanan">
            <div class="sched-cal-head">
                <h2 id="calMonthTitle" class="sched-cal-title"></h2>
                <div class="sched-cal-nav">
                    <button type="button" class="btn btn-outline btn-sm" onclick="shiftCalendarMonth(-1)" aria-label="Bulan sebelumnya">&larr;</button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="jumpCalendarToday()">Bulan Ini</button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="shiftCalendarMonth(1)" aria-label="Bulan berikutnya">&rarr;</button>
                </div>
            </div>
            <div class="sched-cal-scroll">
                <div class="sched-cal-weekdays">
                    <div class="sched-cal-weekday">Sen</div>
                    <div class="sched-cal-weekday">Sel</div>
                    <div class="sched-cal-weekday">Rab</div>
                    <div class="sched-cal-weekday">Kam</div>
                    <div class="sched-cal-weekday">Jum</div>
                    <div class="sched-cal-weekday">Sab</div>
                    <div class="sched-cal-weekday">Min</div>
                </div>
                <div id="calGrid" class="sched-cal-grid"></div>
            </div>
            <p class="helper-text" style="margin-top: 12px;">Klik salah satu kotak sesi pada kalender untuk melihat detail materi, tentor, serta mengajukan izin atau ganti jadwal.</p>
        </section>

        {{-- Grouped Agenda View (by Date, no duplicate dates) --}}
        <section id="viewAgenda" class="sched-agenda-list" style="display: none;" aria-label="Agenda jadwal per tanggal">
            @foreach($sessionsByDate as $dateKey => $daySessions)
                @php
                    $firstDate = $daySessions->first()->tanggal;
                    $isToday = $dateKey === $todayStr;
                @endphp
                <div class="sched-day-group" data-day-group="{{ $dateKey }}">
                    <div class="sched-date-badge {{ $isToday ? 'is-today' : '' }}">
                        <div class="sched-date-day">{{ $firstDate->translatedFormat('D') }}</div>
                        <div class="sched-date-num">{{ $firstDate->format('d') }}</div>
                        <div class="sched-date-month">{{ $firstDate->translatedFormat('M Y') }}</div>
                    </div>
                    <div class="sched-day-items">
                        @foreach($daySessions as $sess)
                            @php
                                $enr = $enrollmentMap->get($sess->study_class_id);
                                $isPaid = $enr && $enr->status === 'aktif';
                                $jenisProgram = $sess->studyClass->program->jenis_program ?? 'Reguler';
                                $isFutureH1 = $sess->tanggal->copy()->startOfDay()->gt(now()->startOfDay());
                                $att = $attendancesBySession->get($sess->id);
                                $tone = $classToneMap[$sess->study_class_id] ?? 'tone-blue';
                            @endphp
                            <article class="sched-session-item {{ $tone }}" data-class-id="{{ $sess->study_class_id }}">
                                <div class="sched-session-time tabular">{{ $sess->jamRangeWib() }}</div>
                                <div class="sched-session-main">
                                    <div class="sched-session-title">{{ $sess->studyClass->nama_kelas }}</div>
                                    <div class="sched-session-meta">
                                        {{ $sess->mata_pelajaran }} &middot; {{ $sess->nama_tentor }} &middot; {{ $sess->ruang_atau_moda }}
                                    </div>
                                    @if($sess->materi_harian)
                                        <div style="font-size: 12px; color: var(--rba-text-primary); margin-top: 4px;"><strong>Materi:</strong> {{ $sess->materi_harian }}</div>
                                    @endif
                                    @if($sess->catatan_perubahan)
                                        <div class="process-note info">{{ $sess->catatan_perubahan }}</div>
                                    @endif
                                    @if($sess->studyClass->moda === 'online' && $sess->studyClass->tautan_kelas)
                                        @if($isPaid)
                                            <a href="{{ $sess->studyClass->tautan_kelas }}" target="_blank" rel="noopener" style="display: inline-block; margin-top: 4px; font-size: 12px; font-weight: 700; color: var(--rba-brand-primary); text-decoration: underline;">Buka Tautan Kelas Online</a>
                                        @else
                                            <div style="font-size: 11.5px; color: var(--rba-text-muted); margin-top: 4px;">Tautan aktif setelah Lunas</div>
                                        @endif
                                    @endif
                                </div>
                                <div class="sched-session-actions cert-actions">
                                    @if($sess->status !== 'terjadwal')
                                        <span class="badge {{ $sess->status === 'selesai' ? 'badge-lunas' : ($sess->status === 'diganti' ? 'badge-neutral' : 'badge-ditolak') }}">
                                            {{ ucwords(str_replace('_', ' ', $sess->status)) }}
                                        </span>
                                    @endif
                                    @if($att)
                                        <span class="badge {{ $att->status_kehadiran === 'hadir' ? 'badge-lunas' : ($att->status_kehadiran === 'izin' ? 'badge-belum_lunas' : 'badge-ditolak') }}">
                                            {{ ucfirst($att->status_kehadiran) }}
                                        </span>
                                    @endif
                                    @if(!$isPaid)
                                        <span class="badge badge-belum_lunas">Menunggu Bayar</span>
                                    @endif
                                    @if($isPaid && $sess->status === 'terjadwal' && $selectedStudent)
                                        <button type="button" class="btn {{ $jenisProgram === 'Reguler' ? 'btn-outline' : 'btn-soft' }} btn-sm" onclick="openSessionModal({{ $sess->id }})">
                                            {{ $jenisProgram === 'Reguler' ? 'Lapor Izin' : ($isFutureH1 ? 'Ganti Jadwal' : 'Hubungi RBA') }}
                                        </button>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>
    @endif
@endif

@if($materials->isNotEmpty())
    <div class="card" style="margin-bottom: 24px;" data-reveal>
        <h2 class="card-title" style="margin-bottom: 12px;">Materi &amp; Lembar Latihan Kelas</h2>
        <div class="grid-2" style="margin-bottom: 0;">
            @foreach($materials as $mat)
                <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 14px 16px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <div>
                        <strong class="text-navy" style="font-size: 13.5px;">{{ $mat->judul }}</strong>
                        <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $mat->studyClass->nama_kelas ?? '-' }}</div>
                        @if($mat->deskripsi)
                            <div style="font-size: 12px; color: var(--rba-text-secondary); margin-top: 3px;">{{ $mat->deskripsi }}</div>
                        @endif
                    </div>
                    <a href="{{ route('materials.download', $mat) }}" target="_blank" rel="noopener" class="btn btn-soft btn-sm">Buka Materi</a>
                </div>
            @endforeach
        </div>
    </div>
@endif

<div class="grid-2" id="rapor-anak" style="margin-bottom: 24px;" data-reveal>
    <div class="card">
        <h2 class="card-title" style="margin-bottom: 12px;">Rapor Perkembangan Bulanan</h2>
        @forelse($progressReports as $rep)
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 14px 16px; margin-bottom: 10px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <strong class="text-navy">{{ $rep->periode_bulan }} · {{ $rep->pemahaman }}</strong>
                    @if($rep->nilai_rata !== null)
                        <span class="badge badge-info tabular">Skor {{ $rep->nilai_rata }}/100</span>
                    @endif
                </div>
                @if($rep->nilai_rata !== null)
                    <div class="progress-track" style="margin: 8px 0;">
                        <div class="progress-fill {{ $rep->nilai_rata >= 80 ? 'green' : ($rep->nilai_rata >= 65 ? 'amber' : 'danger') }}" data-bar-width="{{ min(100, $rep->nilai_rata) }}%"></div>
                    </div>
                @endif
                <p style="font-size: 12.5px; color: var(--rba-text-primary); line-height: 1.5;">{{ $rep->catatan_tentor }}</p>
                @if($rep->rekomendasi_rumah)
                    <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 4px;"><strong>Saran di rumah:</strong> {{ $rep->rekomendasi_rumah }}</div>
                @endif
            </div>
        @empty
            <div class="empty-state" style="padding: 20px;">Belum ada rapor perkembangan untuk anak ini.</div>
        @endforelse
    </div>

    <div class="card">
        <h2 class="card-title" style="margin-bottom: 12px;">Sertifikat &amp; Apresiasi</h2>
        @forelse($certificates as $cert)
            <div style="background: var(--rba-bg-banner); border: 1px solid var(--rba-border-blue); border-radius: 12px; padding: 14px 16px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                <div>
                    <strong class="text-navy">{{ $cert->judul_pencapaian }}</strong>
                    <div style="font-size: 12px; color: var(--rba-text-secondary);">{{ $cert->nomor_sertifikat }} &middot; {{ $cert->periode_label }}</div>
                </div>
                <a href="{{ route('wali.certificate.show', $cert) }}" class="btn btn-primary btn-sm">Lihat / Cetak</a>
            </div>
        @empty
            <div class="empty-state" style="padding: 20px;">Belum ada sertifikat diterbitkan untuk anak ini.</div>
        @endforelse
    </div>
</div>

@if($sessionRequests->isNotEmpty())
    <div class="card">
        <h2 class="card-title" style="margin-bottom: 12px;">Riwayat Izin &amp; Permintaan Ganti Jadwal</h2>
        @foreach($sessionRequests as $sr)
            <div style="padding: 12px 14px; background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                <div>
                    <strong class="text-navy" style="font-size: 13.5px;">{{ $sr->classSession->studyClass->nama_kelas ?? '-' }} · {{ ucwords(str_replace('_', ' ', $sr->jenis)) }}</strong>
                    <div style="font-size: 12.5px; color: var(--rba-text-secondary);">Alasan: {{ $sr->alasan }}</div>
                    @if($sr->catatan_pemilik)
                        <div class="process-note info">Catatan Pemilik: {{ $sr->catatan_pemilik }}</div>
                    @endif
                </div>
                <span class="badge badge-{{ $sr->status === 'disetujui' || $sr->status === 'dicatat' ? 'lunas' : ($sr->status === 'ditolak' ? 'ditolak' : 'belum_lunas') }}">
                    {{ ucfirst($sr->status) }}
                </span>
            </div>
        @endforeach
    </div>
@endif

{{-- Session detail & request modal --}}
<div class="modal-backdrop" id="sessionDetailModal" role="dialog" aria-modal="true" aria-labelledby="sessModalTitle" onclick="if (event.target === this) closeModal('sessionDetailModal')">
    <div class="modal-card">
        <div class="modal-header">
            <div>
                <div id="sessModalDate" style="font-size: 12.5px; font-weight: 700; color: var(--rba-brand-primary); margin-bottom: 4px;"></div>
                <h3 id="sessModalTitle" style="font-size: 18px; font-weight: 800; color: var(--rba-text-heading);"></h3>
            </div>
            <button type="button" class="modal-close" onclick="closeModal('sessionDetailModal')" aria-label="Tutup detail">&times;</button>
        </div>
        <div id="sessModalBody" style="font-size: 13.5px; color: var(--rba-text-primary); line-height: 1.6;"></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const SCHED_SESSIONS = @json($calendarSessions);
const SCHED_CSRF = @json(csrf_token());
const SCHED_STUDENT_ID = {{ $selectedStudent?->id ?? 'null' }};
const SCHED_TODAY = @json($todayStr);
const MONTH_NAMES = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

let calYear = {{ $initialYear }};
let calMonth = {{ $initialMonth }};
let activeClassFilter = 'all';

function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
}

function renderCalendar() {
    const grid = document.getElementById('calGrid');
    const title = document.getElementById('calMonthTitle');
    if (!grid || !title) return;

    title.textContent = MONTH_NAMES[calMonth] + ' ' + calYear;

    const firstDay = new Date(calYear, calMonth, 1);
    const startOffset = (firstDay.getDay() + 6) % 7; // Monday-first
    const daysInMonth = new Date(calYear, calMonth + 1, 0).getDate();
    const prevMonthDays = new Date(calYear, calMonth, 0).getDate();

    const byDate = {};
    SCHED_SESSIONS.forEach(s => {
        if (activeClassFilter !== 'all' && String(s.class_id) !== String(activeClassFilter)) return;
        if (!byDate[s.date]) byDate[s.date] = [];
        byDate[s.date].push(s);
    });

    const totalCells = Math.ceil((startOffset + daysInMonth) / 7) * 7;
    let html = '';

    for (let i = 0; i < totalCells; i++) {
        let cellYear = calYear;
        let cellMonth = calMonth;
        let dayNum;
        let isOutside = false;

        if (i < startOffset) {
            dayNum = prevMonthDays - startOffset + i + 1;
            cellMonth = calMonth - 1;
            if (cellMonth < 0) { cellMonth = 11; cellYear--; }
            isOutside = true;
        } else if (i >= startOffset + daysInMonth) {
            dayNum = i - (startOffset + daysInMonth) + 1;
            cellMonth = calMonth + 1;
            if (cellMonth > 11) { cellMonth = 0; cellYear++; }
            isOutside = true;
        } else {
            dayNum = i - startOffset + 1;
        }

        const dateStr = cellYear + '-' + String(cellMonth + 1).padStart(2, '0') + '-' + String(dayNum).padStart(2, '0');
        const isToday = dateStr === SCHED_TODAY;
        const items = byDate[dateStr] || [];

        let pills = '';
        items.forEach(s => {
            const cls = 'sched-cal-pill ' + s.tone + (s.status === 'dibatalkan' ? ' is-cancelled' : '');
            pills += `<button type="button" class="${cls}" onclick="openSessionModal(${s.id})" title="${escapeHtml(s.class_name + ' · ' + s.time)}"><strong>${escapeHtml(s.jam_short)}</strong> ${escapeHtml(s.short_name)}</button>`;
        });

        html += `<div class="sched-cal-cell${isOutside ? ' is-outside' : ''}${isToday ? ' is-today' : ''}">`
              + `<span class="sched-cal-num">${dayNum}</span>${pills}</div>`;
    }

    grid.innerHTML = html;
}

function shiftCalendarMonth(delta) {
    calMonth += delta;
    if (calMonth < 0) { calMonth = 11; calYear--; }
    if (calMonth > 11) { calMonth = 0; calYear++; }
    renderCalendar();
}

function jumpCalendarToday() {
    const now = new Date();
    calYear = now.getFullYear();
    calMonth = now.getMonth();
    renderCalendar();
}

function switchScheduleView(mode) {
    const cal = document.getElementById('viewCalendar');
    const ag = document.getElementById('viewAgenda');
    const bCal = document.getElementById('btnViewCalendar');
    const bAg = document.getElementById('btnViewAgenda');
    const isCal = mode === 'calendar';

    if (cal) cal.style.display = isCal ? 'block' : 'none';
    if (ag) ag.style.display = isCal ? 'none' : 'flex';
    if (bCal) { bCal.classList.toggle('active', isCal); bCal.setAttribute('aria-selected', isCal ? 'true' : 'false'); }
    if (bAg) { bAg.classList.toggle('active', !isCal); bAg.setAttribute('aria-selected', !isCal ? 'true' : 'false'); }
}

function filterScheduleClass(classId, btn) {
    activeClassFilter = String(classId);
    document.querySelectorAll('.sched-class-pill[data-filter-class]').forEach(el => el.classList.remove('active'));
    if (btn) btn.classList.add('active');

    renderCalendar();

    document.querySelectorAll('#viewAgenda .sched-day-group').forEach(group => {
        let visibleCount = 0;
        group.querySelectorAll('.sched-session-item').forEach(item => {
            const show = activeClassFilter === 'all' || String(item.dataset.classId) === activeClassFilter;
            item.style.display = show ? 'flex' : 'none';
            if (show) visibleCount++;
        });
        group.style.display = visibleCount > 0 ? 'grid' : 'none';
    });
}

function openSessionModal(sessionId) {
    const s = SCHED_SESSIONS.find(x => x.id === sessionId);
    if (!s) return;

    document.getElementById('sessModalDate').textContent = s.date_label + ' · ' + s.time;
    document.getElementById('sessModalTitle').textContent = s.class_name;

    let badges = '';
    if (s.status !== 'terjadwal') {
        const bCls = s.status === 'selesai' ? 'badge-lunas' : (s.status === 'diganti' ? 'badge-neutral' : 'badge-ditolak');
        badges += `<span class="badge ${bCls}">${escapeHtml(s.status_label)}</span> `;
    }
    if (s.attendance) {
        badges += `<span class="badge badge-info">Kehadiran: ${escapeHtml(s.attendance)}</span> `;
    }
    if (!s.is_paid) {
        badges += `<span class="badge badge-belum_lunas">Menunggu pelunasan</span> `;
    }

    let info = '';
    if (badges) info += `<div style="margin-bottom: 10px; display: flex; gap: 6px; flex-wrap: wrap;">${badges}</div>`;
    info += `<div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; padding: 12px 14px; display: flex; flex-direction: column; gap: 6px; margin-bottom: 14px;">`
          + `<div><strong>Mata Pelajaran:</strong> ${escapeHtml(s.subject)}</div>`
          + `<div><strong>Tentor:</strong> ${escapeHtml(s.tentor)}</div>`
          + `<div><strong>Tempat / Moda:</strong> ${escapeHtml(s.room)}</div>`
          + (s.materi ? `<div><strong>Materi:</strong> ${escapeHtml(s.materi)}</div>` : '')
          + (s.note ? `<div class="process-note info" style="margin-top: 4px;">${escapeHtml(s.note)}</div>` : '')
          + (s.online_url ? `<a href="${escapeHtml(s.online_url)}" target="_blank" rel="noopener" class="btn btn-primary btn-sm" style="margin-top: 6px; width: fit-content;">Buka Tautan Kelas Online</a>` : '')
          + `</div>`;

    let actionHtml = '';
    if (s.is_paid && s.status === 'terjadwal' && SCHED_STUDENT_ID) {
        if (s.jenis_program === 'Reguler') {
            actionHtml = `<form method="POST" action="${escapeHtml(s.request_url)}" style="border-top: 1px solid var(--rba-border-default); padding-top: 14px;">`
                       + `<input type="hidden" name="_token" value="${escapeHtml(SCHED_CSRF)}">`
                       + `<input type="hidden" name="student_id" value="${SCHED_STUDENT_ID}">`
                       + `<input type="hidden" name="jenis" value="izin_reguler">`
                       + `<div class="form-group" style="margin-bottom: 10px;">`
                       + `<label style="font-size: 12.5px;">Lapor Izin (Kelas Reguler tanpa ganti hari)</label>`
                       + `<input type="text" name="alasan" placeholder="Tulis alasan izin" required>`
                       + `</div>`
                       + `<button type="submit" class="btn btn-primary btn-block">Kirim Izin Reguler</button>`
                       + `</form>`;
        } else if (s.is_future_h1) {
            actionHtml = `<form method="POST" action="${escapeHtml(s.request_url)}" style="border-top: 1px solid var(--rba-border-default); padding-top: 14px;">`
                       + `<input type="hidden" name="_token" value="${escapeHtml(SCHED_CSRF)}">`
                       + `<input type="hidden" name="student_id" value="${SCHED_STUDENT_ID}">`
                       + `<input type="hidden" name="jenis" value="ganti_jadwal_privat">`
                       + `<div style="font-size: 13px; font-weight: 700; color: var(--rba-text-heading); margin-bottom: 8px;">Ajukan Ganti Jadwal (Maks. H-1)</div>`
                       + `<div class="form-group" style="margin-bottom: 8px;"><input type="text" name="alasan" placeholder="Alasan ganti jadwal" required></div>`
                       + `<div class="form-group" style="margin-bottom: 8px;"><input type="date" name="tanggal_usulan" required></div>`
                       + `<div style="display: flex; gap: 8px; margin-bottom: 10px;">`
                       + `<input type="time" name="jam_mulai_usulan" value="${escapeHtml(s.jam_mulai)}" style="flex: 1;">`
                       + `<input type="time" name="jam_selesai_usulan" value="${escapeHtml(s.jam_selesai)}" style="flex: 1;">`
                       + `</div>`
                       + `<button type="submit" class="btn btn-amber btn-block">Kirim Usulan Ganti Jadwal</button>`
                       + `</form>`;
        } else if (s.wa_url) {
            actionHtml = `<a href="${escapeHtml(s.wa_url)}" target="_blank" rel="noopener" class="btn btn-success btn-block">Hubungi RBA (Hari H)</a>`;
        }
    }

    document.getElementById('sessModalBody').innerHTML = info + actionHtml;
    openModal('sessionDetailModal');
}

renderCalendar();
</script>
@endpush
