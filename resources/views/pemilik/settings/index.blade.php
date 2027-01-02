@extends('layouts.app')
@section('title', 'Pengaturan · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Pengaturan</h1>
        <p class="page-sub">Kelola profil RBA, rekening tujuan transfer aktif, ketentuan layanan v2.0, serta pantau atau kirim ulang email notifikasi yang gagal.</p>
    </div>
</div>

<div class="card" style="margin-bottom: 24px;">
    <h2 class="card-title" style="margin-bottom: 14px;">Profil Lembaga, Rekening &amp; Ketentuan</h2>
    <form method="POST" action="{{ route('pemilik.settings.update') }}">
        @csrf
        <div class="form-grid" style="margin-bottom: 14px;">
            <div><label>Nama Lembaga *</label><input type="text" name="rba_name" value="{{ old('rba_name', $rbaName) }}" required></div>
            <div><label>Alamat *</label><input type="text" name="rba_address" value="{{ old('rba_address', $rbaAddress) }}" required></div>
            <div><label>WhatsApp Resmi *</label><input type="text" name="rba_whatsapp" value="{{ old('rba_whatsapp', $rbaWhatsapp) }}" required></div>
            <div><label>Email Resmi *</label><input type="email" name="rba_email" value="{{ old('rba_email', $rbaEmail) }}" required></div>
            <div><label>Batas Reservasi Kursi (Jam) *</label><input type="number" name="reservation_hours" value="{{ old('reservation_hours', $reservationHours) }}" min="1" max="72" required></div>
        </div>

        <div class="grid-2" style="margin-bottom: 14px;">
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 14px;">
                <strong class="text-navy" style="font-size: 13.5px;">Rekening Aktif #1</strong>
                <div class="form-grid" style="margin-top: 8px;">
                    <div><label>Bank *</label><input type="text" name="bank_name_1" value="{{ $bankAccounts[0]['bank'] ?? 'BCA' }}" required></div>
                    <div><label>No. Rekening *</label><input type="text" name="bank_number_1" value="{{ $bankAccounts[0]['number'] ?? '' }}" required></div>
                    <div><label>Atas Nama *</label><input type="text" name="bank_holder_1" value="{{ $bankAccounts[0]['holder'] ?? '' }}" required></div>
                </div>
            </div>
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 14px;">
                <strong class="text-navy" style="font-size: 13.5px;">Rekening Aktif #2 (Opsional)</strong>
                <div class="form-grid" style="margin-top: 8px;">
                    <div><label>Bank</label><input type="text" name="bank_name_2" value="{{ $bankAccounts[1]['bank'] ?? '' }}"></div>
                    <div><label>No. Rekening</label><input type="text" name="bank_number_2" value="{{ $bankAccounts[1]['number'] ?? '' }}"></div>
                    <div><label>Atas Nama</label><input type="text" name="bank_holder_2" value="{{ $bankAccounts[1]['holder'] ?? '' }}"></div>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label for="termsEditor">Ketentuan Layanan RBA (v2.0) *</label>
            <textarea id="termsEditor" name="terms_v2" rows="5" required>{{ old('terms_v2', $termsText) }}</textarea>
        </div>

        <button type="submit" class="btn btn-primary">Simpan Pengaturan RBA</button>
    </form>
</div>

<div class="grid-2" style="margin-bottom: 24px;" data-reveal>
    <div class="card">
        <h2 class="card-title" style="margin-bottom: 12px;">Kode Promo &amp; Diskon ({{ $promoCodes->count() }})</h2>
        <form method="POST" action="{{ route('pemilik.promos.store') }}" style="padding-bottom: 14px; border-bottom: 1px solid var(--rba-border-default); margin-bottom: 14px;">
            @csrf
            <div class="form-grid" style="margin-bottom: 8px;">
                <div><label>Kode *</label><input type="text" name="kode" placeholder="MISAL: PROMOBARU" required style="text-transform: uppercase;"></div>
                <div><label>Nama Promo *</label><input type="text" name="nama" placeholder="Diskon Semester Baru" required></div>
                <div><label>Tipe *</label><select name="tipe" required><option value="nominal">Nominal (Rp)</option><option value="persen">Persen (%)</option></select></div>
                <div><label>Nilai *</label><input type="number" name="nilai" min="1" placeholder="30000" required></div>
                <div><label>Min. Transaksi (Rp)</label><input type="number" name="min_transaksi" min="0" value="0"></div>
                <div><label>Kuota</label><input type="number" name="kuota" min="1" placeholder="Opsional"></div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">+ Tambah Kode Promo</button>
        </form>
        @forelse($promoCodes as $pc)
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; padding: 10px 12px; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                <div>
                    <strong class="code-chip">{{ $pc->kode }}</strong>
                    <div style="font-size: 12px; color: var(--rba-text-muted); margin-top: 3px;">
                        {{ $pc->nama }} &middot; {{ $pc->tipe === 'persen' ? $pc->nilai . '%' : 'Rp ' . number_format($pc->nilai, 0, ',', '.') }} &middot; Terpakai {{ $pc->terpakai }}
                    </div>
                </div>
                <div style="display: flex; gap: 6px;">
                    <form method="POST" action="{{ route('pemilik.promos.toggle', $pc) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm">{{ $pc->status_aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                    </form>
                    <form method="POST" action="{{ route('pemilik.promos.destroy', $pc) }}" onsubmit="return confirm('Hapus kode promo?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="empty-state" style="padding: 14px;">Belum ada kode promo.</div>
        @endforelse
    </div>

    <div class="card">
        <h2 class="card-title" style="margin-bottom: 12px;">Papan Pengumuman RBA ({{ $announcements->count() }})</h2>
        <form method="POST" action="{{ route('pemilik.announcements.store') }}" style="padding-bottom: 14px; border-bottom: 1px solid var(--rba-border-default); margin-bottom: 14px;">
            @csrf
            <div class="form-group">
                <label>Judul Pengumuman *</label>
                <input type="text" name="judul" placeholder="Contoh: Libur Nasional Hari Raya" required>
            </div>
            <div class="form-group">
                <label>Isi Pengumuman *</label>
                <textarea name="isi" rows="2" placeholder="Sampaikan informasi penting untuk wali murid..." required></textarea>
            </div>
            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 10px; font-size: 12.5px;">
                <label style="display: inline-flex; gap: 6px; align-items: center; cursor: pointer;"><input type="checkbox" name="is_pinned" value="1" checked style="width: 14px; height: 14px;"> Sematkan di atas Beranda Wali</label>
                <label style="display: inline-flex; gap: 6px; align-items: center; cursor: pointer;"><input type="checkbox" name="kirim_email" value="1" style="width: 14px; height: 14px;"> Kirim juga ke email wali aktif</label>
            </div>
            <button type="submit" class="btn btn-amber btn-sm">+ Terbitkan Pengumuman</button>
        </form>
        @forelse($announcements as $ann)
            <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; padding: 10px 12px; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                <div>
                    <strong class="text-navy" style="font-size: 13px;">{{ $ann->judul }}</strong>
                    <div style="font-size: 12px; color: var(--rba-text-secondary); margin-top: 2px;">{{ \Illuminate\Support\Str::limit($ann->isi, 100) }}</div>
                </div>
                <form method="POST" action="{{ route('pemilik.announcements.destroy', $ann) }}" onsubmit="return confirm('Hapus pengumuman ini?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                </form>
            </div>
        @empty
            <div class="empty-state" style="padding: 14px;">Belum ada pengumuman.</div>
        @endforelse
    </div>
</div>

<div class="card" style="margin-bottom: 24px;" data-reveal>
    <div class="card-header">
        <h2 class="card-title">Moderasi Ulasan Wali Murid ({{ $testimonials->count() }})</h2>
        <span class="badge badge-info">Tampil di Website</span>
    </div>
    @forelse($testimonials as $t)
        <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 10px; padding: 12px 14px; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div style="max-width: 680px;">
                <strong class="text-navy">{{ $t->user->name ?? 'Wali' }}</strong>
                <span style="color: #D97706; margin-left: 6px;">{{ str_repeat('★', (int) $t->rating) }}</span>
                <p style="font-size: 12.5px; color: var(--rba-text-secondary); margin-top: 3px;">"{{ $t->isi }}"</p>
            </div>
            <div style="display: flex; gap: 8px; align-items: center;">
                <span class="badge {{ $t->is_published ? 'badge-lunas' : 'badge-belum_lunas' }}">{{ $t->is_published ? 'Tayang' : 'Disembunyikan' }}</span>
                <form method="POST" action="{{ route('pemilik.testimonials.toggle', $t) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm">{{ $t->is_published ? 'Sembunyikan' : 'Tampilkan di Website' }}</button>
                </form>
            </div>
        </div>
    @empty
        <div class="empty-state" style="padding: 14px;">Belum ada ulasan dari wali murid.</div>
    @endforelse
</div>

<div class="card" style="margin-bottom: 24px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">Riwayat Pengiriman Email</h2>
            <p style="font-size: 12.5px; color: var(--rba-text-muted); margin-top: 2px;">Kegagalan email tidak membatalkan transaksi. Pemilik dapat memperbaiki alamat lalu mengirim ulang tanpa menggandakan tagihan.</p>
        </div>
        <span class="badge badge-info">{{ $emailLogs->count() }} log terakhir</span>
    </div>

    <div class="grid-2" style="margin-bottom: 16px;" aria-label="Status Integrasi Email dan Midtrans">
        <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 12px 14px;">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                <strong class="text-navy" style="font-size: 13px;">Pengiriman Email</strong>
                @if($mailLive)
                    <span class="badge badge-lunas">SMTP Aktif ({{ strtoupper($mailMailer) }})</span>
                @else
                    <span class="badge badge-belum_lunas">Mode Log Server ({{ strtoupper($mailMailer) }})</span>
                @endif
            </div>
            <p style="font-size: 12px; color: var(--rba-text-muted); line-height: 1.5;">
                @if($mailLive)
                    Notifikasi email dikirim langsung melalui mailer {{ strtoupper($mailMailer) }}.
                @else
                    Atur variabel MAIL_MAILER=smtp beserta kredensial SMTP di Railway agar email masuk ke kotak masuk Gmail.
                @endif
            </p>
        </div>
        <div style="background: var(--rba-bg-subtle); border: 1px solid var(--rba-border-default); border-radius: 12px; padding: 12px 14px;">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                <strong class="text-navy" style="font-size: 13px;">Pembayaran QRIS Midtrans</strong>
                @if($midtransLive)
                    <span class="badge badge-lunas">{{ $midtransProduction ? 'Midtrans Produksi Aktif' : 'Midtrans Sandbox Aktif' }}</span>
                @else
                    <span class="badge badge-belum_lunas">Mode Simulasi Lokal</span>
                @endif
            </div>
            <p style="font-size: 12px; color: var(--rba-text-muted); line-height: 1.5;">
                @if($midtransLive)
                    QRIS terhubung ke API Midtrans ({{ $midtransProduction ? 'Produksi' : 'Sandbox' }}).
                @else
                    Atur MIDTRANS_SERVER_KEY dan MIDTRANS_CLIENT_KEY di Railway untuk mengaktifkan QRIS Midtrans resmi.
                @endif
            </p>
        </div>
    </div>

    <div class="table-wrap" style="box-shadow: none;">
        <table>
            <thead>
                <tr>
                    <th>Waktu (WIB)</th>
                    <th>Penerima</th>
                    <th>Peristiwa &amp; Subjek</th>
                    <th>Status</th>
                    <th>Kirim Ulang</th>
                </tr>
            </thead>
            <tbody>
                @forelse($emailLogs as $log)
                <tr>
                    <td class="text-muted" style="font-size: 12px;">{{ $log->created_at->translatedFormat('d M Y · H.i') }}</td>
                    <td>
                        <div style="font-weight: 600;">{{ $log->recipient_email }}</div>
                        <div style="font-size: 11.5px; color: var(--rba-text-muted);">Percobaan ke-{{ $log->attempts }}</div>
                    </td>
                    <td>
                        <strong class="text-navy" style="font-size: 13px;">{{ $log->subject }}</strong>
                        <div style="font-size: 12px; color: var(--rba-text-muted);">{{ \Illuminate\Support\Str::limit($log->body_summary, 110) }}</div>
                        @if($log->error_message)
                            <div class="process-note danger">Alasan gagal: {{ $log->error_message }}</div>
                        @endif
                    </td>
                    <td>
                        <span class="badge {{ $log->status === 'sent' ? 'badge-lunas' : 'badge-ditolak' }}">
                            {{ $log->status === 'sent' ? ($mailLive ? 'Diterima Transport' : 'Simulasi Log') : 'Gagal' }}
                        </span>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('pemilik.settings.email.retry', $log) }}" style="display: flex; gap: 6px; align-items: center;">
                            @csrf
                            <input type="email" name="recipient_email" value="{{ $log->recipient_email }}" style="width: 175px; height: 34px; font-size: 12px;" aria-label="Email penerima">
                            <button type="submit" class="btn btn-outline btn-sm">Kirim Ulang</button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="empty-state">Belum ada log pengiriman email.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2 class="card-title" style="margin-bottom: 12px;">Riwayat Aktivitas</h2>
    @forelse($auditLogs as $al)
        <div style="padding: 8px 12px; border-bottom: 1px solid #F1F5F9; font-size: 12.5px; display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
            <div>
                <strong class="text-navy">{{ $al->action }}</strong> ({{ $al->object_type }} #{{ $al->object_id ?? '-' }})
                @if($al->reason) · <span class="text-muted">{{ $al->reason }}</span> @endif
            </div>
            <span class="text-muted">{{ $al->actor->name ?? 'Sistem' }} &middot; {{ $al->created_at->translatedFormat('d M Y H.i') }} WIB</span>
        </div>
    @empty
        <div class="empty-state" style="padding: 16px;">Belum ada catatan audit.</div>
    @endforelse
</div>
@endsection
