@extends('layouts.app')
@section('judul', 'Dashboard')
@section('isi')
<h1>Dashboard</h1>

<div class="kartu-ringkas">
    <div class="kartu"><div class="angka">{{ number_format($ringkas['barang_aktif'], 0, ',', '.') }}</div><div class="label">Barang aktif</div></div>
    <div class="kartu"><div class="angka">{{ $ringkas['stok_kosong'] }}</div><div class="label">Barang aktif stok kosong</div></div>
    <div class="kartu"><div class="angka">{{ $ringkas['menipis'] }}</div><div class="label">Di bawah stok minimum</div></div>
    <div class="kartu"><div class="angka">{{ $ringkas['nota_hari_ini'] }}</div><div class="label">Nota hari ini</div></div>
    <div class="kartu"><div class="angka">{{ $ringkas['nota_bulan_ini'] }}</div><div class="label">Nota bulan ini</div></div>
</div>

<div class="dua">
    <div>
        <h2>Nota terbaru</h2>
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
    <div>
        <h2>Perlu perhatian (stok kosong / menipis)</h2>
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
</div>
@endsection
