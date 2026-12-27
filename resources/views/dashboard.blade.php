@extends('layouts.app')
@section('judul', 'Dashboard')
@section('isi')
@php
    $peran = auth()->user();
    $lihatNota = $peran->punyaPeran('admin', 'pengurus_barang', 'operator_sakti', 'pimpinan');
    $tepat = $ringkas['tepat_30_hari'];
    $angka = fn ($n): string => number_format((float) $n, 0, ',', '.');
    $rentang30 = ['dari' => now()->subDays(30)->toDateString(), 'sampai' => now()->toDateString()];
    $target = (int) config('simba.target_tepat_persen');
@endphp
<div class="kepala">
    <h1>Dashboard <small>{{ \App\Support\Tanggal::hari(now()) }}, {{ \App\Support\Tanggal::indo(now()) }}</small></h1>
    @if ($peran->punyaPeran('admin', 'pengurus_barang'))
        <div class="aksi">
            <a href="{{ route('masuk.create') }}" class="btn btn-primary"><x-ikon nama="masuk" /> Catat barang masuk</a>
            <a href="{{ route('keluar.create') }}" class="btn btn-keluar"><x-ikon nama="keluar" /> Catat barang keluar</a>
        </div>
    @endif
</div>

<div class="kartu-ringkas angka-warna">
    <div class="kartu k-biru"><div class="angka"><a href="{{ route('stok.index') }}">{{ $angka($ringkas['barang_aktif']) }}</a></div><x-ikon nama="stok" /><div class="label">Barang aktif</div></div>
    <div class="kartu k-merah"><div class="angka"><a href="{{ route('stok.index', ['stok' => 'kosong']) }}">{{ $angka($ringkas['stok_kosong']) }}</a></div><x-ikon nama="stok" /><div class="label">Barang aktif stok kosong</div></div>
    <div class="kartu k-jingga"><div class="angka"><a href="{{ route('stok.index', ['stok' => 'menipis']) }}">{{ $angka($ringkas['menipis']) }}</a></div><x-ikon nama="penyesuaian" /><div class="label">Di bawah stok minimum</div></div>
    <div class="kartu k-hijau"><div class="angka">{{ $angka($ringkas['nota_bulan_ini']) }}</div><x-ikon nama="nota" /><div class="label">Nota bulan ini, {{ $angka($ringkas['nota_hari_ini']) }} hari ini</div></div>
</div>

