@extends('layouts.app')
@section('judul', 'BST ' . $masuk->nomor)
@section('isi')
@php
    $tulis = auth()->user()->punyaPeran('admin', 'pengurus_barang');
    $bisaSakti = auth()->user()->punyaPeran('admin', 'pengurus_barang', 'operator_sakti');
    $nilaiTotal = 0;
@endphp
<h1>BST {{ $masuk->nomor }}
    @if ($masuk->dibatalkan())
        <span class="badge badge-bad">Dibatalkan</span>
    @else
        <span class="badge badge-ok">Terbit</span>
        @if ($masuk->sudahDiinputSakti())
            <span class="badge badge-ok">Sudah diinput di SAKTI</span>
        @else
            <span class="badge badge-warn">Belum diinput di SAKTI</span>
        @endif
    @endif
</h1>
@include('partials.galat')

<div class="aksi aksi-atas">
    <a href="{{ route('masuk.bst', $masuk) }}" target="_blank" class="btn btn-primary"><x-ikon nama="cetak" /> Buka BST (cetak)</a>
    <a href="{{ route('masuk.pdf', ['masuk' => $masuk, 'unduh' => 1]) }}" class="btn"><x-ikon nama="unduh" /> Unduh PDF</a>
    @if ($tulis)
        <a href="{{ route('masuk.create', ['salin' => $masuk->id]) }}" class="btn">Buat pengganti (salin)</a>
    @endif
    @if ($bisaSakti && ! $masuk->dibatalkan())
        <form method="post" action="{{ route('masuk.sakti', $masuk) }}" class="inline">
            @csrf
            <button type="submit" class="btn {{ $masuk->sudahDiinputSakti() ? 'btn-ghost' : 'btn-hijau' }}">{{ $masuk->sudahDiinputSakti() ? 'Cabut tanda SAKTI' : 'Tandai sudah diinput di SAKTI' }}</button>
        </form>
    @endif
    <a href="{{ route('masuk.index') }}" class="btn btn-ghost">Kembali</a>
</div>

<div class="dua">
    <div class="kartu">
        <table class="data">
            <tr><td>Tanggal</td><td>{{ $masuk->tanggal->format('d/m/Y') }}</td></tr>
            <tr><td>Pihak Pertama</td><td>{{ $masuk->penyedia_nama }} ({{ $masuk->pihak1_jabatan }})</td></tr>
            <tr><td>Pihak Kedua</td><td>{{ $masuk->pihak2_nama }}, {{ $masuk->pihak2_jabatan }}</td></tr>
            <tr><td>Faktur/nota</td><td>{{ $masuk->no_nota }}</td></tr>
            @if ($masuk->kontrak_nomor)
                <tr><td>Kontrak</td><td>{{ $masuk->kontrak_nomor }}@if ($masuk->kontrak_tanggal) · {{ $masuk->kontrak_tanggal->format('d/m/Y') }}@endif @if ($masuk->kontrak_ppk) · PPK: {{ $masuk->kontrak_ppk }}@endif</td></tr>
            @endif
            <tr><td>Catatan</td><td>{{ $masuk->catatan }}</td></tr>
            <tr><td>Dibuat oleh</td><td>{{ $masuk->pembuat->name ?? '-' }} · {{ $masuk->created_at->format('d/m/Y H:i') }}</td></tr>
            @if ($masuk->sudahDiinputSakti())
                <tr><td>Diinput SAKTI</td><td>{{ $masuk->diinput_sakti_pada->format('d/m/Y H:i') }}</td></tr>
            @endif
        </table>
    </div>
    @if ($masuk->dibatalkan())
        <div class="kartu">
            <strong>Dibatalkan</strong> pada {{ $masuk->dibatalkan_pada ? $masuk->dibatalkan_pada->format('d/m/Y H:i') : '' }}<br>
            Alasan: {{ $masuk->alasan_batal }}<br>
            <span class="muted kecil">Stok sudah dikurangi lewat mutasi lawan; riwayat aslinya tetap tersimpan.</span>
        </div>
    @elseif ($tulis)
        <div class="kartu">
            <h2 class="judul-kartu">Batalkan BST</h2>
            <p class="muted kecil ket">BST tidak dihapus. Stok dikurangi kembali dan BST ditandai DIBATALKAN. Gagal bila barangnya sudah dikeluarkan sebagian.</p>
            <form method="post" action="{{ route('masuk.batal', $masuk) }}" onsubmit="return confirm('Batalkan BST ini dan kurangi stoknya?')">
                @csrf
                <label>Alasan pembatalan <input type="text" name="alasan" maxlength="255" required placeholder="mis. jumlah barang salah"></label>
                <button type="submit" class="btn btn-danger jarak-atas">Batalkan BST</button>
            </form>
        </div>
    @endif
