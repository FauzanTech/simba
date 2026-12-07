<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('judul') · SIMBA</title>
<link rel="stylesheet" href="{{ asset('css/simba.css') }}">
</head>
<body>
<a class="lewati" href="#konten">Lewati ke konten utama</a>
@php
    $u = auth()->user();
    $lihat = $u->punyaPeran('admin', 'pengurus_barang', 'operator_sakti', 'pimpinan');
    $tulis = $u->punyaPeran('admin', 'pengurus_barang');
@endphp
<div class="app">
    <aside class="side" aria-label="Navigasi SIMBA">
        <div class="brand">
            <img src="{{ asset('img/logo-bps.png') }}" alt="BPS">
            <div><strong>SIMBA</strong><small>BPS Kab. Pangkep</small></div>
        </div>
        <nav aria-label="Menu utama">
            <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'on' : '' }}">Dashboard</a>
            <div class="judul">Transaksi</div>
            @if ($tulis)
                <a href="{{ route('masuk.create') }}" class="{{ request()->routeIs('masuk.create') ? 'on' : '' }}">Barang masuk · BST</a>
            @endif
            <a href="{{ route('masuk.index') }}" class="{{ request()->routeIs('masuk.index', 'masuk.show') ? 'on' : '' }}">Daftar BST</a>
            @if ($tulis)
                <a href="{{ route('keluar.create') }}" class="{{ request()->routeIs('keluar.create') ? 'on' : '' }}">Barang keluar</a>
            @endif
            @if ($lihat)
                <a href="{{ route('keluar.index') }}" class="{{ request()->routeIs('keluar.index', 'keluar.show') ? 'on' : '' }}">Daftar Nota</a>
            @endif
            <div class="judul">Persediaan</div>
            <a href="{{ route('stok.index') }}" class="{{ request()->routeIs('stok.*') ? 'on' : '' }}">Stok</a>
            @if ($lihat)
                <a href="{{ route('barang.index') }}" class="{{ request()->routeIs('barang.*') ? 'on' : '' }}">Master Barang</a>
            @endif
            @if ($tulis)
                <a href="{{ route('penyesuaian.index') }}" class="{{ request()->routeIs('penyesuaian.*') ? 'on' : '' }}">Penyesuaian stok</a>
                <a href="{{ route('impor.index') }}" class="{{ request()->routeIs('impor.*') ? 'on' : '' }}">Impor UC · saldo awal</a>
            @endif
            <div class="judul">Laporan</div>
            <a href="{{ route('laporan.index') }}" class="{{ request()->routeIs('laporan.*') ? 'on' : '' }}">Laporan</a>
            @if ($lihat)
                <a href="{{ route('rekon.index') }}" class="{{ request()->routeIs('rekon.*') ? 'on' : '' }}">Rekonsiliasi</a>
            @endif
            @if ($tulis)
                <div class="judul">Data pendukung</div>
                <a href="{{ route('pegawai.index') }}" class="{{ request()->routeIs('pegawai.*') ? 'on' : '' }}">Pegawai dan penerima</a>
            @endif
            @if ($u->punyaPeran('admin'))
                <div class="judul">Administrasi</div>
                <a href="{{ route('pengguna.index') }}" class="{{ request()->routeIs('pengguna.*') ? 'on' : '' }}">Pengguna</a>
                <a href="{{ route('pengaturan.edit') }}" class="{{ request()->routeIs('pengaturan.*') ? 'on' : '' }}">Pengaturan</a>
                <a href="{{ route('audit.index') }}" class="{{ request()->routeIs('audit.*') ? 'on' : '' }}">Jejak Audit</a>
                <a href="{{ route('cadangan.index') }}" class="{{ request()->routeIs('cadangan.*') ? 'on' : '' }}">Cadangan</a>
            @endif
        </nav>
        <div class="akun">
            <div>{{ $u->name }}<br><span style="color:#7f9bb6">{{ $u->labelPeran() }}</span></div>
            <div style="margin-top:6px">
                <a href="{{ route('akun.sandi') }}">Ganti kata sandi</a> ·
                <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Keluar</button></form>
            </div>
        </div>
    </aside>
    <main class="main" id="konten">
        <div class="main-inner">
        @if (session('sukses'))
            <div class="alert alert-sukses">{{ session('sukses') }}</div>
        @endif
        @if (session('peringatan'))
            <div class="alert alert-peringatan">{{ session('peringatan') }}</div>
        @endif
        @if (session('galat'))
            <div class="alert alert-galat">{{ session('galat') }}</div>
        @endif
        @yield('isi')
        </div>
    </main>
</div>
</body>
</html>