<div class="utama">
    <section class="kartu">
        <div class="arus-kepala">
            <h2 class="judul-kartu">Arus barang 12 minggu terakhir</h2>
            <div class="legenda"><span><span class="arah arah-masuk"></span>BST masuk</span><span><span class="arah arah-keluar"></span>Nota keluar</span></div>
        </div>
        <p class="muted kecil">Jumlah dokumen terbit per minggu, Senin sampai Minggu</p>
        @if ($arus['total'] === 0)
            <p class="arus-kosong">Belum ada BST atau nota dalam 12 minggu terakhir. Grafik terisi setelah barang masuk atau barang keluar pertama dicatat.</p>
        @else
            <div class="arus">
                <div class="arus-skala" aria-hidden="true"><span>{{ $arus['maks'] }}</span><span>0</span><span>{{ $arus['maks'] }}</span></div>
                <div class="arus-bidang">
                    @foreach ($arus['minggu'] as $m)
                        <div class="arus-minggu" tabindex="0" role="img" aria-label="Minggu {{ $m['label'] }}: {{ $m['masuk'] }} BST masuk, {{ $m['keluar'] }} nota keluar">
                            <i class="b-masuk" style="height:{{ $m['masuk'] / $arus['maks'] * 100 }}%"></i>
                            <i class="b-keluar" style="height:{{ $m['keluar'] / $arus['maks'] * 100 }}%"></i>
                            <span class="arus-tip">{{ $m['label'] }}<br><span class="arah arah-masuk"></span>{{ $m['masuk'] }} BST<br><span class="arah arah-keluar"></span>{{ $m['keluar'] }} nota</span>
                        </div>
                    @endforeach
                </div>
                <div class="arus-label" aria-hidden="true">
                    @foreach ($arus['minggu'] as $m)<span>{{ $m['pendek'] }}</span>@endforeach
                </div>
            </div>
            <details class="tabel-data">
                <summary>Lihat sebagai tabel</summary>
                <div class="tabel-wadah"><table class="tabel">
                    <thead><tr><th>Minggu</th><th class="r">BST masuk</th><th class="r">Nota keluar</th></tr></thead>
                    <tbody>
                    @foreach ($arus['minggu'] as $m)
                        <tr><td>{{ $m['label'] }}</td><td class="r">{{ $m['masuk'] }}</td><td class="r">{{ $m['keluar'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </details>
        @endif
    </section>

    <section class="kartu">
        <h2 class="judul-kartu">Perlu ditindaklanjuti</h2>
        <div class="tindak-baris"><div class="angka"><a href="{{ route('masuk.index', ['sakti' => 'belum']) }}">{{ $angka($ringkas['bst_belum_sakti']) }}</a></div><div class="label">BST belum diinput ke SAKTI</div></div>
        <div class="tindak-baris"><div class="angka"><a href="{{ route('laporan.tampil', ['jenis' => 'selisih'] + $rentang30) }}">{{ $ringkas['selisih_30_hari'] }}</a></div><div class="label">Baris penerimaan berselisih (30 hari)</div></div>
        @if ($ringkas['susulan_serah'] > 0 && $peran->punyaPeran('admin', 'pengurus_barang', 'operator_sakti'))
            <div class="tindak-baris"><div class="angka"><a href="{{ route('laporan.tampil', ['jenis' => 'pengambilan', 'dari' => substr((string) $ringkas['susulan_serah_dari'], 0, 10), 'sampai' => now()->toDateString()]) }}">{{ $ringkas['susulan_serah'] }}</a></div><div class="label">Nota susulan belum diserahkan ke Operator SAKTI</div></div>
        @endif
        <div class="tindak-baris"><div class="angka"><a href="{{ route('laporan.tampil', ['jenis' => 'ketepatan'] + $rentang30) }}">{{ $tepat['persen'] === null ? '-' : number_format($tepat['persen'], 1, ',', '.') . '%' }}</a></div><div class="label">Tercatat pada hari kejadian (30 hari, target {{ $target }}%)</div></div>
        <div class="capaian" aria-hidden="true"><i style="width:{{ min(100, max(0, (float) $tepat['persen'])) }}%"></i><b style="left:{{ $target }}%"></b></div>
    </section>
</div>

<div class="utama">
    <div>
        <h2>Nota terbaru</h2>
        <div class="tabel-wadah"><table class="tabel">
            <thead><tr><th>Nomor</th><th>Tanggal</th><th>Penerima</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($terbaru as $n)
                <tr class="{{ $n->status === 'dibatalkan' ? 'redup' : '' }}">
                    <td class="tetap">
                        @if ($lihatNota)
                            <a href="{{ route('keluar.show', $n) }}">{{ $n->nomor }}</a>
                        @else
                            {{ $n->nomor }}
                        @endif
                    </td>
                    <td>{{ $n->tanggal->format('d/m/Y') }}</td>
                    <td>{{ $n->penerima_nama }}</td>
                    <td>{{ $n->status === 'dibatalkan' ? 'Dibatalkan' : 'Terbit' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Belum ada nota.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <h2>BST terbaru</h2>
        <div class="tabel-wadah"><table class="tabel">
            <thead><tr><th>Nomor</th><th>Tanggal</th><th>Penyedia</th><th>Keterangan</th></tr></thead>
            <tbody>
            @forelse ($bstTerbaru as $b)
                <tr class="{{ $b->status === 'dibatalkan' ? 'redup' : '' }}">
                    <td class="tetap"><a href="{{ route('masuk.show', $b) }}">{{ $b->nomor }}</a></td>
                    <td>{{ $b->tanggal->format('d/m/Y') }}</td>
                    <td>{{ $b->penyedia_nama }}</td>
                    <td>
                        @if ($b->status === 'dibatalkan')
                            Dibatalkan
                        @else
                            {{ $b->sudahDiinputSakti() ? 'Sudah di SAKTI' : 'Belum di SAKTI' }}
                            @if ((int) $b->selisih_count > 0)
                                <span class="badge badge-warn" title="Ada barang yang diterima berbeda dari nota">selisih {{ $b->selisih_count }}</span>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Belum ada BST.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
    <div>
        <h2>Stok kosong atau menipis</h2>
        <div class="tabel-wadah"><table class="tabel">
            <thead><tr><th>Barang</th><th class="r">Stok</th><th class="r">Minimum</th></tr></thead>
            <tbody>
            @forelse ($kritis as $b)
                <tr>
                    <td><a href="{{ route('stok.kartu', $b) }}">{{ $b->nama_baku }}</a></td>
                    <td class="r">{{ $b->stok_saat_ini }} {{ $b->satuan }}</td>
                    <td class="r">{{ $b->stok_minimum }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="muted">Tidak ada. Atur stok minimum di Master barang agar peringatan muncul di sini.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    @if ($lihatNota)
            <h2>Rekonsiliasi terakhir dengan SAKTI</h2>
            <div class="kartu">
                @if ($rekon === null)
                    <p class="muted">Belum pernah merekonsiliasi. Unggah UC terbaru di menu <a href="{{ route('rekon.index') }}">Rekonsiliasi</a> untuk membandingkan stok SIMBA dengan SAKTI.</p>
                @else
                    <p>
                        <a href="{{ route('rekon.show', $rekon) }}"><strong>Acuan {{ $rekon->tanggal_acuan->format('d/m/Y') }}</strong></a>
                        @if ($rekonPerluTindak > 0)
                            <span class="badge badge-warn">{{ $angka($rekonPerluTindak) }} baris perlu ditindaklanjuti</span>
                        @else
                            <span class="badge badge-ok">Semua cocok</span>
                        @endif
                        <br><span class="muted">{{ $rekon->selesai() ? 'Selesai' : 'Draft' }}, dibuat {{ $rekon->created_at->diffForHumans() }}</span>
                    </p>
                    <p>
                        {{ $angka($rekon->jumlah_cocok) }} cocok, {{ $angka($rekon->jumlah_selisih) }} selisih, {{ $angka($rekon->jumlah_satuan_beda) }} satuan beda, {{ $angka($rekon->jumlah_hanya_sakti) }} hanya di SAKTI, {{ $angka($rekon->jumlah_hanya_simba) }} hanya di SIMBA
                    </p>
                @endif
            </div>
    @endif
    </div>
</div>
@endsection
