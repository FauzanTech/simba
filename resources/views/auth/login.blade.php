<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · SIMBA</title>
@include('partials.tema')
<link rel="icon" href="{{ asset('img/logo-bps.png') }}">
<link rel="preload" href="{{ asset('fonts/ibm-plex-sans.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/simba.css') }}?v={{ filemtime(public_path('css/simba.css')) }}">
</head>
<body class="hal-masuk">
<main class="login">
    <button type="button" class="tombol-tema"><x-ikon nama="bulan" class="saat-terang" /><x-ikon nama="matahari" class="saat-gelap" /><span class="teks">Mode gelap</span></button>
    <div class="login-isi">
        <img class="logo" src="{{ asset('img/logo-bps.png') }}" alt="Logo Badan Pusat Statistik">
        <h1>SIMBA</h1>
        <p class="sub">Sistem Informasi Mutasi Barang<br>BPS Kabupaten Pangkajene dan Kepulauan</p>
        @include('partials.galat')
        <form method="post" action="{{ route('login.proses') }}">
            @csrf
            <label>Username
                <input type="text" name="username" value="{{ old('username') }}" autocomplete="username" autofocus required>
            </label>
            <label>Kata sandi
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button type="submit" class="btn btn-primary">Masuk</button>
            <p class="muted kecil">Sesi berakhir otomatis bila tidak dipakai {{ (int) config('session.lifetime') }} menit.</p>
        </form>
    </div>
</main>
<aside class="login-panel">
    <p class="login-kalimat">Setiap barang masuk dan keluar tercatat sampai saldo terakhir</p>
    <div class="kartu-contoh" aria-hidden="true">
        <div class="kc-kepala"><strong>Kartu persediaan</strong><span>Kertas HVS A4 70 gr</span><span>Satuan: Rim</span></div>
        <table>
            <thead><tr><th>Tanggal</th><th>Uraian</th><th class="r">Masuk</th><th class="r">Keluar</th><th class="r">Saldo</th></tr></thead>
            <tbody>
                <tr><td>01/12</td><td><span class="arah"></span>Saldo awal</td><td class="r"></td><td class="r"></td><td class="r">12</td></tr>
                <tr><td>03/12</td><td><span class="arah arah-masuk"></span>Barang masuk</td><td class="r">45</td><td class="r"></td><td class="r">57</td></tr>
                <tr><td>07/12</td><td><span class="arah arah-keluar"></span>Barang keluar</td><td class="r"></td><td class="r">6</td><td class="r">51</td></tr>
                <tr><td>10/12</td><td><span class="arah arah-keluar"></span>Barang keluar</td><td class="r"></td><td class="r">4</td><td class="r">47</td></tr>
                <tr><td>16/12</td><td><span class="arah arah-masuk"></span>Barang masuk</td><td class="r">20</td><td class="r"></td><td class="r">67</td></tr>
                <tr><td>21/12</td><td><span class="arah arah-keluar"></span>Barang keluar</td><td class="r"></td><td class="r">9</td><td class="r">58</td></tr>
            </tbody>
        </table>
        <span class="cap">Cocok dengan SAKTI</span>
    </div>
    <p class="login-ket">Contoh tampilan kartu persediaan</p>
</aside>
<script src="{{ asset('js/simba.js') }}?v={{ filemtime(public_path('js/simba.js')) }}"></script>
</body>
</html>
