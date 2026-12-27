@extends('layouts.app')
@section('judul', 'Stok')
@section('isi')
<h1>Stok Persediaan <small>sisa stok saat ini</small></h1>

<form method="get" class="saring">
    <label>Cari <input type="search" name="q" value="{{ request('q') }}" placeholder="nama, kode, merek" autofocus></label>
    <label>Status
        <select name="status">
            <option value="aktif" {{ $status === 'aktif' ? 'selected' : '' }}>Aktif</option>
            <option value="nonaktif" {{ $status === 'nonaktif' ? 'selected' : '' }}>Nonaktif</option>
            <option value="semua" {{ $status === 'semua' ? 'selected' : '' }}>Semua</option>
        </select>
    </label>
    <label>Stok
        <select name="stok">
            <option value="">Semua</option>
            <option value="ada" {{ $stok === 'ada' ? 'selected' : '' }}>Ada stok</option>
            <option value="kosong" {{ $stok === 'kosong' ? 'selected' : '' }}>Kosong</option>
            <option value="menipis" {{ $stok === 'menipis' ? 'selected' : '' }}>Di bawah minimum</option>
        </select>
    </label>
    <label>Kategori
        <select name="kategori">
            <option value="">Semua</option>
            <option value="tanpa" {{ request('kategori') === 'tanpa' ? 'selected' : '' }}>(tanpa kategori)</option>
            @foreach ($kategori as $kt)
                <option value="{{ $kt->id }}" {{ (string) request('kategori') === (string) $kt->id ? 'selected' : '' }}>{{ $kt->nama }}</option>
            @endforeach
        </select>
    </label>
    <label>Kelompok
        <select name="kelompok">
            <option value="">Semua</option>
            @foreach ($kelompok as $k)
                <option value="{{ $k->kelompok }}" {{ request('kelompok') === $k->kelompok ? 'selected' : '' }}>{{ $k->kelompok }} ({{ $k->jumlah }})</option>
            @endforeach
        </select>
    </label>
    <button type="submit" class="btn">Terapkan</button>
</form>

<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Nama barang</th><th>Satuan</th><th class="r">Stok</th><th class="r">Min</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($barang as $b)
        <tr class="{{ $b->aktif ? '' : 'redup' }}">
            <td>{{ $b->nama_baku }}@if ($b->merek || $b->tipe) <span class="muted kecil">· {{ $b->merek }} {{ $b->tipe }}</span>@endif</td>
            <td>{{ $b->satuan }}</td>
            <td class="r"><strong>{{ number_format($b->stok_saat_ini, 0, ',', '.') }}</strong></td>
            <td class="r">{{ $b->stok_minimum }}</td>
            <td>
                @if (! $b->aktif)
                    <span class="badge badge-off">Nonaktif</span>
                @elseif ($b->statusStok() === 'kosong')
                    <span class="badge badge-bad">Kosong</span>
                @elseif ($b->statusStok() === 'menipis')
                    <span class="badge badge-warn">Menipis</span>
                @else
                    <span class="badge badge-ok">Tersedia</span>
                @endif
            </td>
            <td class="kecil"><a href="{{ route('stok.kartu', $b) }}">Kartu persediaan</a></td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">Tidak ada barang yang cocok.</td></tr>
    @endforelse
    </tbody>
</table></div>
@include('partials.pager', ['p' => $barang])
@endsection
