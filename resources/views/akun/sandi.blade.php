@extends('layouts.app')
@section('judul', 'Ganti Kata Sandi')
@section('isi')
<h1>Ganti Kata Sandi</h1>
@include('partials.galat')
<form method="post" action="{{ route('akun.sandi.ubah') }}" class="form-kotak">
    @csrf
    @method('PUT')
    <label>Kata sandi saat ini <input type="password" name="sandi_lama" autocomplete="current-password" required></label>
    <label>Kata sandi baru <input type="password" name="sandi_baru" autocomplete="new-password" required><small class="catatan">Minimal 8 karakter.</small></label>
    <label>Ulangi kata sandi baru <input type="password" name="sandi_baru_confirmation" autocomplete="new-password" required></label>
    <button type="submit" class="btn btn-primary">Simpan</button>
</form>
@endsection
