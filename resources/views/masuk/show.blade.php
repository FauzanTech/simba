@extends('layouts.app')
@section('judul', 'BST ' . $masuk->nomor)
@section('isi')
@php
    $tulis = auth()->user()->punyaPeran('admin', 'pengurus_barang');
    $bisaSakti = auth()->user()->punyaPeran('admin', 'pengurus_barang', 'operator_sakti');
    $nilaiTotal = 0;
@endphp
<h1>BST {{ $masuk->nomor }}
    @if ($masuk->dibatalkan())
        <span class="badge badge-bad">DIBATALKAN</span>
    @else
        <span class="badge badge-ok">Terbit</span>
        @if ($masuk->sudahDiinputSakti())
            <span class="badge badge-ok">Sudah diinput di SAKTI</span>
        @else
            <span class="badge badge-warn">Belum diinput di SAKTI</span>
        @endif
    @endif
</h1>
@include('partials.galat')

<div class="aksi" style="margin:0 0 14px">
    <a href="{{ route('masuk.bst', $masuk) }}" target="_blank" class="btn btn-primary">Buka BST (cetak)</a>
    <a href="{{ route('masuk.pdf', ['masuk' => $masuk, 'unduh' => 1]) }}" class="btn">Unduh PDF</a>
    @if ($tulis)
        <a href="{{ route('masuk.create', ['salin' => $masuk->id]) }}" class="btn btn-ghost">Buat pengganti (salin)</a>
    @endif
    @if ($bisaSakti && ! $masuk->dibatalkan())
        <form method="post" action="{{ route('masuk.sakti', $masuk) }}" class="inline">
            @csrf
            <button type="submit" class="btn btn-ghost">{{ $masuk->sudahDiinputSakti() ? 'Cabut tanda SAKTI' : 'Tandai sudah diinput di SAKTI' }}</button>
        </form>
    @endif
    <a href="{{ route('masuk.index') }}" class="btn btn-ghost">Kembali</a>
</div>

<div class="dua">
    <div class="kartu">
        <table class="kecil" style="border-collapse:collapse">
            <tr><td class="muted" style="padding:2px 14px 2px 0">Tanggal</td><td>{{ $masuk->tanggal->format('d/m/Y') }}</td></tr>
            <tr><td class="muted">Pihak Pertama</td><td>{{ $masuk->penyedia_nama }} ({{ $masuk->pihak1_jabatan }})</td></tr>
            <tr><td class="muted">Pihak Kedua</td><td>{{ $masuk->pihak2_nama }}, {{ $masuk->pihak2_jabatan }}</td></tr>
            <tr><td class="muted">Faktur/nota</td><td>{{ $masuk->no_nota }}</td></tr>
            <tr><td class="muted">Catatan</td><td>{{ $masuk->catatan }}</td></tr>
            <tr><td class="muted">Dibuat oleh</td><td>{{ $masuk->pembuat->name ?? '-' }} · {{ $masuk->created_at->format('d/m/Y H:i') }}</td></tr>
            @if ($masuk->sudahDiinputSakti())
                <tr><td class="muted">Diinput SAKTI</td><td>{{ $masuk->diinput_sakti_pada->format('d/m/Y H:i') }}</td></tr>
            @endif
        </table>
    </div>
    @if ($masuk->dibatalkan())
        <div class="kartu">
            <strong>Dibatalkan</strong> pada {{ $masuk->dibatalkan_pada ? $masuk->dibatalkan_pada->format('d/m/Y H:i') : '' }}<br>
            Alasan: {{ $masuk->alasan_batal }}<br>
            <span class="muted kecil">Stok sudah dikurangi lewat mutasi lawan; riwayat aslinya tetap tersimpan.</span>
        </div>
    @elseif ($tulis)
        <div class="kartu">
            <strong>Batalkan BST</strong>
            <p class="muted kecil" style="margin:4px 0 8px">BST tidak dihapus. Stok dikurangi kembali dan BST ditandai DIBATALKAN. Gagal bila barangnya sudah dikeluarkan sebagian.</p>
            <form method="post" action="{{ route('masuk.batal', $masuk) }}" onsubmit="return confirm('Batalkan BST ini dan kurangi stoknya?')">
                @csrf
                <label>Alasan pembatalan <input type="text" name="alasan" maxlength="255" required placeholder="mis. jumlah barang salah"></label>
                <button type="submit" class="btn btn-danger" style="margin-top:8px">Batalkan BST</button>
            </form>
        </div>
    @endif
</div>

<h2>Barang</h2>
<table class="tabel">
    <thead><tr><th>No</th><th>Description</th><th class="r">Qty</th><th>Satuan</th><th class="r">Masuk ke stok</th><th class="r">Harga satuan</th><th class="r">Jumlah (Rp)</th><th>Keterangan</th></tr></thead>
    <tbody>
    @foreach ($masuk->rinci as $r)
        @php $nilaiTotal += (float) $r->nilai; @endphp
        <tr>
            <td>{{ $r->urut }}</td>
            <td>{{ $r->nama_barang }}</td>
            <td class="r">{{ \App\Support\Angka::ribuan($r->jumlah) }}</td>
            <td>{{ $r->satuan }}</td>
            <td class="r">{{ \App\Support\Angka::ribuan($r->jumlah_terkecil) }} {{ $r->satuan_terkecil }}</td>
            <td class="r">{{ \App\Support\Angka::rupiah($r->harga_satuan) }}</td>
            <td class="r">{{ \App\Support\Angka::rupiah($r->nilai) }}</td>
            <td class="kecil">{{ $r->keterangan }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot>
        <tr><td colspan="6" class="r"><strong>Total nilai</strong></td><td class="r"><strong>{{ \App\Support\Angka::rupiah($nilaiTotal) }}</strong></td><td></td></tr>
    </tfoot>
</table>
@endsection
