<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('judul') · SIMBA</title>
<link rel="stylesheet" href="{{ asset('css/simba.css') }}">
</head>
<body>
@php
    $u = auth()->user();
    $lihat = $u->punyaPeran('admin', 'pengurus_barang', 'operator_sakti', 'pimpinan');
    $tulis = $u->punyaPeran('admin', 'pengurus_barang');
@endphp
<div class="app">
    <aside class="side">
        <div class="brand">
            <img src="{{ asset('img/logo-bps.png') }}" alt="BPS">
            <div><strong>SIMBA</strong><small>BPS Kab. Pangkep</small></div>
        </div>
        <nav>
            <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'on' : '' }}">Dashboard</a>
            @if ($tulis)
                <a href="{{ route('keluar.create') }}" class="{{ request()->routeIs('keluar.create') ? 'on' : '' }}">+ Barang Keluar</a>
            @endif
            @if ($lihat)
                <a href="{{ route('keluar.index') }}" class="{{ request()->routeIs('keluar.index', 'keluar.show') ? 'on' : '' }}">Daftar Nota</a>
            @endif
            <a href="{{ route('stok.index') }}" class="{{ request()->routeIs('stok.*') ? 'on' : '' }}">Stok</a>
            @if ($lihat)
                <a href="{{ route('barang.index') }}" class="{{ request()->routeIs('barang.*') ? 'on' : '' }}">Master Barang</a>
            @endif
            @if ($tulis)
                <div class="judul">Data</div>
                <a href="{{ route('impor.index') }}" class="{{ request()->routeIs('impor.*') ? 'on' : '' }}">Impor UC (Saldo Awal)</a>
                <a href="{{ route('pegawai.index') }}" class="{{ request()->routeIs('pegawai.*') ? 'on' : '' }}">Pegawai / Penerima</a>
            @endif
            @if ($u->punyaPeran('admin'))
                <div class="judul">Admin</div>
                <a href="{{ route('pengguna.index') }}" class="{{ request()->routeIs('pengguna.*') ? 'on' : '' }}">Pengguna</a>
                <a href="{{ route('pengaturan.edit') }}" class="{{ request()->routeIs('pengaturan.*') ? 'on' : '' }}">Pengaturan</a>
                <a href="{{ route('audit.index') }}" class="{{ request()->routeIs('audit.*') ? 'on' : '' }}">Jejak Audit</a>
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
    <main class="main">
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
    </main>
</div>
</body>
</html>
