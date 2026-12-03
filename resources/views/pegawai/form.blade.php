@extends('layouts.app')
@section('judul', 'Ubah Pegawai')
@section('isi')
<h1>Ubah Pegawai</h1>
@include('partials.galat')
<form method="post" action="{{ route('pegawai.perbarui', $pegawai) }}" class="form-kotak">
    @csrf
    @method('PUT')
    <label>Nama <input type="text" name="nama" value="{{ old('nama', $pegawai->nama) }}" maxlength="150" required></label>
    <label>NIP <input type="text" name="nip" value="{{ old('nip', $pegawai->nip) }}" maxlength="30"></label>
    <label>Unit kerja <input type="text" name="unit_kerja" value="{{ old('unit_kerja', $pegawai->unit_kerja) }}" maxlength="150"></label>
    <label>Jabatan <input type="text" name="jabatan" value="{{ old('jabatan', $pegawai->jabatan) }}" maxlength="150"></label>
    <p class="muted kecil">Nota yang sudah terbit menyimpan salinan nama dan NIP saat itu, jadi tidak ikut berubah.</p>
    <div class="aksi">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ route('pegawai.index') }}" class="btn btn-ghost">Batal</a>
    </div>
</form>
@endsection