</div>

<h2>Barang</h2>
<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>No</th><th>Nama barang</th><th class="r">Jumlah terima</th><th>Satuan</th><th class="r">Menurut nota</th><th class="r">Selisih</th><th class="r">Masuk ke stok</th><th class="r">Harga satuan</th><th class="r">Jumlah (Rp)</th><th>Keterangan</th></tr></thead>
    <tbody>
    @foreach ($masuk->rinci as $r)
        @php $nilaiTotal += (float) $r->nilai; @endphp
        <tr>
            <td>{{ $r->urut }}</td>
            <td>{{ $r->nama_barang }}</td>
            <td class="r">{{ \App\Support\Angka::ribuan($r->jumlah) }}</td>
            <td>{{ $r->satuan }}</td>
            <td class="r">{{ $r->jumlah_nota === null ? '–' : \App\Support\Angka::ribuan($r->jumlah_nota) }}</td>
            <td class="r">
                @if ($r->jumlah_nota === null)
                    –
                @elseif ($r->selisih === 0)
                    0
                @else
                    <span class="badge badge-warn" title="{{ $r->selisih < 0 ? 'Kurang dari nota' : 'Lebih dari nota' }}">{{ $r->selisih > 0 ? '+' : '−' }}{{ \App\Support\Angka::ribuan(abs($r->selisih)) }}</span>
                @endif
            </td>
            <td class="r">{{ \App\Support\Angka::ribuan($r->jumlah_terkecil) }} {{ $r->satuan_terkecil }}</td>
            <td class="r">{{ \App\Support\Angka::rupiah($r->harga_satuan) }}</td>
            <td class="r">{{ \App\Support\Angka::rupiah($r->nilai) }}</td>
            <td class="kecil">{{ $r->keterangan }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot>
        <tr><td colspan="8" class="r"><strong>Total nilai</strong></td><td class="r"><strong>{{ \App\Support\Angka::rupiah($nilaiTotal) }}</strong></td><td></td></tr>
    </tfoot>
</table></div>

<h2>Lampiran nota</h2>
@if ($masuk->lampiran->isEmpty())
    <p class="muted kecil">Belum ada lampiran.</p>
@else
    <div class="tabel-wadah"><table class="tabel">
        <thead><tr><th>Berkas</th><th>Jenis</th><th class="r">Ukuran</th><th>Diunggah</th><th></th></tr></thead>
        <tbody>
        @foreach ($masuk->lampiran as $l)
            <tr>
                <td><a href="{{ route('masuk.lampiran.unduh', [$masuk, $l]) }}" target="_blank" rel="noopener">{{ $l->nama_asli }}</a></td>
                <td>{{ strtoupper(pathinfo($l->jalur, PATHINFO_EXTENSION)) }}</td>
                <td class="r">{{ number_format(max(1, (int) ceil($l->ukuran / 1024)), 0, ',', '.') }} KB</td>
                <td class="kecil">{{ $l->pengunggah->name ?? '-' }} · {{ $l->created_at?->format('d/m/Y H:i') }}</td>
                <td>
                    <a href="{{ route('masuk.lampiran.unduh', ['masuk' => $masuk, 'lampiran' => $l, 'unduh' => 1]) }}" class="btn btn-kecil">Unduh</a>
                    @if ($tulis && ! $masuk->dibatalkan())
                        <form method="post" action="{{ route('masuk.lampiran.hapus', [$masuk, $l]) }}" class="inline" onsubmit="return confirm('Hapus lampiran ini? Penghapusan tercatat di jejak audit.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-kecil">Hapus</button>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
@endif
@if ($tulis && ! $masuk->dibatalkan())
    <form method="post" action="{{ route('masuk.lampiran.simpan', $masuk) }}" enctype="multipart/form-data" class="kartu jarak-atas">
        @csrf
        <label>Tambah lampiran (PDF, JPG, atau PNG; maksimal {{ (int) round(config('simba.lampiran.maks_kb') / 1024) }} MB per berkas)
            <input type="file" name="lampiran[]" multiple required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
        </label>
        <button type="submit" class="btn jarak-atas">Unggah</button>
    </form>
@endif
@endsection
