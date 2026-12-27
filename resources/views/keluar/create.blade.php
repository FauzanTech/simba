@extends('layouts.app')
@section('judul', 'Barang Keluar Baru')
@section('isi')
<h1>Barang Keluar Baru <small>menghasilkan Nota Pengambilan Barang</small></h1>
@include('partials.galat')

<form method="post" action="{{ route('keluar.store') }}" id="form-keluar" autocomplete="off">
    @csrf
    <div class="kartu grid-3">
        <label>Tanggal
            <input type="date" name="tanggal" value="{{ old('tanggal', $hariIni) }}" max="{{ $hariIni }}" @if ($kunciPeriode) min="{{ \Illuminate\Support\Carbon::parse($kunciPeriode)->addDay()->toDateString() }}" @endif data-hari-ini="{{ $hariIni }}" required>
            @if ($kunciPeriode)
                <small class="catatan">Periode sampai {{ \App\Support\Tanggal::pendek($kunciPeriode) }} dikunci (sudah direkonsiliasi tanpa selisih). Pilih tanggal setelahnya.</small>
            @endif
        </label>
        <label>Penerima (Penanggung Jawab)
            <select name="pegawai_id" id="pegawai" required>
                <option value="">- pilih pegawai -</option>
                @foreach ($pegawai as $p)
                    <option value="{{ $p->id }}" data-unit="{{ $p->unit_kerja }}" {{ (string) old('pegawai_id') === (string) $p->id ? 'selected' : '' }}>{{ $p->nama }}{{ $p->unit_kerja ? ' - ' . $p->unit_kerja : '' }}</option>
                @endforeach
            </select>
            <small class="catatan">Belum ada di daftar? <a href="{{ route('pegawai.index') }}">Tambah pegawai</a></small>
        </label>
        <label>Unit kerja
            <input type="text" name="unit_kerja" id="unit-kerja" value="{{ old('unit_kerja') }}" maxlength="150" placeholder="terisi otomatis dari pegawai">
        </label>
        <label>Permintaan ATK/ARK
            <input type="text" name="permintaan" value="{{ old('permintaan', $permintaanBawaan) }}" maxlength="100" list="daftar-permintaan">
            <datalist id="daftar-permintaan"><option value="ATK"></option><option value="ARK"></option><option value="ATK/ARK"></option></datalist>
        </label>
    </div>

    <div class="kotak">
        <label for="cari">Cari barang (ketik nama, merek, atau kode, lalu Enter)</label>
        <input type="search" id="cari" placeholder="mis. pensil, kertas hvs, tinta epson" autocomplete="off">
        <ul id="hasil" class="hasil" hidden></ul>
    </div>

    <div class="tabel-wadah"><table class="tabel">
        <thead><tr><th>No</th><th>Nama barang</th><th class="r">Stok</th><th class="c">Jumlah</th><th>Satuan</th><th>Keterangan</th><th></th></tr></thead>
        <tbody id="baris-nota"></tbody>
        <tfoot><tr id="baris-kosong"><td colspan="7" class="muted">Belum ada barang. Cari lalu pilih barang di atas.</td></tr></tfoot>
    </table></div>
    <p class="muted kecil"><span id="info-baris">0</span> dari {{ $maks }} baris (satu nota = satu formulir kertas).</p>

    <div class="aksi">
        <button type="submit" class="btn btn-keluar" id="tombol-simpan">Terbitkan nota</button>
        <a href="{{ route('keluar.index') }}" class="btn btn-ghost">Batal</a>
    </div>
</form>

<script>window.SIMBA_KELUAR = @json(['urlCari' => route('api.barang.cari'), 'maks' => $maks, 'awal' => $awal]);</script>
<script src="{{ asset('js/keluar.js') }}"></script>
<script src="{{ asset('js/tanggal-mundur.js') }}"></script>
@endsection
