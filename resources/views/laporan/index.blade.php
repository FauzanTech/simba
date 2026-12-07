@extends('layouts.app')
@section('judul', 'Laporan')
@section('isi')
<h1>Laporan <small>satu isi untuk layar, Excel, dan PDF</small></h1>

<div class="dua">
    <div class="kartu">
        <strong>Stok saat ini</strong>
        <p class="muted kecil" style="margin:4px 0 8px">Sisa stok per barang aktif, dalam satuan terkecil.</p>
        <form method="get">
            <label class="cek"><input type="checkbox" name="kosong" value="1"> Termasuk barang berstok kosong</label>
            <div class="aksi">
                <button type="submit" class="btn btn-primary" formaction="{{ route('laporan.tampil', 'stok') }}">Lihat</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.excel', 'stok') }}">Excel</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.pdf', 'stok') }}" formtarget="_blank">PDF</button>
            </div>
        </form>
    </div>

    <div class="kartu">
        <strong>Mutasi per periode</strong>
        <p class="muted kecil" style="margin:4px 0 8px">Saldo awal, masuk, keluar, penyesuaian, saldo akhir per barang.</p>
        <form method="get">
            <div class="grid-3" style="margin-bottom:0">
                <label>Dari <input type="date" name="dari" value="{{ $dari }}" required></label>
                <label>Sampai <input type="date" name="sampai" value="{{ $sampai }}" required></label>
            </div>
            <div class="aksi">
                <button type="submit" class="btn btn-primary" formaction="{{ route('laporan.tampil', 'mutasi') }}">Lihat</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.excel', 'mutasi') }}">Excel</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.pdf', 'mutasi') }}" formtarget="_blank">PDF</button>
            </div>
        </form>
    </div>

    <div class="kartu">
        <strong>Rekap pengambilan barang</strong>
        <p class="muted kecil" style="margin:4px 0 8px">Dasar penginputan pengeluaran di SAKTI. Nota yang dibatalkan tidak dihitung.</p>
        <form method="get">
            <div class="grid-3" style="margin-bottom:0">
                <label>Dari <input type="date" name="dari" value="{{ $dari }}" required></label>
                <label>Sampai <input type="date" name="sampai" value="{{ $sampai }}" required></label>
                <label>Bentuk
                    <select name="mode">
                        <option value="barang">Total per barang</option>
                        <option value="penerima">Per penerima</option>
                        <option value="rinci">Baris demi baris</option>
                    </select>
                </label>
            </div>
            <div class="aksi">
                <button type="submit" class="btn btn-primary" formaction="{{ route('laporan.tampil', 'pengambilan') }}">Lihat</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.excel', 'pengambilan') }}">Excel</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.pdf', 'pengambilan') }}" formtarget="_blank">PDF</button>
            </div>
        </form>
    </div>
</div>
<p class="muted kecil" style="margin-top:14px">Laporan lain: <a href="{{ route('masuk.index') }}">Daftar BST</a>, <a href="{{ route('keluar.index') }}">Daftar Nota</a>, dan hasil <a href="{{ route('rekon.index') }}">Rekonsiliasi</a> (Excel dan PDF ada di halaman masing-masing).</p>
@endsection
