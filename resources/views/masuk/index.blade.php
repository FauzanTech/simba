@extends('layouts.app')
@section('judul', 'Daftar BST')
@section('isi')
<h1>Daftar Berita Acara Serah Terima (BST)</h1>

<form method="get" class="saring">
    <label>Cari <input type="search" name="q" value="{{ request('q') }}" placeholder="nomor, penyedia, faktur, kontrak"></label>
    <label>Dari <input type="date" name="dari" value="{{ request('dari') }}"></label>
    <label>Sampai <input type="date" name="sampai" value="{{ request('sampai') }}"></label>
    <label>Status
        <select name="status">
            <option value="">Semua</option>
            <option value="terbit" {{ request('status') === 'terbit' ? 'selected' : '' }}>Terbit</option>
            <option value="dibatalkan" {{ request('status') === 'dibatalkan' ? 'selected' : '' }}>Dibatalkan</option>
        </select>
    </label>
    <label>SAKTI
        <select name="sakti">
            <option value="">Semua</option>
            <option value="belum" {{ request('sakti') === 'belum' ? 'selected' : '' }}>Belum diinput</option>
            <option value="sudah" {{ request('sakti') === 'sudah' ? 'selected' : '' }}>Sudah diinput</option>
        </select>
    </label>
    <button type="submit" class="btn">Terapkan</button>
    @php $saring = request()->only(['q', 'dari', 'sampai', 'status', 'sakti']); @endphp
    <a href="{{ route('laporan.excel', ['jenis' => 'daftar-bst'] + $saring) }}" class="btn btn-hijau"><x-ikon nama="unduh" /> Excel</a>
    <a href="{{ route('laporan.pdf', ['jenis' => 'daftar-bst'] + $saring) }}" target="_blank" class="btn"><x-ikon nama="cetak" /> PDF / Cetak</a>
    @if (auth()->user()->punyaPeran('admin', 'pengurus_barang'))
        <a href="{{ route('masuk.create') }}" class="btn btn-primary"><x-ikon nama="masuk" /> Catat barang masuk</a>
    @endif
</form>

<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Nomor BST</th><th>Tanggal</th><th>Penyedia</th><th class="r">Baris</th><th class="r">Nilai (Rp)</th><th>SAKTI</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($daftar as $n)
        <tr class="{{ $n->status === 'dibatalkan' ? 'redup' : '' }}">
            <td><a href="{{ route('masuk.show', $n) }}">{{ $n->nomor }}</a></td>
            <td>{{ $n->tanggal->format('d/m/Y') }}</td>
            <td>{{ $n->penyedia_nama }}</td>
            <td class="r">{{ $n->rinci_count }}
                @if ((int) $n->selisih_count > 0)
                    <span class="badge badge-warn" title="Ada barang yang diterima berbeda dari nota">selisih {{ $n->selisih_count }}</span>
                @endif
            </td>
            <td class="r">{{ \App\Support\Angka::rupiah($n->nilai_total) }}</td>
            <td>
                @if ($n->status === 'dibatalkan')
                    -
                @elseif ($n->sudahDiinputSakti())
                    <span class="badge badge-ok">Sudah</span>
                @else
                    <span class="badge badge-warn">Belum</span>
                @endif
            </td>
            <td>
                @if ($n->status === 'dibatalkan')
                    <span class="badge badge-bad">Dibatalkan</span>
                @else
                    <span class="badge badge-ok">Terbit</span>
                @endif
            </td>
            <td class="kecil"><a href="{{ route('masuk.bst', $n) }}" target="_blank">BST</a> · <a href="{{ route('masuk.pdf', $n) }}" target="_blank">PDF</a></td>
        </tr>
    @empty
        <tr><td colspan="8" class="muted">Belum ada BST.</td></tr>
    @endforelse
    </tbody>
</table></div>
@include('partials.pager', ['p' => $daftar])
@endsection
