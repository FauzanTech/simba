@extends('layouts.app')
@section('judul', 'Nota ' . $keluar->nomor)
@section('isi')
<h1>Nota {{ $keluar->nomor }}
    @if ($keluar->dibatalkan())
        <span class="badge badge-bad">DIBATALKAN</span>
    @else
        <span class="badge badge-ok">Terbit</span>
    @endif
</h1>
@include('partials.galat')

<div class="aksi" style="margin:0 0 14px">
    <a href="{{ route('keluar.nota', $keluar) }}" target="_blank" class="btn btn-primary">Buka nota (cetak)</a>
    <a href="{{ route('keluar.pdf', ['keluar' => $keluar, 'unduh' => 1]) }}" class="btn">Unduh PDF</a>
    <a href="{{ route('keluar.index') }}" class="btn btn-ghost">Kembali</a>
</div>

<div class="dua">
    <div class="kartu">
        <table class="kecil" style="border-collapse:collapse">
            <tr><td class="muted" style="padding:2px 14px 2px 0">Tanggal</td><td>{{ $keluar->tanggal->format('d/m/Y') }}</td></tr>
            <tr><td class="muted">Penerima</td><td>{{ $keluar->penerima_nama }}{{ $keluar->penerima_nip ? ' (NIP ' . $keluar->penerima_nip . ')' : '' }}</td></tr>
            <tr><td class="muted">Unit kerja</td><td>{{ $keluar->unit_kerja }}</td></tr>
            <tr><td class="muted">Permintaan</td><td>{{ $keluar->permintaan }}</td></tr>
            <tr><td class="muted">Dibuat oleh</td><td>{{ $keluar->pembuat->name ?? '-' }} · {{ $keluar->created_at->format('d/m/Y H:i') }}</td></tr>
        </table>
    </div>
    @if ($keluar->dibatalkan())
        <div class="kartu">
            <strong>Dibatalkan</strong> pada {{ $keluar->dibatalkan_pada ? $keluar->dibatalkan_pada->format('d/m/Y H:i') : '' }}<br>
            Alasan: {{ $keluar->alasan_batal }}<br>
            <span class="muted kecil">Stok sudah dikembalikan lewat mutasi lawan; riwayat aslinya tetap tersimpan.</span>
        </div>
    @elseif (auth()->user()->punyaPeran('admin', 'pengurus_barang'))
        <div class="kartu">
            <strong>Batalkan nota</strong>
            <p class="muted kecil" style="margin:4px 0 8px">Nota tidak dihapus. Stok dikembalikan dan nota ditandai DIBATALKAN.</p>
            <form method="post" action="{{ route('keluar.batal', $keluar) }}" onsubmit="return confirm('Batalkan nota ini dan kembalikan stoknya?')">
                @csrf
                <label>Alasan pembatalan <input type="text" name="alasan" maxlength="255" required placeholder="mis. salah input jumlah"></label>
                <button type="submit" class="btn btn-danger" style="margin-top:8px">Batalkan nota</button>
            </form>
        </div>
    @endif
</div>

<h2>Barang</h2>
<table class="tabel">
    <thead><tr><th>No</th><th>Uraian/Nama Barang</th><th class="r">Jumlah</th><th>Satuan</th><th>Keterangan</th></tr></thead>
    <tbody>
    @foreach ($keluar->rinci as $r)
        <tr>
            <td>{{ $r->urut }}</td>
            <td>{{ $r->nama_barang }}</td>
            <td class="r">{{ $r->jumlah }}</td>
            <td>{{ $r->satuan }}</td>
            <td>{{ $r->keterangan }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
@endsection
