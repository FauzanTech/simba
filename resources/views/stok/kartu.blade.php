@extends('layouts.app')
@section('judul', 'Kartu Persediaan')
@section('isi')
@php
    $bolehNota = auth()->user()->punyaPeran('admin', 'pengurus_barang', 'operator_sakti', 'pimpinan');
@endphp
<h1>Kartu Persediaan <small>{{ $barang->nama_baku }}</small></h1>

<div class="kartu jarak">
    <span class="muted kecil">Kode</span> {{ $barang->kode }} ·
    <span class="muted kecil">Satuan</span> {{ $barang->satuan }} ·
    <span class="muted kecil">Stok saat ini</span> <strong>{{ number_format($barang->stok_saat_ini, 0, ',', '.') }}</strong>
    @if (! $barang->aktif) <span class="badge badge-off">Nonaktif</span> @endif
</div>

<form method="get" class="saring">
    <label>Dari <input type="date" name="dari" value="{{ $dari }}"></label>
    <label>Sampai <input type="date" name="sampai" value="{{ $sampai }}"></label>
    <button type="submit" class="btn">Terapkan</button>
    <a href="{{ route('laporan.excel', ['jenis' => 'kartu', 'barang' => $barang->id, 'dari' => $dari, 'sampai' => $sampai]) }}" class="btn btn-hijau"><x-ikon nama="unduh" /> Excel</a>
    <a href="{{ route('laporan.pdf', ['jenis' => 'kartu', 'barang' => $barang->id, 'dari' => $dari, 'sampai' => $sampai]) }}" target="_blank" class="btn"><x-ikon nama="cetak" /> PDF / Cetak</a>
    <a href="{{ route('stok.index') }}" class="btn btn-ghost">Kembali ke stok</a>
</form>

<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Tanggal</th><th>Jenis</th><th>Dokumen</th><th class="r">Masuk</th><th class="r">Keluar</th><th class="r">Saldo</th><th>Keterangan</th><th>Oleh</th></tr></thead>
    <tbody>
    @if ($dari)
        <tr class="redup"><td colspan="5">Saldo sebelum {{ \App\Support\Tanggal::pendek($dari) }}</td><td class="r"><strong>{{ number_format($saldoAwal, 0, ',', '.') }}</strong></td><td colspan="2"></td></tr>
    @endif
    @forelse ($baris as $b)
        @php $m = $b['mutasi']; @endphp
        <tr>
            <td>{{ $m->tanggal->format('d/m/Y') }}</td>
            <td class="tetap"><span class="arah {{ $m->jumlah > 0 ? 'arah-masuk' : 'arah-keluar' }}"></span>{{ $m->labelJenis() }}</td>
            <td class="kecil">
                @if ($m->ref_tipe === 'barang_keluar' && $m->ref_id && $bolehNota)
                    <a href="{{ route('keluar.show', $m->ref_id) }}">Nota</a>
                @elseif ($m->ref_tipe === 'barang_masuk' && $m->ref_id)
                    <a href="{{ route('masuk.show', $m->ref_id) }}">BST</a>
                @elseif ($m->ref_tipe === 'impor_batch')
                    Impor UC #{{ $m->ref_id }}
                @elseif ($m->ref_tipe === 'barang_keluar')
                    Nota
                @endif
            </td>
            <td class="r">{{ $m->jumlah > 0 ? number_format($m->jumlah, 0, ',', '.') : '' }}</td>
            <td class="r">{{ $m->jumlah < 0 ? number_format(-1 * $m->jumlah, 0, ',', '.') : '' }}</td>
            <td class="r"><strong>{{ number_format($b['saldo'], 0, ',', '.') }}</strong></td>
            <td class="kecil">{{ $m->keterangan }}</td>
            <td class="kecil">{{ $m->pembuat->name ?? '' }}</td>
        </tr>
    @empty
        <tr><td colspan="8" class="muted">Belum ada mutasi pada rentang ini.</td></tr>
    @endforelse
    </tbody>
</table></div>
@endsection
