@extends('layouts.app')
@section('judul', 'Rekonsiliasi ' . $rekon->tanggal_acuan->format('d/m/Y'))
@section('isi')
@php
    $bolehUbah = auth()->user()->punyaPeran('admin', 'pengurus_barang', 'operator_sakti') && ! $rekon->selesai();
    $bolehSesuaikan = auth()->user()->punyaPeran('admin', 'pengurus_barang');
    $label = \App\Models\RekonsiliasiBaris::LABEL;
@endphp
<h1>Rekonsiliasi {{ $rekon->tanggal_acuan->format('d/m/Y') }} <span class="muted">#{{ $rekon->id }}</span>
    @if ($rekon->selesai())
        <span class="badge badge-ok">Selesai</span>
    @else
        <span class="badge badge-warn">Draft</span>
    @endif
</h1>
@include('partials.galat')

<div class="kartu jarak">
    <div><strong>{{ $rekon->uakpb ?: 'UAKPB tidak terbaca' }}</strong> <span class="muted">{{ $rekon->kode_uakpb }}</span></div>
    <div class="muted kecil">Berkas: {{ $rekon->nama_file }} · dibuat {{ $rekon->pembuat->name ?? '-' }} {{ $rekon->created_at->format('d/m/Y H:i') }}
        @if ($rekon->selesai()) · diselesaikan {{ $rekon->diselesaikan_pada ? $rekon->diselesaikan_pada->format('d/m/Y H:i') : '' }} @endif
    </div>
    <div class="muted kecil">Stok SIMBA dihitung sampai {{ $rekon->tanggal_acuan->format('d/m/Y') }}. Selisih = SIMBA dikurangi SAKTI. {{ $rekon->jumlah_nol }} barang bersaldo nol di kedua sisi tidak ditampilkan.
        @if ($rekon->jumlah_galat_uc > 0) <strong>{{ $rekon->jumlah_galat_uc }} baris UC tidak terbaca.</strong> @endif
    </div>
</div>

<div class="kartu-ringkas">
    @foreach ($hitung as $kunci => $n)
        <div class="kartu"><div class="angka {{ ($n > 0 && $kunci !== 'cocok') ? 'angka-galat' : '' }}">{{ $n }}</div><div class="label">{{ $label[$kunci] }}</div></div>
    @endforeach
</div>

<div class="aksi aksi-atas">
    <a href="{{ route('rekon.excel', $rekon) }}" class="btn btn-hijau"><x-ikon nama="unduh" /> Excel</a>
    <a href="{{ route('rekon.pdf', ['rekon' => $rekon, 'unduh' => 1]) }}" class="btn"><x-ikon nama="unduh" /> PDF</a>
    @if ($bolehUbah)
        <form method="post" action="{{ route('rekon.selesai', $rekon) }}" class="inline" onsubmit="return confirm('Selesaikan rekonsiliasi? Catatan akan terkunci.')">
            @csrf
            <button type="submit" class="btn btn-primary">Selesaikan</button>
        </form>
        <form method="post" action="{{ route('rekon.hapus', $rekon) }}" class="inline" onsubmit="return confirm('Hapus draft rekonsiliasi ini?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Hapus draft</button>
        </form>
    @endif
    <a href="{{ route('rekon.index') }}" class="btn btn-ghost">Kembali</a>
</div>

<div class="tab">
    @foreach ($hitung as $kunci => $n)
        <a href="{{ route('rekon.show', ['rekon' => $rekon, 'status' => $kunci]) }}" class="{{ $status === $kunci ? 'on' : '' }}">{{ $label[$kunci] }} ({{ $n }})</a>
    @endforeach
    <a href="{{ route('rekon.show', ['rekon' => $rekon, 'status' => 'semua']) }}" class="{{ $status === 'semua' ? 'on' : '' }}">Semua</a>
</div>

@if ($bolehUbah)
<form method="post" action="{{ route('rekon.catatan', $rekon) }}">
    @csrf
@endif
<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Status</th><th>Kode</th><th>Nama barang</th><th>Satuan SAKTI</th><th class="r">SAKTI</th><th>Satuan SIMBA</th><th class="r">SIMBA</th><th class="r">Selisih</th><th>Catatan</th><th></th></tr></thead>
    <tbody>
    @forelse ($baris as $r)
        <tr>
            <td>
                @if ($r->status === 'cocok')
                    <span class="badge badge-ok">{{ $label[$r->status] }}</span>
                @elseif ($r->status === 'selisih')
                    <span class="badge badge-bad">{{ $label[$r->status] }}</span>
                @else
                    <span class="badge badge-warn">{{ $label[$r->status] ?? $r->status }}</span>
                @endif
            </td>
            <td class="kecil">{{ $r->kode }}</td>
            <td>{{ $r->nama }}</td>
            <td>{{ $r->satuan_sakti }}</td>
            <td class="r">{{ $r->saldo_sakti }}</td>
            <td>{{ $r->satuan_simba }}</td>
            <td class="r">{{ $r->saldo_simba }}</td>
            <td class="r"><strong>{{ $r->selisih !== null ? (($r->selisih > 0 ? '+' : '') . number_format($r->selisih, 0, ',', '.')) : '' }}</strong></td>
            <td>
                @if ($bolehUbah)
                    <input type="text" name="catatan[{{ $r->id }}]" value="{{ $r->catatan }}" maxlength="255">
                @else
                    <span class="kecil">{{ $r->catatan }}</span>
                @endif
            </td>
            <td class="kecil">
                @if ($r->barang_id)
                    <a href="{{ route('stok.kartu', $r->barang_id) }}">Kartu</a>
                    @if ($bolehSesuaikan && in_array($r->status, ['selisih', 'hanya_simba'], true))
                        · <a href="{{ route('penyesuaian.index', ['barang' => $r->barang_id, 'target' => $r->saldo_sakti_konversi ?? 0]) }}">Sesuaikan</a>
                    @endif
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="10" class="muted">Tidak ada baris pada kategori ini.</td></tr>
    @endforelse
    </tbody>
</table></div>
@if ($bolehUbah)
    <div class="aksi"><button type="submit" class="btn btn-primary">Simpan catatan halaman ini</button></div>
</form>
@endif
@include('partials.pager', ['p' => $baris])
@endsection
