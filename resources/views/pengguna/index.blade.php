@extends('layouts.app')
@section('judul', 'Pengguna')
@section('isi')
<h1>Pengguna <small>akun pribadi untuk setiap petugas (FR-01)</small></h1>
<div class="aksi" style="margin:0 0 12px"><a href="{{ route('pengguna.baru') }}" class="btn btn-primary">+ Pengguna</a></div>
<table class="tabel">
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
</table>
@endsection
