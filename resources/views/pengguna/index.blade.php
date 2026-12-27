@extends('layouts.app')
@section('judul', 'Pengguna')
@section('isi')
<h1>Pengguna <small>akun pribadi untuk setiap petugas</small></h1>
<div class="aksi aksi-atas"><a href="{{ route('pengguna.baru') }}" class="btn btn-primary"><x-ikon nama="tambah" /> Tambah pengguna</a></div>
<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @foreach ($pengguna as $p)
        <tr class="{{ $p->aktif ? '' : 'redup' }}">
            <td>{{ $p->name }}</td>
            <td>{{ $p->username }}</td>
            <td>{{ $p->labelPeran() }}</td>
            <td>{!! $p->aktif ? '<span class="badge badge-ok">Aktif</span>' : '<span class="badge badge-off">Nonaktif</span>' !!}</td>
            <td class="kecil"><a href="{{ route('pengguna.edit', $p) }}">Ubah / reset sandi</a></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endsection
