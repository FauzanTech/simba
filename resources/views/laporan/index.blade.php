@extends('layouts.app')
@section('judul', 'Laporan')
@section('isi')
<h1>Laporan <small>satu isi untuk layar, Excel, dan PDF</small></h1>

<div class="dua">
    <div class="kartu">
        <h2 class="judul-kartu">Stok saat ini</h2>
        <p class="muted kecil ket">Sisa stok per barang aktif, dalam satuan terkecil.</p>
        <form method="get">
            <label class="cek"><input type="checkbox" name="kosong" value="1"> Termasuk barang berstok kosong</label>
            <div class="aksi">
                <button type="submit" class="btn btn-primary" formaction="{{ route('laporan.tampil', 'stok') }}">Lihat</button>
                <button type="submit" class="btn btn-hijau" formaction="{{ route('laporan.excel', 'stok') }}">Excel</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.pdf', 'stok') }}" formtarget="_blank">PDF</button>
            </div>
        </form>
    </div>

    <div class="kartu">
        <h2 class="judul-kartu">Mutasi per periode</h2>
        <p class="muted kecil ket">Saldo awal, masuk, keluar, penyesuaian, saldo akhir per barang.</p>
        <form method="get">
            <div class="grid-3">
                <label>Periode cepat
                    <select name="periode" class="periode-cepat">
                        <option value="">Atur tanggal sendiri</option>
                        @foreach ($periode as $kode => $p)
                            <option value="{{ $kode }}" data-dari="{{ $p['dari'] }}" data-sampai="{{ $p['sampai'] }}">{{ $p['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Dari <input type="date" name="dari" value="{{ $dari }}" required></label>
                <label>Sampai <input type="date" name="sampai" value="{{ $sampai }}" required></label>
            </div>
            <div class="aksi">
                <button type="submit" class="btn btn-primary" formaction="{{ route('laporan.tampil', 'mutasi') }}">Lihat</button>
                <button type="submit" class="btn btn-hijau" formaction="{{ route('laporan.excel', 'mutasi') }}">Excel</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.pdf', 'mutasi') }}" formtarget="_blank">PDF</button>
            </div>
        </form>
    </div>

    <div class="kartu">
        <h2 class="judul-kartu">Rekap pengambilan barang</h2>
        <p class="muted kecil ket">Dasar penginputan pengeluaran di SAKTI. Nota yang dibatalkan tidak dihitung.</p>
        <form method="get">
            <div class="grid-3">
                <label>Periode cepat
                    <select name="periode" class="periode-cepat">
                        <option value="">Atur tanggal sendiri</option>
                        @foreach ($periode as $kode => $p)
                            <option value="{{ $kode }}" data-dari="{{ $p['dari'] }}" data-sampai="{{ $p['sampai'] }}">{{ $p['label'] }}</option>
                        @endforeach
                    </select>
                </label>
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
                <button type="submit" class="btn btn-hijau" formaction="{{ route('laporan.excel', 'pengambilan') }}">Excel</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.pdf', 'pengambilan') }}" formtarget="_blank">PDF</button>
            </div>
        </form>
    </div>

    <div class="kartu">
        <h2 class="judul-kartu">Selisih penerimaan (nota vs fisik)</h2>
        <p class="muted kecil ket">Barang yang diterima berbeda dari nota penyedia, lengkap dengan penyebabnya. BST yang dibatalkan tidak dihitung.</p>
        <form method="get">
            <div class="grid-3">
                <label>Periode cepat
                    <select name="periode" class="periode-cepat">
                        <option value="">Atur tanggal sendiri</option>
                        @foreach ($periode as $kode => $p)
                            <option value="{{ $kode }}" data-dari="{{ $p['dari'] }}" data-sampai="{{ $p['sampai'] }}">{{ $p['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Dari <input type="date" name="dari" value="{{ $dari }}" required></label>
                <label>Sampai <input type="date" name="sampai" value="{{ $sampai }}" required></label>
            </div>
            <div class="aksi">
                <button type="submit" class="btn btn-primary" formaction="{{ route('laporan.tampil', 'selisih') }}">Lihat</button>
                <button type="submit" class="btn btn-hijau" formaction="{{ route('laporan.excel', 'selisih') }}">Excel</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.pdf', 'selisih') }}" formtarget="_blank">PDF</button>
            </div>
        </form>
    </div>
    <div class="kartu">
        <h2 class="judul-kartu">Ketepatan pencatatan</h2>
        <p class="muted kecil ket">Berapa persen nota dan BST dicatat pada hari kejadian (target {{ (int) config('simba.target_tepat_persen') }}%), atau daftar yang dicatat terlambat.</p>
        <form method="get">
            <div class="grid-3">
                <label>Periode cepat
                    <select name="periode" class="periode-cepat">
                        <option value="">Atur tanggal sendiri</option>
                        @foreach ($periode as $kode => $p)
                            <option value="{{ $kode }}" data-dari="{{ $p['dari'] }}" data-sampai="{{ $p['sampai'] }}">{{ $p['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Dari <input type="date" name="dari" value="{{ $dari }}" required></label>
                <label>Sampai <input type="date" name="sampai" value="{{ $sampai }}" required></label>
                <label>Bentuk
                    <select name="mode">
                        <option value="ringkas">Ringkasan per jenis</option>
                        <option value="terlambat">Daftar yang terlambat</option>
                    </select>
                </label>
            </div>
            <div class="aksi">
                <button type="submit" class="btn btn-primary" formaction="{{ route('laporan.tampil', 'ketepatan') }}">Lihat</button>
                <button type="submit" class="btn btn-hijau" formaction="{{ route('laporan.excel', 'ketepatan') }}">Excel</button>
                <button type="submit" class="btn" formaction="{{ route('laporan.pdf', 'ketepatan') }}" formtarget="_blank">PDF</button>
            </div>
        </form>
    </div>
</div>
<p class="muted kecil ket">Laporan lain: <a href="{{ route('masuk.index') }}">Daftar BST</a>, <a href="{{ route('keluar.index') }}">Daftar Nota</a>, dan hasil <a href="{{ route('rekon.index') }}">Rekonsiliasi</a> (Excel dan PDF ada di halaman masing-masing).</p>

<script>
(function () {
    // Memilih periode cepat mengisi tanggal Dari dan Sampai (rentang dihitung server); mengubah tanggal sendiri mengembalikan ke "atur sendiri".
    document.querySelectorAll('select.periode-cepat').forEach(function (sel) {
        var form = sel.form, dari = form.querySelector('[name=dari]'), sampai = form.querySelector('[name=sampai]');
        sel.addEventListener('change', function () {
            var o = sel.options[sel.selectedIndex];
            if (o.dataset.dari) { dari.value = o.dataset.dari; sampai.value = o.dataset.sampai; }
        });
        [dari, sampai].forEach(function (el) { el.addEventListener('input', function () { sel.value = ''; }); });
    });
})();
</script>
@endsection
