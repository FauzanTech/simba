@extends('layouts.app')
@section('judul', 'Rekonsiliasi')
@section('isi')
<h1>Rekonsiliasi dengan SAKTI <small>UC (Bahan Opname) dibandingkan dengan stok SIMBA</small></h1>
@include('partials.galat')

@if (auth()->user()->punyaPeran('admin', 'pengurus_barang', 'operator_sakti'))
<div class="kartu" style="max-width:640px">
    <form method="post" action="{{ route('rekon.unggah') }}" enctype="multipart/form-data">
        @csrf
        <label>Berkas UC terbaru dari SAKTI (.xlsx)
            <input type="file" name="berkas" accept=".xlsx" required>
            <small class="catatan">Cetak Bahan Opname dari SAKTI pada tanggal yang ingin dicocokkan, lalu unggah di sini.</small>
        </label>
        <label style="margin-top:12px">Tanggal acuan
            <input type="date" name="tanggal_acuan" value="{{ old('tanggal_acuan') }}" max="{{ now()->toDateString() }}" style="max-width:200px">
            <small class="catatan">Stok SIMBA dihitung sampai tanggal ini. Kosongkan untuk memakai tanggal cetak di berkas UC.</small>
        </label>
        <div class="aksi"><button type="submit" class="btn btn-primary">Bandingkan</button></div>
    </form>
</div>
@endif

<h2>Riwayat rekonsiliasi</h2>
<table class="tabel">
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
</table>
@endsection
