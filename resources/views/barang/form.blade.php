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

    @if ($barang->exists && ! $barang->kodeSementara())
        <label>Kode barang (SAKTI) <input type="text" value="{{ $barang->kode }}" disabled></label>
    @elseif ($barang->exists)
        <label>Kode barang: sementara ({{ $barang->kode }})
            <input type="text" name="kode" value="{{ old('kode') }}" inputmode="numeric" placeholder="isi kode SAKTI bila sudah ada">
            <small class="catatan">Kosongkan untuk tetap memakai kode sementara. Setelah diganti dengan kode SAKTI (10-20 digit), kode tidak bisa diubah lagi.</small>
        </label>
    @else
        <label>Kode barang (SAKTI, 10-20 digit)
            <input type="text" name="kode" value="{{ old('kode') }}" inputmode="numeric" placeholder="boleh dikosongkan">
            <small class="catatan">Barang baru yang belum punya kode SAKTI? Kosongkan: SIMBA memberi kode sementara, ganti lewat Ubah setelah barangnya diinput di SAKTI.</small>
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
    <label>Kategori
        <select name="kategori_id">
            <option value="">(tanpa kategori)</option>
            @foreach ($kategori as $kt)
                <option value="{{ $kt->id }}" {{ (string) old('kategori_id', $barang->kategori_id) === (string) $kt->id ? 'selected' : '' }}>{{ $kt->nama }}</option>
            @endforeach
        </select>
        <small class="catatan">Pengelompokan internal untuk mencari dan menyaring. Tidak mengubah nama barang. Kelola daftarnya di menu Kategori Barang.</small>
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

@if ($barang->exists)
    <h2>Satuan pembelian (konversi ke satuan terkecil)</h2>
    <div class="kartu form-kotak">
        <p class="muted kecil ket">Dipakai di Barang Masuk. Contoh: satuan terkecil “{{ $barang->satuan }}”, lalu tambah “Lusin” dengan faktor 12. Menerima 2 Lusin menambah stok 24 {{ $barang->satuan }}, dan BST mencetak hasil konversinya.</p>
        @if ($barang->satuanTambahan->count() > 0)
            <div class="tabel-wadah"><table class="tabel">
                <thead><tr><th>Satuan</th><th class="r">Faktor</th><th></th></tr></thead>
                <tbody>
                @foreach ($barang->satuanTambahan as $s)
                    <tr>
                        <td>{{ $s->nama }}</td>
                        <td class="r">1 {{ $s->nama }} = {{ $s->faktor }} {{ $barang->satuan }}</td>
                        <td class="r">
                            <form method="post" action="{{ route('barang.satuan.hapus', [$barang, $s]) }}" class="inline" onsubmit="return confirm('Hapus satuan ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-kecil">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
        @if ($barang->satuanTambahan->count() < $maksSatuan)
            <form method="post" action="{{ route('barang.satuan.tambah', $barang) }}">
                @csrf
                <div class="grid-3">
                    <label>Nama satuan <input type="text" name="satuan_nama" maxlength="50" placeholder="mis. Lusin, Box, Rim" required></label>
                    <label>1 satuan ini = berapa {{ $barang->satuan }}? <input type="number" name="faktor" min="2" max="1000" placeholder="mis. 12" required></label>
                </div>
                <div class="aksi"><button type="submit" class="btn">Tambah satuan</button></div>
            </form>
        @else
            <p class="muted kecil ket">Batas {{ $maksSatuan }} satuan pembelian tambahan per barang sudah tercapai.</p>
        @endif
    </div>
@endif
@endsection
