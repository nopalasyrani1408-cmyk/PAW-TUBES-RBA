@extends('layouts.app')
@section('title', 'Kelas & Jadwal · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Kelas &amp; Jadwal</h1>
        <p class="page-sub">Kelola kelas, tambahkan tanggal pertemuan aktual WIB bebas bentrok ruang/tentor, tangani izin/ganti jadwal, dan catat honor sesi sekali.</p>
    </div>
    <div class="tab-strip">
        <a href="{{ route('pemilik.programs.index') }}">Program</a>
        <a href="{{ route('pemilik.classes.index') }}" class="active">Kelas &amp; Jadwal</a>
        <a href="{{ route('pemilik.resources.index') }}">Tentor &amp; Materi</a>
    </div>
</div>

@if($pendingRequests->isNotEmpty())
    <div class="card" style="margin-bottom: 22px; border-color: #93C5FD;">
        <div class="card-header">
            <h2 class="card-title">Permintaan Ganti Jadwal Privat Menunggu Keputusan ({{ $pendingRequests->count() }})</h2>
        </div>
        @foreach($pendingRequests as $req)
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 14px 16px; margin-bottom: 10px;">
                <div style="font-weight: 700; color: var(--rba-text-heading);">
                    {{ $req->student->nama_siswa }} · {{ $req->classSession->studyClass->nama_kelas }}
                </div>
                <div style="font-size: 12.5px; color: var(--rba-text-secondary); margin: 4px 0 10px;">
                    Sesi asal: {{ $req->classSession->tanggal->translatedFormat('d M Y') }} ({{ $req->classSession->jamRangeWib() }}) &middot;
                    Usulan baru: {{ $req->tanggal_usulan ? $req->tanggal_usulan->translatedFormat('d M Y') : '-' }} {{ $req->jam_mulai_usulan ? str_replace(':', '.', $req->jam_mulai_usulan) . '-' . str_replace(':', '.', $req->jam_selesai_usulan) . ' WIB' : '' }}<br>
                    Alasan wali: {{ $req->alasan }}
                </div>
                <form method="POST" action="{{ route('pemilik.session-requests.decide', $req) }}" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                    @csrf
                    <input type="text" name="catatan_pemilik" placeholder="Catatan keputusan (wajib)" required style="max-width: 260px; height: 34px; font-size: 12.5px;">
                    <button type="submit" name="keputusan" value="disetujui" class="btn btn-success btn-sm">Setujui Ganti Jadwal</button>
                    <button type="submit" name="keputusan" value="tentor_tiba" class="btn btn-outline btn-sm">Tentor Sudah Tiba (Tetap Dihitung)</button>
                    <button type="submit" name="keputusan" value="ditolak" class="btn btn-danger-soft btn-sm">Tolak</button>
                </form>
            </div>
        @endforeach
    </div>
@endif

<details class="add-panel">
    <summary><span>+ Tambah Kelas Belajar Baru</span></summary>
    <div class="add-panel-body">
        <form method="POST" action="{{ route('pemilik.classes.store') }}">
            @csrf
            <div class="form-grid">
                <div><label>Program Induk *</label><select name="program_id" required>@foreach($programs as $p)<option value="{{ $p->id }}">{{ $p->nama_program }}</option>@endforeach</select></div>
                <div><label>Nama Kelas *</label><input type="text" name="nama_kelas" placeholder="Contoh: Reguler SMP-C (Sore)" required></div>
                <div><label>Jenjang *</label><select name="jenjang"><option value="Bimba">biMBA</option><option value="SD">SD</option><option value="SMP" selected>SMP</option><option value="SMA">SMA</option><option value="Semua">Semua</option></select></div>
                <div><label>Nama Tentor *</label><input type="text" name="nama_tentor" placeholder="Nama tentor pengampu" required></div>
                <div><label>Ruang / Moda</label><input type="text" name="ruang" value="Ruang 1 RBA"></div>
                <div><label>Jadwal Sesi *</label><select name="jadwal_sesi" required><option value="Pagi (09.30-12.00)">Pagi (09.30-12.00)</option><option value="Sore Sesi 1 (16.30-18.00)" selected>Sore Sesi 1 (16.30-18.00)</option><option value="Malam Sesi 2 (18.30-20.00)">Malam Sesi 2 (18.30-20.00)</option><option value="Fleksibel">Fleksibel</option></select></div>
                <div><label>Jam Mulai WIB</label><input type="time" name="jam_mulai" value="16:30" required></div>
                <div><label>Jam Selesai WIB</label><input type="time" name="jam_selesai" value="18:00" required></div>
                <div><label>Hari *</label><input type="text" name="hari" value="Senin & Kamis" required></div>
                <div><label>Kuota Maksimal *</label><input type="number" name="kuota_maks" value="5" min="1" max="50" required></div>
                <div><label>Periode</label><input type="month" name="periode_bulan" value="{{ \App\Support\RbaPeriod::nextMonth() }}"></div>
                <div><label>Status Terbit</label><select name="status_terbit"><option value="draf" selected>Draf (disarankan sampai sesi dibuat)</option><option value="dibuka">Dibuka</option><option value="diarsipkan">Diarsipkan</option></select></div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top: 14px;">Simpan Kelas</button>
        </form>
    </div>
</details>

<div class="table-wrap" style="margin-bottom: 24px;">
    <table>
        <thead>
            <tr>
                <th>Kelas &amp; Jenjang</th>
                <th>Tentor &amp; Ruang</th>
                <th>Jadwal &amp; Sesi</th>
                <th>Kursi Tersisa</th>
                <th>Tambah Tanggal Sesi &amp; Aksi</th>
            </tr>
        </thead>
        <tbody>
            @foreach($classes as $c)
                @php $sisa = $c->availableSeatsCount(); @endphp
                <tr>
                    <td>
                        <strong class="text-navy">{{ $c->nama_kelas }}</strong>
                        <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $c->program->nama_program ?? '-' }} &middot; {{ $c->jenjang }} &middot; {{ ucfirst($c->status_terbit) }}</div>
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ $c->nama_tentor }}</div>
                        <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $c->ruang ?: ($c->moda === 'online' ? 'Daring (Google Meet)' : ($c->moda === 'home_visit' ? 'Rumah Siswa' : 'Ruang RBA')) }}</div>
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ $c->hari }} ({{ str_replace(':', '.', $c->jam_mulai) }}-{{ str_replace(':', '.', $c->jam_selesai) }} WIB)</div>
                        <div style="font-size: 12px; color: var(--rba-brand-primary); font-weight: 600;">{{ $c->sessions->count() }} tanggal pertemuan terdaftar</div>
                    </td>
                    <td>
                        <span class="badge {{ $sisa === 0 ? 'badge-ditolak' : 'badge-lunas' }} tabular">
                            {{ $sisa }} / {{ $c->kuota_maks }} Kursi
                        </span>
                    </td>
                    <td>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <details>
                                <summary class="btn btn-soft btn-sm" style="display: inline-flex;">+ Tambah Sesi</summary>
                                <form method="POST" action="{{ route('pemilik.classes.sessions.generate', $c) }}" style="margin-top: 8px; min-width: 240px; display: flex; flex-direction: column; gap: 6px;">
                                    @csrf
                                    <input type="date" name="tanggal" value="{{ now()->addDays(3)->toDateString() }}" required style="height: 34px; font-size: 12px;">
                                    <div style="display: flex; gap: 6px;">
                                        <input type="time" name="jam_mulai" value="{{ $c->jam_mulai }}" required style="height: 34px; font-size: 12px;">
                                        <input type="time" name="jam_selesai" value="{{ $c->jam_selesai }}" required style="height: 34px; font-size: 12px;">
                                    </div>
                                    <input type="text" name="mata_pelajaran" value="Materi Terpadu" required style="height: 34px; font-size: 12px;">
                                    <input type="number" name="jumlah_minggu" value="1" min="1" max="8" title="Jumlah minggu" style="height: 34px; font-size: 12px;">
                                    <button type="submit" class="btn btn-primary btn-sm">Simpan Sesi (Cek Bentrok)</button>
                                </form>
                            </details>
                            <details>
                                <summary class="btn btn-outline btn-sm" style="display: inline-flex;">Edit</summary>
                                <form method="POST" action="{{ route('pemilik.classes.update', $c) }}" style="margin-top: 8px; min-width: 240px; display: flex; flex-direction: column; gap: 6px;">
                                    @csrf
                                    @method('PUT')
                                    <input type="text" name="nama_kelas" value="{{ $c->nama_kelas }}" style="height: 34px; font-size: 12px;">
                                    <input type="text" name="nama_tentor" value="{{ $c->nama_tentor }}" style="height: 34px; font-size: 12px;">
                                    <input type="text" name="ruang" value="{{ $c->ruang }}" placeholder="Ruang / Moda" style="height: 34px; font-size: 12px;">
                                    <input type="number" name="kuota_maks" value="{{ $c->kuota_maks }}" min="1" max="50" required style="height: 34px; font-size: 12px;">
                                    <input type="month" name="periode_bulan" value="{{ $c->periode_bulan }}" style="height: 34px; font-size: 12px;">
                                    <select name="status_terbit" required style="height: 34px; font-size: 12px;">
                                        <option value="draf" {{ $c->status_terbit === 'draf' ? 'selected' : '' }}>Draf</option>
                                        <option value="dibuka" {{ $c->status_terbit === 'dibuka' ? 'selected' : '' }}>Dibuka</option>
                                        <option value="diarsipkan" {{ $c->status_terbit === 'diarsipkan' ? 'selected' : '' }}>Diarsipkan</option>
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm">Simpan Kelas</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('pemilik.classes.destroy', $c) }}" onsubmit="return confirm('Hapus kelas ini dari daftar kelas?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="card">
    <div class="card-header" style="flex-wrap: wrap;">
        <div>
            <h2 class="card-title">Jadwal Pertemuan (WIB) · Ganti Tentor &amp; Tutup Pertemuan</h2>
            <p style="font-size: 12.5px; color: var(--rba-text-muted); margin-top: 2px;">Perubahan tentor atau tanggal dicek bentroknya lalu dikirim otomatis lewat email hanya ke keluarga terdampak.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('pemilik.classes.index') }}" class="form-grid" style="margin-bottom: 16px;">
        <select name="scope" aria-label="Cakupan agenda">
            <option value="mendatang" {{ ($scope ?? 'mendatang') === 'mendatang' ? 'selected' : '' }}>Agenda Mendatang</option>
            <option value="riwayat" {{ ($scope ?? 'mendatang') === 'riwayat' ? 'selected' : '' }}>Riwayat Lampau</option>
            <option value="semua" {{ ($scope ?? 'mendatang') === 'semua' ? 'selected' : '' }}>Semua Sesi</option>
        </select>
        <input type="date" name="tanggal" value="{{ request('tanggal') }}" aria-label="Filter tanggal">
        <select name="study_class_id" aria-label="Filter kelas">
            <option value="">Semua Kelas</option>
            @foreach($classes as $c)
                <option value="{{ $c->id }}" {{ request('study_class_id') == $c->id ? 'selected' : '' }}>{{ $c->nama_kelas }}</option>
            @endforeach
        </select>
        <input type="text" name="tentor" value="{{ request('tentor') }}" placeholder="Cari nama tentor">
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">Filter Agenda</button>
            <a href="{{ route('pemilik.classes.index') }}" class="btn btn-outline">Reset</a>
        </div>
    </form>

    <div class="table-wrap" style="box-shadow: none;">
        <table>
            <thead>
                <tr>
                    <th>Tanggal &amp; Jam WIB</th>
                    <th>Kelas &amp; Ruang</th>
                    <th>Tentor</th>
                    <th>Status</th>
                    <th>Aksi Sesi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sessions as $s)
                <tr>
                    <td>
                        <strong class="text-navy">{{ $s->tanggal->translatedFormat('D, d M Y') }}</strong>
                        <div style="font-size: 12px; color: var(--rba-brand-primary); font-weight: 600;">{{ $s->jamRangeWib() }}</div>
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ $s->studyClass->nama_kelas }}</div>
                        <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $s->mata_pelajaran }} &middot; {{ $s->ruang_atau_moda }}</div>
                    </td>
                    <td>
                        <strong>{{ $s->nama_tentor }}</strong>
                        @if($s->honor_dibayar)
                            <div style="font-size: 11.5px; color: var(--rba-status-success); font-weight: 600;">Honor tercatat dibayar</div>
                        @elseif($s->honor_terutang)
                            <div style="font-size: 11.5px; color: var(--rba-status-warning); font-weight: 700;">Honor terutang</div>
                        @endif
                    </td>
                    <td><span class="badge {{ $s->status === 'selesai' ? 'badge-lunas' : ($s->status === 'diganti' ? 'badge-neutral' : 'badge-info') }}">{{ ucfirst($s->status) }}</span></td>
                    <td>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <details>
                                <summary class="btn btn-outline btn-sm" style="display: inline-flex;">Ubah / Ganti Tentor</summary>
                                <form method="POST" action="{{ route('pemilik.sessions.replace', $s) }}" style="margin-top: 8px; min-width: 240px; display: flex; flex-direction: column; gap: 6px;">
                                    @csrf
                                    <input type="text" name="nama_tentor_baru" value="{{ $s->nama_tentor }}" list="tutorDatalist" placeholder="Nama tentor pengganti" required style="height: 34px; font-size: 12px;">
                                    <input type="date" name="tanggal_baru" value="{{ $s->tanggal->toDateString() }}" style="height: 34px; font-size: 12px;">
                                    <div style="display: flex; gap: 6px;">
                                        <input type="time" name="jam_mulai_baru" value="{{ $s->jam_mulai }}" style="height: 34px; font-size: 12px;">
                                        <input type="time" name="jam_selesai_baru" value="{{ $s->jam_selesai }}" style="height: 34px; font-size: 12px;">
                                    </div>
                                    <input type="text" name="catatan_perubahan" placeholder="Alasan perubahan (wajib)" required style="height: 34px; font-size: 12px;">
                                    <button type="submit" class="btn btn-primary btn-sm">Terbitkan &amp; Email Keluarga</button>
                                </form>
                            </details>
                            @if($s->status !== 'selesai' && $s->status !== 'diganti' && $s->status !== 'dibatalkan')
                                <details>
                                    <summary class="btn btn-success btn-sm" style="display: inline-flex;">Tutup &amp; Absensi</summary>
                                    <form method="POST" action="{{ route('pemilik.sessions.close', $s) }}" style="margin-top: 8px; min-width: 260px; display: flex; flex-direction: column; gap: 6px;">
                                        @csrf
                                        <input type="text" name="tentor_bertugas" value="{{ $s->nama_tentor }}" list="tutorDatalist" required style="height: 34px; font-size: 12px;">
                                        <input type="hidden" name="sesi_dihitung" value="1">
                                        <input type="text" name="materi_harian" value="{{ $s->materi_harian }}" placeholder="Ringkasan materi hari ini" style="height: 34px; font-size: 12px;">
                                        @php $activeEnrs = $s->studyClass->enrollments->where('status', 'aktif'); @endphp
                                        @if($activeEnrs->isNotEmpty())
                                            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 8px; padding: 8px;">
                                                <div style="font-size: 11px; font-weight: 700; color: var(--rba-text-muted); margin-bottom: 4px;">Presensi Siswa:</div>
                                                @foreach($activeEnrs as $ae)
                                                    @php $prevAtt = $s->attendances->firstWhere('student_id', $ae->student_id); @endphp
                                                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 4px; font-size: 12px;">
                                                        <span>{{ $ae->student->nama_siswa ?? '-' }}</span>
                                                        <select name="attendance[{{ $ae->student_id }}]" style="height: 28px; font-size: 11.5px; width: 92px; padding: 0 6px;">
                                                            <option value="hadir" {{ ($prevAtt->status_kehadiran ?? 'hadir') === 'hadir' ? 'selected' : '' }}>Hadir</option>
                                                            <option value="izin" {{ ($prevAtt->status_kehadiran ?? '') === 'izin' ? 'selected' : '' }}>Izin</option>
                                                            <option value="alpha" {{ ($prevAtt->status_kehadiran ?? '') === 'alpha' ? 'selected' : '' }}>Alpha</option>
                                                        </select>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                        <label style="font-size: 12px; display: flex; gap: 6px; align-items: center; cursor: pointer;">
                                            <input type="checkbox" name="catat_honor" value="1" checked style="width: 14px; height: 14px;">
                                            <span>Catat honor tentor (Rp {{ number_format($s->honor_tentor, 0, ',', '.') }})</span>
                                        </label>
                                        <button type="submit" class="btn btn-success btn-sm">Simpan Tutup Sesi</button>
                                    </form>
                                </details>
                                <details>
                                    <summary class="btn btn-danger-soft btn-sm" style="display: inline-flex;">Batalkan</summary>
                                    <form method="POST" action="{{ route('pemilik.sessions.cancel', $s) }}" style="margin-top: 8px; min-width: 220px; display: flex; flex-direction: column; gap: 6px;">
                                        @csrf
                                        <input type="text" name="catatan_perubahan" placeholder="Alasan batal / libur (wajib)" required style="height: 34px; font-size: 12px;">
                                        <button type="submit" class="btn btn-danger btn-sm">Batalkan &amp; Email Wali</button>
                                    </form>
                                </details>
                            @elseif($s->status === 'selesai' && $s->honor_terutang && !$s->honor_dibayar)
                                <form method="POST" action="{{ route('pemilik.sessions.pay-honor', $s) }}" onsubmit="return confirm('Catat honor tentor sebesar Rp {{ number_format((int) $s->honor_tentor, 0, ',', '.') }} sebagai pengeluaran?')">
                                    @csrf
                                    <button type="submit" class="btn btn-amber btn-sm">Catat Bayar Honor</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="empty-state">Belum ada sesi pertemuan pada filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if(method_exists($sessions, 'links'))
        <div class="pagination-wrap" style="margin-top: 12px;">{{ $sessions->links() }}</div>
    @endif
</div>

<datalist id="tutorDatalist">
    @foreach($tutors ?? [] as $t)
        <option value="{{ $t->nama }}"></option>
    @endforeach
</datalist>
@endsection
