<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · SIMBA</title>
<link rel="stylesheet" href="{{ asset('css/simba.css') }}">
</head>
<body class="login-page">
<a class="lewati" href="#form-masuk">Lewati ke formulir masuk</a>
<main class="login-shell">
    <section class="login-brand" aria-label="Informasi SIMBA">
        <div class="login-brand-top">
            <div class="logo"><img src="{{ asset('img/logo-bps.png') }}" alt="Logo Badan Pusat Statistik"></div>
            <span class="login-label">BPS KABUPATEN PANGKEP</span>
        </div>
        <div class="login-brand-copy">
            <p class="eyebrow">Sistem Informasi Mutasi Barang</p>
            <h1>Pengelolaan barang yang lebih tertib.</h1>
            <p>Kelola persediaan, catat mutasi, dan pantau laporan dalam satu tempat.</p>
        </div>
        <div class="login-brand-foot">
            <span>Persediaan</span><span>Mutasi</span><span>Pelaporan</span>
        </div>
        <div class="login-decoration" aria-hidden="true"></div>
    </section>
    <section class="login-panel">
        <div class="login-form-heading">
            <p class="eyebrow">Akses internal</p>
            <h2>Selamat datang</h2>
            <p class="sub">Masuk menggunakan akun SIMBA yang telah diberikan kepada Anda.</p>
        </div>
        @include('partials.galat')
        <form method="post" action="{{ route('login.proses') }}" id="form-masuk">
            @csrf
            <label>Username
                <input type="text" name="username" value="{{ old('username') }}" autocomplete="username" autofocus required>
            </label>
            <label>Kata sandi
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <label class="cek"><input type="checkbox" name="ingat" value="1"> Ingat saya di komputer ini</label>
            <button type="submit" class="btn btn-primary">Masuk ke SIMBA</button>
        </form>
        <p class="login-note">Untuk bantuan akses, silakan hubungi administrator aplikasi di kantor Anda.</p>
    </section>
</main>
</body>
</html>
