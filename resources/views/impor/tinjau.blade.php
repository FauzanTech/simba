@extends('layouts.app')
@section('judul', 'Tinjau Impor UC')
@section('isi')
<h1>Tinjau Impor UC <small>#{{ $batch->id }} · {{ $batch->nama_file }}</small></h1>
@include('partials.galat')

<div class="kartu" style="margin-bottom:14px">
    <div><strong>{{ $batch->uakpb ?: 'UAKPB tidak terbaca' }}</strong> <span class="muted">{{ $batch->kode_uakpb }}</span></div>
    <div class="muted kecil">Tanggal cut-off: {{ $batch->tanggal_cutoff->format('d/m/Y') }} · Status:
        @if ($batch->status === 'disahkan')
            <span class="badge badge-ok">Disahkan {{ $batch->disahkan_pada ? $batch->disahkan_pada->format('d/m/Y H:i') : '' }}</span>
        @else
            <span class="badge badge-warn">Draft (belum ada data yang ditulis)</span>
        @endif
    </div>
</div>

<div class="kartu-ringkas">
    <div class="kartu"><div class="angka">{{ number_format($batch->jumlah_baris, 0, ',', '.') }}</div><div class="label">Baris barang terbaca</div></div>
    <div class="kartu"><div class="angka">{{ $batch->jumlah_bersaldo }}</div><div class="label">Bersaldo (akan aktif)</div></div>
    <div class="kartu"><div class="angka">{{ number_format($batch->total_saldo, 0, ',', '.') }}</div><div class="label">Total saldo (angka kontrol)</div></div>
    <div class="kartu"><div class="angka">{{ $batch->jumlah_siap - $batch->jumlah_bersaldo }}</div><div class="label">Saldo 0 (masuk master, nonaktif)</div></div>
    <div class="kartu"><div class="angka">{{ $batch->jumlah_lewati }}</div><div class="label">Dilewati</div></div>
    <div class="kartu"><div class="angka" style="color:{{ $batch->jumlah_galat > 0 ? '#b91c1c' : 'inherit' }}">{{ $batch->jumlah_galat }}</div><div class="label">Galat (tidak diimpor)</div></div>
</div>

<p class="muted kecil">Cocokkan angka kontrol dengan total saldo pada cetakan UC dari SAKTI sebelum mengesahkan.</p>

<div class="tab">
    @foreach (['bersaldo' => 'Bersaldo', 'siap' => 'Siap diimpor', 'lewati' => 'Dilewati', 'galat' => 'Galat', 'semua' => 'Semua'] as $kunci => $label)
        <a href="{{ route('impor.tinjau', ['batch' => $batch, 'status' => $kunci]) }}" class="{{ $status === $kunci ? 'on' : '' }}">{{ $label }}</a>
    @endforeach
</div>

<table class="tabel">
    <thead><tr><th>Baris</th><th>Kode</th><th>Nama barang</th><th>Satuan</th><th class="r">Saldo</th><th>Status</th><th>Catatan</th></tr></thead>
    <tbody>
    @forelse ($baris as $r)
        <tr>
            <td>{{ $r->baris_ke }}</td>
            <td class="kecil">{{ $r->kode }}</td>
            <td>{{ $r->nama }}</td>
            <td>{{ $r->satuan }}</td>
            <td class="r">{{ $r->saldo }}</td>
            <td>
                @if ($r->status === 'galat')
                    <span class="badge badge-bad">Galat</span>
                @elseif ($r->status === 'lewati')
                    <span class="badge badge-off">Dilewati</span>
                @else
                    <span class="badge badge-ok">Siap</span>
                @endif
            </td>
            <td class="kecil">{{ $r->pesan }}</td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">Tidak ada baris pada kategori ini.</td></tr>
    @endforelse
    </tbody>
</table>
@include('partials.pager', ['p' => $baris])

@if ($batch->status === 'draft')
    <h2>Sahkan impor</h2>
    <div class="kartu" style="max-width:640px">
        <p style="margin-top:0">Pengesahan menulis master barang dan saldo awal ke buku mutasi. Baris berstatus galat tidak ikut. Setelah disahkan, saldo awal hanya bisa dikoreksi lewat penyesuaian.</p>
        <form method="post" action="{{ route('impor.sahkan', $batch) }}">
            @csrf
            <label>Tanggal cut-off saldo awal
                <input type="date" name="tanggal_cutoff" value="{{ old('tanggal_cutoff', $batch->tanggal_cutoff->toDateString()) }}" max="{{ now()->toDateString() }}" style="max-width:200px" required>
            </label>
            <label class="cek" style="margin-top:10px"><input type="checkbox" name="konfirmasi" value="1" required> Angka kontrol sudah cocok dengan cetakan UC dari SAKTI.</label>
            <div class="aksi">
                <button type="submit" class="btn btn-primary">Sahkan dan tulis ke sistem</button>
            </div>
        </form>
        <form method="post" action="{{ route('impor.hapus', $batch) }}" class="aksi" onsubmit="return confirm('Hapus draft impor ini?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger btn-kecil">Hapus draft</button>
        </form>
    </div>
@endif
@endsection
