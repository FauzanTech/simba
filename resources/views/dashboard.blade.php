@extends('layouts.app')
@section('judul', 'Dashboard')
@section('isi')
<div class="page-heading">
    <div>
        <p class="eyebrow">Beranda · SIMBA</p>
        <h1>Ringkasan persediaan</h1>
        <p class="page-intro">Pantau kondisi barang dan aktivitas pengelolaan persediaan BPS Kabupaten Pangkajene dan Kepulauan.</p>
    </div>
</div>

<div class="kartu-ringkas">
    <div class="kartu kartu-stat">
        <div class="label">Barang aktif</div>
        <div class="angka">{{ number_format($ringkas['barang_aktif'], 0, ',', '.') }}</div>
        <div class="stat-note">Dalam master persediaan</div>
    </div>
    <div class="kartu kartu-stat stat-warn">
        <div class="label">Stok kosong</div>
        <div class="angka">{{ number_format($ringkas['stok_kosong'], 0, ',', '.') }}</div>
        <div class="stat-note">Barang aktif tanpa stok</div>
    </div>
    <div class="kartu kartu-stat stat-orange">
        <div class="label">Perlu ditambah</div>
        <div class="angka">{{ number_format($ringkas['menipis'], 0, ',', '.') }}</div>
        <div class="stat-note">Di bawah stok minimum</div>
    </div>
    <div class="kartu kartu-stat">
        <div class="label">BST belum diinput ke SAKTI</div>
        <div class="angka"><a href="{{ route('masuk.index', ['sakti' => 'belum']) }}">{{ number_format($ringkas['bst_belum_sakti'], 0, ',', '.') }}</a></div>
        <div class="stat-note">Perlu tindak lanjut</div>
    </div>
    <div class="kartu kartu-stat">
        <div class="label">Nota hari ini</div>
        <div class="angka">{{ number_format($ringkas['nota_hari_ini'], 0, ',', '.') }}</div>
        <div class="stat-note">Nota pengambilan barang</div>
    </div>
    <div class="kartu kartu-stat">
        <div class="label">Nota bulan ini</div>
        <div class="angka">{{ number_format($ringkas['nota_bulan_ini'], 0, ',', '.') }}</div>
        <div class="stat-note">Akumulasi bulan berjalan</div>
    </div>
</div>

<div class="dua">
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Nota terbaru</h2>
                <p class="muted">Aktivitas pengeluaran barang terakhir.</p>
            </div>
            @if (auth()->user()->punyaPeran('admin', 'pengurus_barang', 'operator_sakti', 'pimpinan'))
                <a href="{{ route('keluar.index') }}" class="tautan-lanjut">Lihat semua</a>
            @endif
        </div>
        <div class="table-scroll">
        <table class="tabel">
            <thead><tr><th>Nomor</th><th>Tanggal</th><th>Penerima</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($terbaru as $n)
                <tr class="{{ $n->status === 'dibatalkan' ? 'redup' : '' }}">
                    <td>
                        @if (auth()->user()->punyaPeran('admin', 'pengurus_barang', 'operator_sakti', 'pimpinan'))
                            <a href="{{ route('keluar.show', $n) }}">{{ $n->nomor }}</a>
                        @else
                            {{ $n->nomor }}
                        @endif
                    </td>
                    <td>{{ $n->tanggal->format('d/m/Y') }}</td>
                    <td>{{ $n->penerima_nama }}</td>
                    <td>{{ $n->status === 'dibatalkan' ? 'Dibatalkan' : 'Terbit' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Belum ada nota.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Perlu perhatian</h2>
                <p class="muted">Barang yang kosong atau di bawah stok minimum.</p>
            </div>
            <a href="{{ route('stok.index') }}" class="tautan-lanjut">Lihat stok</a>
        </div>
        <div class="table-scroll">
        <table class="tabel">
            <thead><tr><th>Barang</th><th class="r">Stok</th><th class="r">Min</th></tr></thead>
            <tbody>
            @forelse ($kritis as $b)
                <tr>
                    <td><a href="{{ route('stok.kartu', $b) }}">{{ $b->nama_baku }}</a></td>
                    <td class="r">{{ $b->stok_saat_ini }} {{ $b->satuan }}</td>
                    <td class="r">{{ $b->stok_minimum }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="muted">Tidak ada. Atur stok minimum di Master Barang agar peringatan muncul di sini.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </section>
</div>
@endsection
