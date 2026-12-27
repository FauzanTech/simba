@extends('layouts.app')
@section('judul', 'Penyesuaian Stok')
@section('isi')
<h1>Penyesuaian Stok <small>koreksi selalu beralasan dan tercatat sebagai mutasi (riwayat tidak dihapus)</small></h1>
@include('partials.galat')

<div class="kartu jarak">
    <form method="get" class="saring">
        <label>Cari barang <input type="search" name="q" value="{{ $kata }}" placeholder="nama, kode, merek"></label>
        <button type="submit" class="btn">Cari</button>
    </form>
    @if ($kata !== '')
        <div class="tabel-wadah"><table class="tabel">
            <thead><tr><th>Kode</th><th>Nama barang</th><th>Satuan</th><th class="r">Stok</th><th></th></tr></thead>
            <tbody>
            @forelse ($hasil as $h)
                <tr class="{{ $h->aktif ? '' : 'redup' }}">
                    <td class="kecil">{{ $h->kode }}</td>
                    <td>{{ $h->nama_baku }}@if (! $h->aktif) <span class="badge badge-off">nonaktif</span>@endif</td>
                    <td>{{ $h->satuan }}</td>
                    <td class="r">{{ number_format($h->stok_saat_ini, 0, ',', '.') }}</td>
                    <td class="kecil"><a href="{{ route('penyesuaian.index', ['barang' => $h->id]) }}">Pilih</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">Tidak ada barang yang cocok.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    @endif
</div>

@if ($barang)
<div class="kartu form-kotak jarak">
    <h2>{{ $barang->nama_baku }}</h2>
    <p class="muted kecil ket">Kode {{ $barang->kode }} · stok sekarang <strong>{{ number_format($barang->stok_saat_ini, 0, ',', '.') }} {{ $barang->satuan }}</strong>
        · <a href="{{ route('stok.kartu', $barang) }}">kartu persediaan</a></p>
    <form method="post" action="{{ route('penyesuaian.store') }}">
        @csrf
        <input type="hidden" name="barang_id" value="{{ $barang->id }}">
        @php $modeLama = old('mode', $target !== null ? 'set' : 'tambah'); @endphp
        <label>Jenis penyesuaian
            <select name="mode" required>
                <option value="tambah" {{ $modeLama === 'tambah' ? 'selected' : '' }}>Tambah stok sebesar</option>
                <option value="kurang" {{ $modeLama === 'kurang' ? 'selected' : '' }}>Kurangi stok sebesar</option>
                <option value="set" {{ $modeLama === 'set' ? 'selected' : '' }}>Atur stok menjadi (hasil hitung fisik)</option>
            </select>
        </label>
        <label>Jumlah ({{ $barang->satuan }})
            <input type="number" name="jumlah" min="0" step="1" value="{{ old('jumlah', $target) }}" required class="pendek">
            @if ($target !== null)
                <small class="catatan">Terisi dari saldo SAKTI pada rekonsiliasi. Pastikan dulu mana yang benar sebelum menyesuaikan.</small>
            @endif
        </label>
        <label>Tanggal <input type="date" name="tanggal" value="{{ old('tanggal', $hariIni) }}" max="{{ $hariIni }}" @if ($kunciPeriode) min="{{ \Illuminate\Support\Carbon::parse($kunciPeriode)->addDay()->toDateString() }}" @endif data-hari-ini="{{ $hariIni }}" required class="pendek">
            @if ($kunciPeriode)
                <small class="catatan">Periode sampai {{ \App\Support\Tanggal::pendek($kunciPeriode) }} dikunci (sudah direkonsiliasi tanpa selisih). Pilih tanggal setelahnya.</small>
            @endif</label>
        <label>Alasan (wajib)
            <input type="text" name="alasan" value="{{ old('alasan') }}" maxlength="200" required placeholder="mis. selisih hitung fisik, barang rusak, salah catat">
        </label>
        <div class="aksi">
            <button type="submit" class="btn btn-primary">Simpan penyesuaian</button>
            <a href="{{ route('penyesuaian.index') }}" class="btn btn-ghost">Batal</a>
        </div>
    </form>
</div>
@endif

<h2>Penyesuaian terbaru</h2>
<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Tanggal</th><th>Barang</th><th class="r">Perubahan</th><th>Alasan</th><th>Oleh</th></tr></thead>
    <tbody>
    @forelse ($riwayat as $m)
        <tr>
            <td>{{ $m->tanggal->format('d/m/Y') }}</td>
            <td>{{ $m->barang->nama_baku ?? '-' }}</td>
            <td class="r"><strong>{{ ($m->jumlah > 0 ? '+' : '') . number_format($m->jumlah, 0, ',', '.') }}</strong> {{ $m->barang->satuan ?? '' }}</td>
            <td class="kecil">{{ $m->keterangan }}</td>
            <td class="kecil">{{ $m->pembuat->name ?? '' }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">Belum ada penyesuaian.</td></tr>
    @endforelse
    </tbody>
</table></div>
<script src="{{ asset('js/tanggal-mundur.js') }}"></script>
@endsection
