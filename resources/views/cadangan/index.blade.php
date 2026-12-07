@extends('layouts.app')
@section('judul', 'Cadangan')
@section('isi')
<h1>Cadangan Database <small>harian, disalin ke perangkat lain, dan diuji pemulihannya</small></h1>
@include('partials.galat')

@if ($galatKonfigurasi)
    <div class="alert alert-galat">{{ $galatKonfigurasi }}</div>
@elseif ($basi)
    <div class="alert alert-peringatan"><strong>Belum ada cadangan dalam 36 jam terakhir.</strong> Buat sekarang, lalu jadwalkan harian (petunjuk di bawah).</div>
@endif

<div class="dua" style="margin-bottom:16px">
    <div class="kartu">
        <strong>Lokasi</strong>
        <p class="kecil" style="margin:6px 0 0">Folder utama: <code>{{ $folder }}</code></p>
        <p class="kecil" style="margin:4px 0 0">
            Folder salinan:
            @if ($salinan !== '')
                <code>{{ $salinan }}</code>
            @else
                <span style="color:#b45309"><strong>belum diatur</strong>: cadangan hanya ada di komputer ini. Isi <code>SIMBA_CADANGAN_SALINAN</code> di .env (flashdisk atau folder jaringan).</span>
            @endif
        </p>
        <p class="muted kecil" style="margin:8px 0 0">Cadangan memuat seluruh data, termasuk akun pengguna. Simpan di tempat yang aman.</p>
    </div>
    <div class="kartu">
        <strong>Tindakan</strong>
        <div class="aksi" style="margin-top:8px">
            <form method="post" action="{{ route('cadangan.buat') }}" class="inline">
                @csrf
                <button type="submit" class="btn btn-primary">Buat cadangan sekarang</button>
            </form>
            <form method="post" action="{{ route('cadangan.uji') }}" class="inline" onsubmit="return confirm('Pulihkan cadangan terbaru ke database sementara untuk diperiksa? Database asli tidak diubah.')">
                @csrf
                <button type="submit" class="btn">Uji pemulihan cadangan terbaru</button>
            </form>
        </div>
        <p class="muted kecil" style="margin:8px 0 0">Uji pemulihan membuat database sementara, memeriksa jumlah data dan kecocokan stok dengan buku mutasi, lalu menghapusnya. Lakukan minimal sebulan sekali.</p>
    </div>
</div>

<h2>Berkas cadangan</h2>
<table class="tabel">
    <thead><tr><th>Berkas</th><th>Waktu</th><th class="r">Ukuran</th><th></th></tr></thead>
    <tbody>
    @forelse ($daftar as $b)
        <tr>
            <td class="kecil">{{ $b['nama'] }}</td>
            <td>{{ $b['waktu']->format('d/m/Y H:i') }}</td>
            <td class="r">{{ number_format($b['ukuran'] / 1024, 1, ',', '.') }} KB</td>
            <td class="kecil"><a href="{{ route('cadangan.unduh', $b['nama']) }}">Unduh</a></td>
        </tr>
    @empty
        <tr><td colspan="4" class="muted">Belum ada cadangan.</td></tr>
    @endforelse
    </tbody>
</table>

<h2>Riwayat</h2>
<table class="tabel">
    <thead><tr><th>Waktu</th><th>Aksi</th><th>Rincian</th></tr></thead>
    <tbody>
    @forelse ($riwayat as $l)
        <tr>
            <td class="kecil">{{ $l->waktu ? $l->waktu->format('d/m/Y H:i') : '' }}</td>
            <td>{{ $l->aksi }}</td>
            <td class="kecil">{{ json_encode($l->sesudah, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</td>
        </tr>
    @empty
        <tr><td colspan="3" class="muted">Belum ada catatan.</td></tr>
    @endforelse
    </tbody>
</table>

<h2>Menjadwalkan cadangan harian (Windows)</h2>
<div class="kartu kecil">
    <ol style="margin:0; padding-left:18px">
        <li>Buka <strong>Task Scheduler</strong> → <strong>Create Basic Task</strong> → nama “Cadangan SIMBA”, jadwal <strong>Daily</strong> (misalnya 17.30, sesudah jam kerja).</li>
        <li>Action <strong>Start a program</strong>. Program: jalur <code>php.exe</code> (Laragon: <code>C:\laragon\bin\php\php-8.x\php.exe</code>). Arguments: <code>artisan simba:cadangkan</code>. Start in: folder proyek SIMBA.</li>
        <li>Bila muncul galat “program tidak ditemukan”, isi <code>SIMBA_MYSQLDUMP</code> dan <code>SIMBA_MYSQL</code> di .env dengan jalur lengkap <code>mysqldump.exe</code> dan <code>mysql.exe</code>.</li>
        <li>Pastikan komputer menyala pada jam itu, lalu cek halaman ini keesokan harinya.</li>
    </ol>
</div>
@endsection
