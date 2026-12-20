@extends('layouts.app')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Kelola Akun Pengguna</h1>
        <p class="page-sub">Tambah atau hapus akun akses untuk Pemilik dan Wali Murid.</p>
    </div>
    <span class="badge badge-info">{{ $users->count() }} akun terdaftar</span>
</div>

<details class="add-panel">
    <summary><span>+ Tambah Akun Pengguna Baru</span><span class="text-muted" style="font-size: 12.5px; font-weight: 600;">Buka / Tutup</span></summary>
    <div class="add-panel-body">
        <form method="POST" action="{{ route('pemilik.users.store') }}">
            @csrf
            <div class="form-grid">
                <div><label>Nama Lengkap *</label><input type="text" name="name" placeholder="Nama lengkap pengguna" required></div>
                <div><label>Email Login *</label><input type="email" name="email" placeholder="nama@rba.com" required></div>
                <div><label>Password *</label><input type="password" name="password" placeholder="Minimal 6 karakter" required minlength="6"></div>
                <div><label>Peran *</label><select name="role" required><option value="wali">Wali Murid</option><option value="pemilik">Pemilik</option></select></div>
                <div><label>No. HP / WA</label><input type="text" name="no_hp" placeholder="0812xxxxxxxx"></div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top: 16px;">Buat Akun</button>
        </form>
    </div>
</details>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Pengguna</th>
                <th>Email</th>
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
                        <strong class="text-navy">{{ $u->name }}</strong>
                    </div>
                </td>
                <td class="text-muted">{{ $u->email }}</td>
                <td>
                    <span class="badge {{ $u->role === 'pemilik' ? 'badge-info' : 'badge-aktif' }}">
                        {{ $u->role === 'pemilik' ? 'Pemilik' : 'Wali Murid' }}
                    </span>
                </td>
                <td class="text-muted">{{ $u->no_hp ?? '-' }}</td>
                <td>
                    @if($u->id !== auth()->id())
                        <form method="POST" action="{{ route('pemilik.users.destroy', $u) }}" onsubmit="return confirm('Hapus akun ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger-soft btn-sm">Hapus</button>
                        </form>
                    @else
                        <span class="badge badge-neutral">Sedang Login</span>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
