<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('judul') · SIMBA</title>
@include('partials.tema')
<link rel="icon" href="{{ asset('img/logo-bps.png') }}">
<link rel="preload" href="{{ asset('fonts/ibm-plex-sans.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/simba.css') }}?v={{ filemtime(public_path('css/simba.css')) }}">
</head>
<body>
@php
    $u = auth()->user();
    $lihat = $u->punyaPeran('admin', 'pengurus_barang', 'operator_sakti', 'pimpinan');
    $tulis = $u->punyaPeran('admin', 'pengurus_barang');
    $admin = $u->punyaPeran('admin');

    // [nama rute, label, ikon, pola rute aktif, boleh tampil]
    $menu = [
        '' => [
            ['dashboard', 'Dashboard', 'dashboard', ['dashboard'], true],
            ['masuk.create', 'Catat barang masuk', 'masuk', ['masuk.create'], $tulis],
            ['masuk.index', 'Daftar BST', 'dokumen', ['masuk.index', 'masuk.show'], true],
            ['keluar.create', 'Catat barang keluar', 'keluar', ['keluar.create'], $tulis],
            ['keluar.index', 'Daftar nota', 'nota', ['keluar.index', 'keluar.show'], $lihat],
            ['stok.index', 'Stok', 'stok', ['stok.*'], true],
            ['laporan.index', 'Laporan', 'laporan', ['laporan.*'], true],
            ['rekon.index', 'Rekonsiliasi', 'rekonsiliasi', ['rekon.*'], $lihat],
            ['barang.index', 'Master barang', 'daftar', ['barang.*'], $lihat],
        ],
        'Data' => [
            ['penyesuaian.index', 'Penyesuaian stok', 'penyesuaian', ['penyesuaian.*'], $tulis],
            ['impor.index', 'Impor UC (saldo awal)', 'unggah', ['impor.*'], $tulis],
            ['kategori.index', 'Kategori barang', 'kategori', ['kategori.*'], $tulis],
            ['pegawai.index', 'Pegawai / penerima', 'pegawai', ['pegawai.*'], $tulis],
        ],
        'Admin' => [
            ['pengguna.index', 'Pengguna', 'pengguna', ['pengguna.*'], $admin],
            ['pengaturan.edit', 'Pengaturan', 'pengaturan', ['pengaturan.*'], $admin],
            ['audit.index', 'Jejak audit', 'audit', ['audit.*'], $admin],
            ['cadangan.index', 'Cadangan', 'cadangan', ['cadangan.*'], $admin],
        ],
    ];
@endphp
<a class="lewati" href="#isi">Langsung ke isi</a>
<div class="app">
    <aside class="side" id="menu-samping">
        <div class="brand">
            <img src="{{ asset('img/logo-bps.png') }}" alt="Logo BPS">
            <div class="teks"><strong>SIMBA</strong><small>BPS Kab. Pangkep</small></div>
            <button type="button" class="btn tombol-menu" aria-expanded="false" aria-controls="menu-samping"><x-ikon nama="menu" /> Menu</button>
            <button type="button" class="tombol-lipat" aria-controls="menu-samping" aria-expanded="true" aria-label="Tutup menu samping"><x-ikon nama="panel" /></button>
        </div>
        <div class="pita" aria-hidden="true"><i></i><i></i></div>
        <nav aria-label="Menu utama">
            @foreach ($menu as $kelompok => $isiMenu)
                @php $tampil = array_filter($isiMenu, fn (array $m): bool => $m[4]); @endphp
                @continue($tampil === [])
                @if ($kelompok !== '')
                    <div class="judul"><span class="teks">{{ $kelompok }}</span></div>
                @endif
                @foreach ($tampil as [$rute, $labelMenu, $ikon, $pola])
                    <a href="{{ route($rute) }}" @class(['on' => request()->routeIs(...$pola)]) @if (request()->routeIs(...$pola)) aria-current="page" @endif title="{{ $labelMenu }}"><x-ikon :nama="$ikon" /><span class="teks">{{ $labelMenu }}</span></a>
                @endforeach
            @endforeach
        </nav>
        <div class="akun">
            <div class="siapa teks">{{ $u->name }}<small>{{ $u->labelPeran() }}</small></div>
            <div class="akun-aksi">
                <button type="button" class="tombol-tema"><x-ikon nama="bulan" class="saat-terang" /><x-ikon nama="matahari" class="saat-gelap" /><span class="teks">Mode gelap</span></button>
                <a href="{{ route('akun.sandi') }}" title="Ganti kata sandi"><x-ikon nama="kunci" /><span class="teks">Ganti kata sandi</span></a>
                <form method="post" action="{{ route('logout') }}">@csrf<button type="submit" title="Keluar"><x-ikon nama="logout" /><span class="teks">Keluar</span></button></form>
            </div>
        </div>
    </aside>
    <main class="main" id="isi">
        @foreach (['sukses' => 'sukses', 'peringatan' => 'peringatan', 'info' => 'info', 'galat' => 'galat'] as $kunci => $jenis)
            @if (session($kunci))
                <div class="alert alert-{{ $jenis }}" role="{{ $jenis === 'galat' ? 'alert' : 'status' }}">{{ session($kunci) }}</div>
            @endif
        @endforeach
        @yield('isi')
    </main>
</div>
<script src="{{ asset('js/simba.js') }}?v={{ filemtime(public_path('js/simba.js')) }}"></script>
</body>
</html>
