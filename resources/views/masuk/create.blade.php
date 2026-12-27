@extends('layouts.app')
@section('judul', 'Barang Masuk Baru')
@section('isi')
<h1>Barang Masuk Baru <small>menghasilkan Berita Acara Serah Terima (BST)</small></h1>
@if ($salin)
    <div class="alert alert-peringatan">Formulir diisi dari BST {{ $salin->nomor }}. BST lama tidak berubah: batalkan secara terpisah bila perlu diganti agar stoknya tidak dihitung dua kali.</div>
@endif
@include('partials.galat')

<form method="post" action="{{ route('masuk.store') }}" id="form-masuk" autocomplete="off" enctype="multipart/form-data">
    @csrf
    <div class="kartu grid-3">
        <label>Tanggal BST
            <input type="date" name="tanggal" value="{{ old('tanggal', $hariIni) }}" max="{{ $hariIni }}" @if ($kunciPeriode) min="{{ \Illuminate\Support\Carbon::parse($kunciPeriode)->addDay()->toDateString() }}" @endif data-hari-ini="{{ $hariIni }}" required>
            @if ($kunciPeriode)
                <small class="catatan">Periode sampai {{ \App\Support\Tanggal::pendek($kunciPeriode) }} dikunci (sudah direkonsiliasi tanpa selisih). Pilih tanggal setelahnya.</small>
            @endif
        </label>
        <label>Nomor BST
            <input type="text" name="nomor_manual" value="{{ old('nomor_manual') }}" maxlength="80" placeholder="otomatis">
            <small class="catatan">Kosongkan untuk nomor otomatis: <strong>{{ $nomorBerikut }}</strong>. Isi manual bila nomornya dari register surat kantor.</small>
        </label>
        <label>Penyedia (Pihak Pertama)
            <input type="text" name="penyedia_nama" value="{{ old('penyedia_nama', $isi['penyedia_nama']) }}" maxlength="200" list="daftar-penyedia" required>
            <datalist id="daftar-penyedia">
                @foreach ($penyedia as $p)
                    <option value="{{ $p }}"></option>
                @endforeach
            </datalist>
        </label>
        <label>Jabatan Pihak Pertama
            <input type="text" name="pihak1_jabatan" value="{{ old('pihak1_jabatan', $isi['pihak1_jabatan']) }}" maxlength="100">
        </label>
        <label>Nomor faktur/nota penyedia
            <input type="text" name="no_nota" value="{{ old('no_nota', $isi['no_nota']) }}" maxlength="100">
        </label>
        <label>Nomor kontrak (opsional)
            <input type="text" name="kontrak_nomor" value="{{ old('kontrak_nomor', $isi['kontrak_nomor']) }}" maxlength="150">
        </label>
        <label>Tanggal kontrak
            <input type="date" name="kontrak_tanggal" value="{{ old('kontrak_tanggal', $isi['kontrak_tanggal']) }}">
        </label>
        <label>Nama PPK
            <input type="text" name="kontrak_ppk" value="{{ old('kontrak_ppk', $isi['kontrak_ppk']) }}" maxlength="150">
        </label>
        <label>Catatan
            <input type="text" name="catatan" value="{{ old('catatan', $isi['catatan']) }}" maxlength="255">
        </label>
    </div>

    <div class="kartu jarak">
        <h2 class="judul-kartu">Pihak Kedua (penerima barang)</h2>
        <div class="grid-3">
            <label>Nama <input type="text" name="pihak2_nama" value="{{ old('pihak2_nama', $isi['pihak2_nama']) }}" maxlength="150" required></label>
            <label>Alamat <input type="text" name="pihak2_alamat" value="{{ old('pihak2_alamat', $isi['pihak2_alamat']) }}" maxlength="255"></label>
            <label>Jabatan <input type="text" name="pihak2_jabatan" value="{{ old('pihak2_jabatan', $isi['pihak2_jabatan']) }}" maxlength="150"></label>
        </div>
        <small class="catatan">Terisi dari Pengaturan. Ubah di sini hanya untuk BST ini.</small>
    </div>

    <div class="kotak">
        <label for="cari">Cari barang (ketik nama, merek, atau kode, lalu Enter) · <a href="{{ route('barang.baru') }}" target="_blank">barang belum ada? tambah dulu</a></label>
        <input type="search" id="cari" placeholder="mis. kertas hvs, VPKRT27, tinta" autocomplete="off">
        <ul id="hasil" class="hasil" hidden></ul>
    </div>

    <div class="tabel-wadah"><table class="tabel">
        <thead><tr><th>No</th><th>Nama barang</th><th class="c">Jumlah nota</th><th class="c">Jumlah terima</th><th>Satuan</th><th class="r">Harga satuan (Rp)</th><th class="r">Jumlah (Rp)</th><th>Keterangan</th><th></th></tr></thead>
        <tbody id="baris-bst"></tbody>
        <tfoot>
            <tr id="baris-kosong"><td colspan="9" class="muted">Belum ada barang. Cari lalu pilih barang di atas.</td></tr>
            <tr><td colspan="6" class="r"><strong>Total nilai</strong></td><td class="r"><strong id="total-nilai">0</strong></td><td colspan="2"></td></tr>
        </tfoot>
    </table></div>
    <p class="muted kecil"><span id="info-baris">0</span> dari {{ $maks }} baris. Stok bertambah sesuai jumlah dalam satuan terkecil (konversi ditampilkan di bawah nama barang). Barang nonaktif otomatis diaktifkan lagi.</p>
    <p class="muted kecil">Isi <strong>Jumlah nota</strong> sesuai nota penyedia, lalu Enter: <strong>Jumlah terima</strong> mengikuti otomatis. Bila barang yang benar-benar diterima berbeda, tekan Tab, ubah Jumlah terima, dan tulis penyebabnya di Keterangan (wajib). Stok bertambah sesuai jumlah terima.</p>

    <div class="kartu jarak">
        <h2 class="judul-kartu">Lampiran nota (opsional)</h2>
        <p class="muted kecil ket">Foto atau pindaian nota/faktur penyedia: PDF, JPG, atau PNG, maksimal {{ (int) round(config('simba.lampiran.maks_kb') / 1024) }} MB per berkas dan {{ config('simba.lampiran.maks_berkas') }} berkas. Hanya bisa dibuka lewat SIMBA. Bila formulir ditolak, pilih ulang berkasnya.</p>
        <input type="file" name="lampiran[]" multiple accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
    </div>

    <div class="aksi">
        <button type="submit" class="btn btn-primary" id="tombol-simpan">Terbitkan BST</button>
        <a href="{{ route('masuk.index') }}" class="btn btn-ghost">Batal</a>
    </div>
</form>

<script>window.SIMBA_MASUK = @json(['urlCari' => route('api.barang.cari_masuk'), 'maks' => $maks, 'awal' => $awal]);</script>
<script src="{{ asset('js/masuk.js') }}"></script>
<script src="{{ asset('js/tanggal-mundur.js') }}"></script>
@endsection
