@extends('layouts.app')
@section('judul', 'Rekonsiliasi')
@section('isi')
<h1>Rekonsiliasi dengan SAKTI <small>UC (Bahan Opname) dibandingkan dengan stok SIMBA</small></h1>
@include('partials.galat')

@if (auth()->user()->punyaPeran('admin', 'pengurus_barang', 'operator_sakti'))
<div class="kartu lebar-form">
    <form method="post" action="{{ route('rekon.unggah') }}" enctype="multipart/form-data">
        @csrf
        <label>Berkas UC terbaru dari SAKTI (.xlsx atau .csv)
            <input type="file" name="berkas" accept=".xlsx,.csv" required>
            <small class="catatan">Cetak Bahan Opname dari SAKTI pada tanggal yang ingin dicocokkan, lalu unggah di sini.</small>
        </label>
        <label class="jarak-atas">Tanggal acuan
            <input type="date" name="tanggal_acuan" value="{{ old('tanggal_acuan') }}" max="{{ now()->toDateString() }}" class="pendek">
            <small class="catatan">Stok SIMBA dihitung sampai tanggal ini. Kosongkan untuk memakai tanggal cetak di berkas UC.</small>
        </label>
        <div class="aksi"><button type="submit" class="btn btn-primary">Bandingkan</button></div>
    </form>
</div>

<div class="kartu lebar-form jarak-atas">
    <form method="post" action="{{ route('rekon.manual') }}">
        @csrf
        <h2 class="judul-kartu">Atau ketik saldo SAKTI sendiri</h2>
        <p class="muted kecil ket">Untuk memeriksa sebagian barang tanpa berkas UC. Satu barang per baris: <code>nama atau kode ; saldo ; satuan</code>. Satuan boleh dikosongkan (dianggap sama dengan di SIMBA). Pemisah boleh titik koma, garis tegak (|), atau Tab dari Excel. Nama harus sama dengan nama di SAKTI.</p>
        <label>Tanggal acuan
            <input type="date" name="tanggal_acuan" value="{{ old('tanggal_acuan', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required class="pendek">
        </label>
        <label class="jarak-atas">Daftar saldo SAKTI
            <textarea name="daftar" rows="8" required placeholder="Pensil 2B ; 10 ; Buah&#10;1010301001000002 ; 5">{{ old('daftar') }}</textarea>
        </label>
        <label class="cek"><input type="checkbox" name="lengkap" value="1" @checked(old('lengkap'))> Daftar ini lengkap: barang SIMBA yang tidak saya ketik dianggap saldonya 0 di SAKTI</label>
        <div class="aksi"><button type="submit" class="btn btn-primary">Bandingkan</button></div>
    </form>
</div>
@endif

<h2>Riwayat rekonsiliasi</h2>
<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>#</th><th>Tanggal acuan</th><th>Berkas</th><th class="r">Selisih</th><th class="r">Satuan beda</th><th class="r">Hanya SAKTI</th><th class="r">Hanya SIMBA</th><th class="r">Cocok</th><th>Status</th><th>Oleh</th><th></th></tr></thead>
    <tbody>
    @forelse ($daftar as $r)
        <tr>
            <td>{{ $r->id }}</td>
            <td>{{ $r->tanggal_acuan->format('d/m/Y') }}</td>
            <td class="kecil">{{ $r->nama_file }}</td>
            <td class="r">{{ $r->jumlah_selisih }}</td>
            <td class="r">{{ $r->jumlah_satuan_beda }}</td>
            <td class="r">{{ $r->jumlah_hanya_sakti }}</td>
            <td class="r">{{ $r->jumlah_hanya_simba }}</td>
            <td class="r">{{ $r->jumlah_cocok }}</td>
            <td>
                @if ($r->selesai())
                    <span class="badge badge-ok">Selesai</span>
                @else
                    <span class="badge badge-warn">Draft</span>
                @endif
            </td>
            <td>{{ $r->pembuat->name ?? '-' }}</td>
            <td><a href="{{ route('rekon.show', $r) }}">Buka</a></td>
        </tr>
    @empty
        <tr><td colspan="11" class="muted">Belum ada rekonsiliasi.</td></tr>
    @endforelse
    </tbody>
</table></div>
@endsection
