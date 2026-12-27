@extends('layouts.app')
@section('judul', $l['judul'])
@section('isi')
<h1>{{ $l['judul'] }}</h1>
<p class="subjudul">{{ $l['subjudul'] }}</p>

<div class="aksi aksi-atas">
    <a href="{{ route('laporan.excel', ['jenis' => $jenis] + $query) }}" class="btn btn-primary"><x-ikon nama="unduh" /> Unduh Excel</a>
    <a href="{{ route('laporan.pdf', ['jenis' => $jenis, 'unduh' => 1] + $query) }}" class="btn"><x-ikon nama="unduh" /> Unduh PDF</a>
    <a href="{{ route('laporan.pdf', ['jenis' => $jenis] + $query) }}" target="_blank" class="btn btn-ghost">Pratinjau PDF</a>
    <a href="{{ route('laporan.index') }}" class="btn btn-ghost">Laporan lain</a>
</div>

<div class="tabel-wadah"><table class="tabel">
    <thead>
        <tr>
            @foreach ($l['kolom'] as $k)
                <th class="{{ $k['rata'] === 'kanan' ? 'r' : ($k['rata'] === 'tengah' ? 'c' : '') }}">{{ $k['label'] }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
    @forelse ($l['baris'] as $b)
        <tr>
            @foreach ($l['kolom'] as $k)
                <td class="{{ $k['rata'] === 'kanan' ? 'r' : ($k['rata'] === 'tengah' ? 'c' : '') }}">{{ \App\Support\Angka::format($b[$k['kunci']] ?? null, $k['format']) }}</td>
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($l['kolom']) }}" class="muted">Tidak ada data pada kriteria ini.</td></tr>
    @endforelse
    </tbody>
</table></div>
@if (! empty($l['catatan']))
    <p class="muted kecil">{{ $l['catatan'] }}</p>
@endif
@isset($penyerahan)
    @include('laporan._penyerahan')
@endisset
@endsection
