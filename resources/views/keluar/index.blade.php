@extends('layouts.app')
@section('judul', 'Daftar Nota')
@section('isi')
<h1>Daftar Nota Pengambilan Barang</h1>

<form method="get" class="saring">
    <label>Cari <input type="search" name="q" value="{{ request('q') }}" placeholder="nomor, penerima, unit kerja"></label>
    <label>Dari <input type="date" name="dari" value="{{ request('dari') }}"></label>
    <label>Sampai <input type="date" name="sampai" value="{{ request('sampai') }}"></label>
    <label>Status
        <select name="status">
            <option value="">Semua</option>
            <option value="terbit" {{ request('status') === 'terbit' ? 'selected' : '' }}>Terbit</option>
            <option value="dibatalkan" {{ request('status') === 'dibatalkan' ? 'selected' : '' }}>Dibatalkan</option>
        </select>
    </label>
    <button type="submit" class="btn">Terapkan</button>
    @if (auth()->user()->punyaPeran('admin', 'pengurus_barang'))
        <a href="{{ route('keluar.create') }}" class="btn btn-keluar"><x-ikon nama="keluar" /> Catat barang keluar</a>
    @endif
</form>

<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Nomor</th><th>Tanggal</th><th>Penerima</th><th>Unit kerja</th><th>Permintaan</th><th class="r">Baris</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($daftar as $n)
        <tr class="{{ $n->status === 'dibatalkan' ? 'redup' : '' }}">
            <td><a href="{{ route('keluar.show', $n) }}">{{ $n->nomor }}</a></td>
            <td>{{ $n->tanggal->format('d/m/Y') }}</td>
            <td>{{ $n->penerima_nama }}</td>
            <td>{{ $n->unit_kerja }}</td>
            <td>{{ $n->permintaan }}</td>
            <td class="r">{{ $n->rinci_count }}</td>
            <td>
                @if ($n->status === 'dibatalkan')
                    <span class="badge badge-bad">Dibatalkan</span>
                @else
                    <span class="badge badge-ok">Terbit</span>
                @endif
            </td>
            <td class="kecil"><a href="{{ route('keluar.nota', $n) }}" target="_blank">Nota</a> · <a href="{{ route('keluar.pdf', $n) }}" target="_blank">PDF</a></td>
        </tr>
    @empty
        <tr><td colspan="8" class="muted">Belum ada nota.</td></tr>
    @endforelse
    </tbody>
</table></div>
@include('partials.pager', ['p' => $daftar])
@endsection
