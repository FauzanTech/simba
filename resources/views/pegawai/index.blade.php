@extends('layouts.app')
@section('judul', 'Pegawai')
@section('isi')
<h1>Pegawai / Penerima Barang <small>dipilih saat membuat nota</small></h1>
@include('partials.galat')

<div class="dua jarak">
    <div class="kartu">
        <h2 class="judul-kartu">Tambah satu pegawai</h2>
        <form method="post" action="{{ route('pegawai.simpan') }}">
            @csrf
            <label>Nama <input type="text" name="nama" value="{{ old('nama') }}" maxlength="150" required></label>
            <label class="jarak-atas">NIP <input type="text" name="nip" value="{{ old('nip') }}" maxlength="30"></label>
            <label class="jarak-atas">Unit kerja <input type="text" name="unit_kerja" value="{{ old('unit_kerja') }}" maxlength="150"></label>
            <label class="jarak-atas">Jabatan <input type="text" name="jabatan" value="{{ old('jabatan') }}" maxlength="150"></label>
            <div class="aksi"><button type="submit" class="btn btn-primary">Tambah</button></div>
        </form>
    </div>
    <div class="kartu">
        <h2 class="judul-kartu">Tempel banyak sekaligus</h2>
        <form method="post" action="{{ route('pegawai.impor') }}">
            @csrf
            <label>Satu pegawai per baris: Nama | NIP | Unit kerja | Jabatan
                <textarea name="daftar" rows="7" placeholder="Salin dari Excel (kolom dipisah tab) atau ketik dengan tanda |">{{ old('daftar') }}</textarea>
            </label>
            <small class="catatan">Pisahkan kolom dengan tanda | atau salin langsung dari Excel. Koma tidak memisahkan kolom karena dipakai di gelar. Hanya Nama yang wajib. Nama yang sudah ada dilewati.</small>
            <div class="aksi"><button type="submit" class="btn">Tambahkan</button></div>
        </form>
    </div>
</div>

<form method="get" class="saring">
    <label>Cari <input type="search" name="q" value="{{ request('q') }}" placeholder="nama, NIP, unit"></label>
    <label>Status
        <select name="status">
            <option value="aktif" {{ $status === 'aktif' ? 'selected' : '' }}>Aktif</option>
            <option value="nonaktif" {{ $status === 'nonaktif' ? 'selected' : '' }}>Nonaktif</option>
            <option value="semua" {{ $status === 'semua' ? 'selected' : '' }}>Semua</option>
        </select>
    </label>
    <button type="submit" class="btn">Terapkan</button>
</form>

<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Nama</th><th>NIP</th><th>Unit kerja</th><th>Jabatan</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($pegawai as $p)
        <tr class="{{ $p->aktif ? '' : 'redup' }}">
            <td>{{ $p->nama }}</td>
            <td class="kecil">{{ $p->nip }}</td>
            <td>{{ $p->unit_kerja }}</td>
            <td>{{ $p->jabatan }}</td>
            <td>{!! $p->aktif ? '<span class="badge badge-ok">Aktif</span>' : '<span class="badge badge-off">Nonaktif</span>' !!}</td>
            <td class="kecil">
                <a href="{{ route('pegawai.edit', $p) }}">Ubah</a> ·
                <form method="post" action="{{ route('pegawai.toggle', $p) }}" class="inline">
                    @csrf
                    <button type="submit" class="btn {{ $p->aktif ? 'btn-ghost' : 'btn-hijau' }} btn-kecil">{{ $p->aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">Belum ada pegawai. Tambahkan dulu agar bisa dipilih sebagai penerima di nota.</td></tr>
    @endforelse
    </tbody>
</table></div>
@include('partials.pager', ['p' => $pegawai])
@endsection
