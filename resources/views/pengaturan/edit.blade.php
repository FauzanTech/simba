@extends('layouts.app')
@section('judul', 'Pengaturan')
@section('isi')
<h1>Pengaturan <small>kop, penandatangan, dan nomor nota tanpa pemrograman ulang</small></h1>
@include('partials.galat')
<form method="post" action="{{ route('pengaturan.perbarui') }}" class="form-kotak">
    @csrf
    @method('PUT')
    <h2 style="margin-top:0">Kop nota</h2>
    <label>Kop baris 1 <input type="text" name="instansi_baris1" value="{{ old('instansi_baris1', $nilai['instansi_baris1']) }}" maxlength="100" required></label>
    <label>Kop baris 2 <input type="text" name="instansi_baris2" value="{{ old('instansi_baris2', $nilai['instansi_baris2']) }}" maxlength="100" required></label>
    <label>Kota tanda tangan <input type="text" name="kota_ttd" value="{{ old('kota_ttd', $nilai['kota_ttd']) }}" maxlength="60" required></label>

    <h2>Administrator Gudang (penandatangan kiri)</h2>
    <label>Nama <input type="text" name="admin_gudang_nama" value="{{ old('admin_gudang_nama', $nilai['admin_gudang_nama']) }}" maxlength="150"></label>
    <label>NIP <input type="text" name="admin_gudang_nip" value="{{ old('admin_gudang_nip', $nilai['admin_gudang_nip']) }}" maxlength="30"></label>
    <small class="catatan" style="margin:-6px 0 12px">Tersalin ke setiap nota baru. Nota lama tidak berubah.</small>

    <h2>Nota</h2>
    <label>Isian bawaan "Permintaan ATK/ARK" <input type="text" name="permintaan_bawaan" value="{{ old('permintaan_bawaan', $nilai['permintaan_bawaan']) }}" maxlength="100"></label>
    <label>Pola nomor nota <input type="text" name="pola_nomor_keluar" value="{{ old('pola_nomor_keluar', $nilai['pola_nomor_keluar']) }}" maxlength="60" required>
        <small class="catatan">Pakai {no} untuk nomor urut 4 digit dan {tahun} untuk tahun. Contoh: {no}/NPB/{tahun} menjadi 0001/NPB/2026. Nomor urut mulai dari 1 setiap tahun.</small>
    </label>
    <label class="cek"><input type="checkbox" name="tampilkan_nomor_nota" value="1" {{ old('tampilkan_nomor_nota', $nilai['tampilkan_nomor_nota']) === '1' ? 'checked' : '' }}> Cetak nomor dokumen kecil di kaki halaman nota (untuk penelusuran ke sistem)</label>
    <div class="aksi"><button type="submit" class="btn btn-primary">Simpan pengaturan</button></div>
</form>
@endsection
