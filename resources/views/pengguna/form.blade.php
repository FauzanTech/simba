@extends('layouts.app')
@section('judul', $pengguna->exists ? 'Ubah Pengguna' : 'Pengguna Baru')
@section('isi')
<h1>{{ $pengguna->exists ? 'Ubah Pengguna' : 'Pengguna Baru' }}</h1>
@include('partials.galat')
<form method="post" action="{{ $pengguna->exists ? route('pengguna.perbarui', $pengguna) : route('pengguna.simpan') }}" class="form-kotak">
    @csrf
    @if ($pengguna->exists)
        @method('PUT')
    @endif
    <label>Nama lengkap <input type="text" name="name" value="{{ old('name', $pengguna->name) }}" maxlength="100" required></label>
    @if ($pengguna->exists)
        <label>Username <input type="text" value="{{ $pengguna->username }}" disabled></label>
    @else
        <label>Username <input type="text" name="username" value="{{ old('username') }}" maxlength="50" autocomplete="off" required><small class="catatan">Huruf, angka, garis bawah, atau strip.</small></label>
    @endif
    <label>Peran
        <select name="role" required>
            @foreach ($peran as $kunci => $label)
                <option value="{{ $kunci }}" {{ old('role', $pengguna->role) === $kunci ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>{{ $pengguna->exists ? 'Kata sandi baru (kosongkan bila tidak diganti)' : 'Kata sandi awal' }}
        <input type="password" name="password" autocomplete="new-password" {{ $pengguna->exists ? '' : 'required' }}>
        <small class="catatan">Minimal 8 karakter.</small>
    </label>
    @if ($pengguna->exists)
        <label class="cek"><input type="checkbox" name="aktif" value="1" {{ old('aktif', $pengguna->aktif ? '1' : '') ? 'checked' : '' }}> Akun aktif</label>
    @endif
    <div class="aksi">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ route('pengguna.index') }}" class="btn btn-ghost">Batal</a>
    </div>
</form>
@endsection
