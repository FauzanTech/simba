@extends('layouts.app')
@section('judul', $barang->exists ? 'Ubah Barang' : 'Barang Baru')
@section('isi')
<h1>{{ $barang->exists ? 'Ubah Barang' : 'Barang Baru' }}</h1>
@include('partials.galat')

<form method="post" action="{{ $barang->exists ? route('barang.perbarui', $barang) : route('barang.simpan') }}" class="form-kotak">
    @csrf
    @if ($barang->exists)
        @method('PUT')
    @endif

    @if ($barang->exists)
        <label>Kode barang (SAKTI) <input type="text" value="{{ $barang->kode }}" disabled></label>
    @else
        <label>Kode barang (SAKTI, 10-20 digit)
            <input type="text" name="kode" value="{{ old('kode') }}" inputmode="numeric" required>
            <small class="catatan">Daftarkan barangnya di SAKTI lebih dulu agar kode dan namanya sama.</small>
        </label>
    @endif
    <label>Nama barang (identik dengan SAKTI)
        <input type="text" name="nama_baku" value="{{ old('nama_baku', $barang->nama_baku) }}" maxlength="255" required>
    </label>
    <label>Satuan terkecil
        @if ($barang->exists && ($punyaMutasi ?? false))
            <input type="text" value="{{ $barang->satuan }}" disabled>
            <small class="catatan">Terkunci karena barang sudah punya riwayat stok.</small>
        @else
            <input type="text" name="satuan" value="{{ old('satuan', $barang->satuan) }}" maxlength="50" required>
        @endif
    </label>
    <label>Merek <input type="text" name="merek" value="{{ old('merek', $barang->merek) }}" maxlength="100"></label>
    <label>Tipe <input type="text" name="tipe" value="{{ old('tipe', $barang->tipe) }}" maxlength="150"></label>
    <label>Stok minimum
        <input type="number" name="stok_minimum" min="0" value="{{ old('stok_minimum', $barang->stok_minimum ?? 0) }}">
        <small class="catatan">0 = tanpa peringatan. Jika stok di bawah angka ini, barang ditandai menipis.</small>
    </label>
    <div class="aksi">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ route('barang.index') }}" class="btn btn-ghost">Batal</a>
    </div>
</form>
@endsection
