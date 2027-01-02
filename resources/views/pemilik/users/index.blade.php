@extends('layouts.app')
@section('title', 'Akun Pengguna · Rumah Belajar Anakku (RBA)')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Akun Pengguna</h1>
        <p class="page-sub">Sistem menggunakan dua peran resmi: Pemilik (termasuk pengelola keuangan dengan akun pribadi) dan Wali Murid.</p>
    </div>
    <div class="tab-strip">
        <a href="{{ route('pemilik.students.index') }}">Data Siswa</a>
        <a href="{{ route('pemilik.users.index') }}" class="active">Akun Pengguna</a>
    </div>
</div>

<details class="add-panel">
    <summary><span>+ Tambah Akun Pengguna Baru</span><span class="text-muted" style="font-size: 12.5px; font-weight: 600;">Sandi Min. 8 Karakter</span></summary>
    <div class="add-panel-body">
        <form method="POST" action="{{ route('pemilik.users.store') }}">
            @csrf
            <div class="form-grid">
                <div><label>Nama Lengkap *</label><input type="text" name="name" placeholder="Nama lengkap pengguna" required></div>
                <div><label>Email Login *</label><input type="email" name="email" placeholder="nama@rba.com" required></div>
                <div>
                    <label>Kata Sandi *</label>
                    <input type="password" name="password" placeholder="Masukkan kata sandi" required minlength="8">
                    <div class="helper-text info">Minimal 8 karakter</div>
                </div>
                <div><label>Peran *</label><select name="role" required><option value="wali">Wali Murid</option><option value="pemilik">Pemilik</option></select></div>
                <div><label>No. HP / WA</label><input type="text" name="no_hp" placeholder="0812xxxxxxxx"></div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top: 14px;">Buat Akun</button>
        </form>
    </div>
</details>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Pengguna</th>
                <th>Email &amp; Aktivasi</th>
                <th>Peran</th>
                <th>No. HP</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @foreach($users as $u)
            <tr>
                <td>
                    <div class="cell-student">
                        <div class="mini-avatar">{{ strtoupper(substr($u->name, 0, 1)) }}</div>
                        <div>
                            <strong class="text-navy">{{ $u->name }}</strong>
                            @if($u->role === 'wali')
                                <div style="font-size: 12px; color: var(--rba-text-muted);">{{ $u->students_count }} profil anak</div>
                            @endif
                        </div>
                    </div>
                </td>
                <td>
                    <div>{{ $u->email }}</div>
                    <span class="badge {{ $u->isActivated() ? 'badge-lunas' : 'badge-belum_lunas' }}" style="height: 22px; font-size: 11px; margin-top: 4px;">
                        {{ $u->isActivated() ? 'Email Aktif' : 'Menunggu Aktivasi' }}
                    </span>
                </td>
                <td>
                    <span class="badge {{ $u->role === 'pemilik' ? 'badge-info' : 'badge-aktif' }}">
                        {{ $u->role === 'pemilik' ? 'Pemilik' : 'Wali Murid' }}
                    </span>
                </td>
                <td class="text-muted">{{ $u->no_hp ?? '-' }}</td>
                <td>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                        <details>
                            <summary class="btn btn-outline btn-sm" style="display: inline-flex;">Edit / Sandi</summary>
                            <form method="POST" action="{{ route('pemilik.users.update', $u) }}" style="margin-top: 8px; min-width: 220px; display: flex; flex-direction: column; gap: 6px;">
                                @csrf
                                @method('PUT')
                                <input type="text" name="name" value="{{ $u->name }}" required style="height: 34px; font-size: 12px;">
                                <input type="email" name="email" value="{{ $u->email }}" required style="height: 34px; font-size: 12px;">
                                <input type="tel" name="no_hp" value="{{ $u->no_hp }}" placeholder="No. WA" style="height: 34px; font-size: 12px;">
                                <select name="role" style="height: 34px; font-size: 12px;">
                                    <option value="wali" {{ $u->role === 'wali' ? 'selected' : '' }}>Wali Murid</option>
                                    <option value="pemilik" {{ $u->role === 'pemilik' ? 'selected' : '' }}>Pemilik</option>
                                </select>
                                <input type="password" name="password" minlength="8" placeholder="Reset sandi baru (opsional)" style="height: 34px; font-size: 12px;">
                                <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                            </form>
                        </details>
                        @if($u->id !== auth()->id())
                            <form method="POST" action="{{ route('pemilik.users.destroy', $u) }}" onsubmit="return confirm('Hapus akun ini? Pemilik akun tidak bisa lagi masuk dengan akun ini.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                            </form>
                        @else
                            <span class="badge badge-neutral">Sedang Masuk</span>
                        @endif
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
