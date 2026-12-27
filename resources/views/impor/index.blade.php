@extends('layouts.app')
@section('judul', 'Impor UC')
@section('isi')
<h1>Impor UC <small>Bahan Opname SAKTI sebagai modal awal: master barang dan saldo awal</small></h1>
@include('partials.galat')

<div class="kartu lebar-form">
    <form method="post" action="{{ route('impor.unggah') }}" enctype="multipart/form-data">
        @csrf
        <label>Berkas UC (.xlsx atau .csv)
            <input type="file" name="berkas" accept=".xlsx,.csv" required>
            <small class="catatan">Contoh: UC_PER014_Bahan_Opname_Fisik.xlsx. Berkas tidak langsung disimpan: Anda akan melihat pratinjau dulu. Untuk CSV, baris judul harus memuat Kode Barang, Nama Barang, Satuan, dan Saldo; pemisah koma, titik koma, atau Tab; kolom Kode Barang harus berformat Teks.</small>
        </label>
        <label class="jarak-atas">Tanggal cut-off saldo awal
            <input type="date" name="tanggal_cutoff" value="{{ old('tanggal_cutoff') }}" max="{{ now()->toDateString() }}" class="pendek">
            <small class="catatan">Kosongkan untuk memakai tanggal cetak di berkas UC.</small>
        </label>
        <div class="aksi"><button type="submit" class="btn btn-primary">Baca dan periksa berkas</button></div>
    </form>
</div>

<h2>Riwayat impor</h2>
<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>#</th><th>Berkas</th><th>Cut-off</th><th class="r">Baris</th><th class="r">Bersaldo</th><th class="r">Galat</th><th>Status</th><th>Oleh</th><th></th></tr></thead>
    <tbody>
    @forelse ($batch as $b)
        <tr>
            <td>{{ $b->id }}</td>
            <td>{{ $b->nama_file }}</td>
            <td>{{ $b->tanggal_cutoff->format('d/m/Y') }}</td>
            <td class="r">{{ number_format($b->jumlah_baris, 0, ',', '.') }}</td>
            <td class="r">{{ $b->jumlah_bersaldo }}</td>
            <td class="r">{{ $b->jumlah_galat }}</td>
            <td>
                @if ($b->status === 'disahkan')
                    <span class="badge badge-ok">Disahkan</span>
                @else
                    <span class="badge badge-warn">Draft</span>
                @endif
            </td>
            <td>{{ $b->pembuat->name ?? '-' }}</td>
            <td><a href="{{ route('impor.tinjau', $b) }}">{{ $b->status === 'disahkan' ? 'Lihat' : 'Tinjau' }}</a></td>
        </tr>
    @empty
        <tr><td colspan="9" class="muted">Belum ada impor.</td></tr>
    @endforelse
    </tbody>
</table></div>
@endsection
