<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · SIMBA</title>
<link rel="stylesheet" href="{{ asset('css/simba.css') }}">
</head>
<body>
<div class="login">
    <div class="logo"><img src="{{ asset('img/logo-bps.png') }}" alt="BPS"></div>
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
        <label class="cek"><input type="checkbox" name="ingat" value="1"> Ingat saya di komputer ini</label>
        <button type="submit" class="btn btn-primary" style="margin-top:12px">Masuk</button>
    </form>
</div>
</body>
</html>
