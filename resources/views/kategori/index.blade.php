@extends('layouts.app')
@section('judul', 'Kategori Barang')
@section('isi')
<h1>Kategori Barang <small>pengelompokan internal, tidak mengubah nama barang</small></h1>
@include('partials.galat')

<div class="kartu jarak">
    <h2 class="judul-kartu">Tambah kategori</h2>
    <form method="post" action="{{ route('kategori.simpan') }}">
        @csrf
        <label>Nama kategori <input type="text" name="nama" value="{{ old('nama') }}" maxlength="100" placeholder="mis. Alat Tulis Kantor" required></label>
        <div class="aksi"><button type="submit" class="btn btn-primary">Tambah</button></div>
    </form>
</div>

<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Kategori</th><th class="r">Jumlah barang</th><th></th></tr></thead>
    <tbody>
    @forelse ($kategori as $k)
        <tr>
            <td>
                <form method="post" action="{{ route('kategori.perbarui', $k) }}" class="sebaris">
                    @csrf
                    @method('PUT')
                    <input type="text" name="nama" value="{{ $k->nama }}" maxlength="100" required>
                    <button type="submit" class="btn btn-ghost btn-kecil">Simpan nama</button>
                </form>
            </td>
            <td class="r"><a href="{{ route('barang.index', ['kategori' => $k->id, 'status' => 'semua']) }}">{{ $k->barang_count }}</a></td>
            <td class="r">
                <form method="post" action="{{ route('kategori.hapus', $k) }}" class="inline" onsubmit="return confirm('Hapus kategori ini?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-ghost btn-kecil">Hapus</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="3" class="muted">Belum ada kategori.</td></tr>
    @endforelse
    </tbody>
</table></div>
<p class="muted kecil">Barang tanpa kategori: {{ $tanpa }}. Kategori dipilih saat menambah atau mengubah barang.</p>
@endsection
