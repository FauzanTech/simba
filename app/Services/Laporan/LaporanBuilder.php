<?php

namespace App\Services\Laporan;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\BarangMasukRinci;
use App\Models\MutasiStok;
use App\Models\Rekonsiliasi;
use App\Models\RekonsiliasiBaris;
use App\Support\Tanggal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun laporan sebagai larik yang sama bentuknya, lalu dirender oleh satu tampilan layar, satu templat PDF,
 * dan satu penulis Excel (FR-70, FR-71), sehingga isi ketiganya tidak pernah berbeda.
 *
 * Bentuk: ['judul', 'subjudul', 'orientasi', 'kolom' => [['kunci','label','format','rata']], 'baris', 'total', 'catatan'].
 */
class LaporanBuilder
{
    /** @return array<string, mixed> */
    public function stokSaatIni(bool $termasukKosong): array
    {
        $q = Barang::query()->aktif()->orderBy('nama_baku');
        if (! $termasukKosong) {
            $q->where('stok_saat_ini', '>', 0);
        }

        $baris = [];
        $i = 0;
        foreach ($q->get(['kode', 'nama_baku', 'satuan', 'stok_saat_ini', 'stok_minimum']) as $b) {
            $i++;
            $baris[] = [
                'no' => $i,
                'kode' => $b->kode,
                'nama' => $b->nama_baku,
                'satuan' => $b->satuan,
                'stok' => (int) $b->stok_saat_ini,
                'minimum' => (int) $b->stok_minimum,
                'status' => match ($b->statusStok()) {
                    'kosong' => 'Kosong',
                    'menipis' => 'Menipis',
                    default => 'Tersedia',
                },
            ];
        }

        return [
            'judul' => 'Laporan Stok Persediaan',
            'subjudul' => 'Per ' . Tanggal::indo(Carbon::today()) . ($termasukKosong ? ' (termasuk stok kosong)' : ''),
            'orientasi' => 'portrait',
            'kolom' => [
                ['kunci' => 'no', 'label' => 'No', 'format' => 'angka', 'rata' => 'tengah'],
                ['kunci' => 'kode', 'label' => 'Kode barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'nama', 'label' => 'Nama barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'satuan', 'label' => 'Satuan', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'stok', 'label' => 'Stok', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'minimum', 'label' => 'Minimum', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'status', 'label' => 'Status', 'format' => 'teks', 'rata' => 'tengah'],
            ],
            'baris' => $baris,
            'total' => null,
            'catatan' => count($baris) . ' barang. Stok dalam satuan terkecil masing-masing barang.',
        ];
    }

    /** Saldo awal, masuk, keluar, penyesuaian, saldo akhir per barang pada rentang tanggal. @return array<string, mixed> */
    public function mutasiPeriode(string $dari, string $sampai): array
    {
        $awal = DB::table('mutasi_stok')->where('tanggal', '<', $dari)->groupBy('barang_id')
            ->selectRaw('barang_id, SUM(jumlah) as total')->pluck('total', 'barang_id');

        $per = [];
        $baca = DB::table('mutasi_stok')->whereBetween('tanggal', [$dari, $sampai])->groupBy('barang_id', 'jenis')
            ->selectRaw('barang_id, jenis, SUM(jumlah) as total')->get();
        foreach ($baca as $r) {
            $per[(int) $r->barang_id][$r->jenis] = (int) $r->total;
        }

        $ids = array_values(array_unique(array_merge(array_map('intval', $awal->keys()->all()), array_keys($per))));
        $barang = $ids === [] ? collect() : Barang::query()->whereIn('id', $ids)->orderBy('nama_baku')->get(['id', 'kode', 'nama_baku', 'satuan']);

        $baris = [];
        $i = 0;
        foreach ($barang as $b) {
            $p = $per[$b->id] ?? [];
            $sa = (int) ($awal[$b->id] ?? 0);
            $masuk = ($p['masuk'] ?? 0) + ($p['saldo_awal'] ?? 0);
            $keluar = -1 * ($p['keluar'] ?? 0);
            $adj = $p['penyesuaian'] ?? 0;
            if ($sa === 0 && $masuk === 0 && $keluar === 0 && $adj === 0) {
                continue;
            }
            $akhir = $sa + $masuk - $keluar + $adj;
            $i++;
            $baris[] = [
                'no' => $i,
                'kode' => $b->kode,
                'nama' => $b->nama_baku,
                'satuan' => $b->satuan,
                'saldo_awal' => $sa,
                'masuk' => $masuk,
                'keluar' => $keluar,
                'penyesuaian' => $adj,
                'saldo_akhir' => $akhir,
            ];
        }

        return [
            'judul' => 'Laporan Mutasi Persediaan',
            'subjudul' => 'Periode ' . Tanggal::pendek($dari) . ' s.d. ' . Tanggal::pendek($sampai),
            'orientasi' => 'landscape',
            'kolom' => [
                ['kunci' => 'no', 'label' => 'No', 'format' => 'angka', 'rata' => 'tengah'],
                ['kunci' => 'kode', 'label' => 'Kode barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'nama', 'label' => 'Nama barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'satuan', 'label' => 'Satuan', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'saldo_awal', 'label' => 'Saldo awal', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'masuk', 'label' => 'Masuk', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'keluar', 'label' => 'Keluar', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'penyesuaian', 'label' => 'Penyesuaian', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'saldo_akhir', 'label' => 'Saldo akhir', 'format' => 'angka', 'rata' => 'kanan'],
            ],
            'baris' => $baris,
            'total' => null,
            'catatan' => count($baris) . ' barang bergerak. Masuk mencakup saldo awal yang dicatat dalam periode; Penyesuaian mencakup pembatalan. Satuan terkecil per barang, jadi kolom tidak dijumlahkan antarbarang.',
        ];
    }

    /**
     * Kartu persediaan satu barang (FR-51, FR-70): riwayat mutasi dengan saldo berjalan, dalam satuan terkecil.
     * Tanpa batas tanggal = seluruh riwayat. Bila "dari" diisi, baris pertama memuat saldo sebelum tanggal itu.
     *
     * @return array<string, mixed>
     */
    public function kartuPersediaan(Barang $barang, ?string $dari, ?string $sampai): array
    {
        $semua = MutasiStok::query()->with('pembuat')->where('barang_id', $barang->id)->orderBy('tanggal')->orderBy('id')->get();

        // Nomor dokumen untuk kolom Dokumen: dua kueri saja, bukan satu per baris.
        $nomorKeluar = BarangKeluar::query()->whereIn('id', $semua->where('ref_tipe', 'barang_keluar')->pluck('ref_id')->filter()->unique())->pluck('nomor', 'id');
        $nomorMasuk = BarangMasuk::query()->whereIn('id', $semua->where('ref_tipe', 'barang_masuk')->pluck('ref_id')->filter()->unique())->pluck('nomor', 'id');

        $saldo = 0;
        $baris = [];
        foreach ($semua as $m) {
            $tgl = $m->tanggal->toDateString();
            $saldo += $m->jumlah;
            if ($dari !== null && $tgl < $dari) {
                continue;
            }
            if ($sampai !== null && $tgl > $sampai) {
                continue;
            }
            $dokumen = match ($m->ref_tipe) {
                'barang_keluar' => 'Nota ' . ($nomorKeluar[$m->ref_id] ?? ('#' . $m->ref_id)),
                'barang_masuk' => 'BST ' . ($nomorMasuk[$m->ref_id] ?? ('#' . $m->ref_id)),
                'impor_batch' => 'Impor UC #' . $m->ref_id,
                default => '',
            };
            $baris[] = [
                'tanggal' => Tanggal::pendek($tgl),
                'jenis' => $m->labelJenis(),
                'dokumen' => $dokumen,
                'masuk' => $m->jumlah > 0 ? $m->jumlah : '',
                'keluar' => $m->jumlah < 0 ? -1 * $m->jumlah : '',
                'saldo' => $saldo,
                // Catatan mutasi sering hanya mengulang nomor dokumen; jangan dicetak dua kali.
                'keterangan' => trim((string) ($m->keterangan ?? '')) === $dokumen ? '' : (string) ($m->keterangan ?? ''),
                'oleh' => (string) ($m->pembuat->name ?? ''),
            ];
        }

        if ($dari !== null) {
            $sebelum = (int) $semua->filter(fn ($m) => $m->tanggal->toDateString() < $dari)->sum('jumlah');
            array_unshift($baris, [
                'tanggal' => '', 'jenis' => 'Saldo sebelum ' . Tanggal::pendek($dari), 'dokumen' => '', 'masuk' => '', 'keluar' => '',
                'saldo' => $sebelum, 'keterangan' => '', 'oleh' => '',
            ]);
        }

        $periode = ($dari === null && $sampai === null)
            ? 'Seluruh riwayat'
            : 'Periode ' . ($dari !== null ? Tanggal::pendek($dari) : 'awal') . ' s.d. ' . ($sampai !== null ? Tanggal::pendek($sampai) : 'sekarang');

        return [
            'judul' => 'Kartu Persediaan',
            'subjudul' => $barang->nama_baku . ' · Kode ' . $barang->kode . ' · Satuan ' . $barang->satuan . ' · ' . $periode,
            'orientasi' => 'landscape',
            'kolom' => [
                ['kunci' => 'tanggal', 'label' => 'Tanggal', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'jenis', 'label' => 'Jenis', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'dokumen', 'label' => 'Dokumen', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'masuk', 'label' => 'Masuk', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'keluar', 'label' => 'Keluar', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'saldo', 'label' => 'Saldo', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'keterangan', 'label' => 'Keterangan', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'oleh', 'label' => 'Oleh', 'format' => 'teks', 'rata' => 'kiri'],
            ],
            'baris' => $baris,
            'total' => null,
            'catatan' => 'Satuan terkecil (' . $barang->satuan . '). Stok saat ini ' . number_format($barang->stok_saat_ini, 0, ',', '.') . ' ' . $barang->satuan
                . '. Pembatalan tercatat sebagai mutasi lawan, bukan penghapusan.',
        ];
    }

    /**
     * Daftar BST (FR-70) dengan penyaring yang sama seperti layar daftar. Urut dari yang paling lama agar enak dibaca
     * sebagai register.
     *
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    public function daftarBst(array $filter): array
    {
        $data = BarangMasuk::query()->select('barang_masuk.*')->addSelect([
            'rinci_count' => BarangMasukRinci::query()->selectRaw('count(*)')->whereColumn('barang_masuk_id', 'barang_masuk.id'),
            'nilai_total' => BarangMasukRinci::query()->selectRaw('coalesce(sum(nilai), 0)')->whereColumn('barang_masuk_id', 'barang_masuk.id'),
            'selisih_count' => BarangMasukRinci::query()->selectRaw('count(*)')->whereColumn('barang_masuk_id', 'barang_masuk.id')->where('selisih', '<>', 0),
        ])->saring($filter)->orderBy('tanggal')->orderBy('id')->get();

        $baris = [];
        $terbit = 0;
        $batal = 0;
        $nilai = 0.0;
        foreach ($data as $i => $b) {
            $dibatalkan = $b->status === 'dibatalkan';
            $dibatalkan ? $batal++ : $terbit++;
            if (! $dibatalkan) {
                $nilai += (float) $b->nilai_total;
            }
            $baris[] = [
                'no' => $i + 1,
                'nomor' => $b->nomor,
                'tanggal' => Tanggal::pendek($b->tanggal->toDateString()),
                'penyedia' => $b->penyedia_nama,
                'no_nota' => (string) ($b->no_nota ?? ''),
                'baris' => (int) $b->rinci_count,
                'selisih' => (int) $b->selisih_count,
                'nilai' => (float) $b->nilai_total,
                'sakti' => $dibatalkan ? '-' : ($b->sudahDiinputSakti() ? 'Sudah' : 'Belum'),
                'status' => $dibatalkan ? 'Dibatalkan' : 'Terbit',
            ];
        }

        $syarat = [];
        if (! empty($filter['dari']) || ! empty($filter['sampai'])) {
            $syarat[] = 'Periode ' . (! empty($filter['dari']) ? Tanggal::pendek($filter['dari']) : 'awal') . ' s.d. ' . (! empty($filter['sampai']) ? Tanggal::pendek($filter['sampai']) : 'sekarang');
        }
        if (trim((string) ($filter['q'] ?? '')) !== '') {
            $syarat[] = 'Kata kunci "' . trim((string) $filter['q']) . '"';
        }
        if (in_array($filter['status'] ?? null, ['terbit', 'dibatalkan'], true)) {
            $syarat[] = 'Status ' . $filter['status'];
        }
        if (in_array($filter['sakti'] ?? null, ['belum', 'sudah'], true)) {
            $syarat[] = 'SAKTI ' . $filter['sakti'] . ' diinput';
        }

        return [
            'judul' => 'Daftar Berita Acara Serah Terima (BST)',
            'subjudul' => $syarat === [] ? 'Semua BST' : implode(' · ', $syarat),
            'orientasi' => 'landscape',
            'kolom' => [
                ['kunci' => 'no', 'label' => 'No', 'format' => 'angka', 'rata' => 'tengah'],
                ['kunci' => 'nomor', 'label' => 'Nomor BST', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'tanggal', 'label' => 'Tanggal', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'penyedia', 'label' => 'Penyedia', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'no_nota', 'label' => 'No. nota', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'baris', 'label' => 'Baris', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'selisih', 'label' => 'Baris selisih', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'nilai', 'label' => 'Nilai (Rp)', 'format' => 'rupiah', 'rata' => 'kanan'],
                ['kunci' => 'sakti', 'label' => 'Diinput SAKTI', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'status', 'label' => 'Status', 'format' => 'teks', 'rata' => 'tengah'],
            ],
            'baris' => $baris,
            'total' => null,
            'catatan' => count($baris) . ' BST (' . $terbit . ' terbit, ' . $batal . ' dibatalkan). Total nilai BST terbit Rp ' . number_format($nilai, 0, ',', '.') . '. "Baris selisih" = baris yang jumlah terimanya berbeda dari nota.',
        ];
    }

    /**
     * Dokumen berstatus terbit pada rentang tanggal kejadian, lengkap dengan keterlambatan input (hari) = tanggal input
     * dikurangi tanggal kejadian. Dihitung di PHP dari dua tanggal murni agar sama di semua mesin database.
     *
     * @return array<int, array{jenis: string, nomor: string, tanggal: string, diinput: string, telat: int, oleh: string}>
     */
    private function dokumenDenganKeterlambatan(string $dari, string $sampai): array
    {
        $hasil = [];
        foreach (['Barang Keluar (nota)' => 'barang_keluar', 'Barang Masuk (BST)' => 'barang_masuk'] as $jenis => $tabel) {
            $baris = DB::table($tabel . ' as d')->leftJoin('users as u', 'u.id', '=', 'd.dibuat_oleh')
                ->where('d.status', 'terbit')->whereBetween('d.tanggal', [$dari, $sampai])
                ->orderBy('d.tanggal')->orderBy('d.id')
                ->get(['d.nomor', 'd.tanggal', 'd.created_at', 'u.name as oleh']);
            foreach ($baris as $r) {
                $tgl = substr((string) $r->tanggal, 0, 10);
                $diinput = substr((string) $r->created_at, 0, 10);
                $telat = (int) round((strtotime($diinput) - strtotime($tgl)) / 86400);
                $hasil[] = [
                    'jenis' => $jenis, 'nomor' => (string) $r->nomor, 'tanggal' => $tgl,
                    'diinput' => (string) $r->created_at, 'telat' => max(0, $telat), 'oleh' => (string) ($r->oleh ?? ''),
                ];
            }
        }

        return $hasil;
    }

    /**
     * Ringkasan metrik PRD "tercatat pada hari kejadian" (target 95%).
     *
     * @return array{jumlah: int, tepat: int, persen: float|null}
     */
    public function ketepatanRingkas(string $dari, string $sampai): array
    {
        $dok = $this->dokumenDenganKeterlambatan($dari, $sampai);
        $tepat = count(array_filter($dok, fn ($d) => $d['telat'] === 0));

        return ['jumlah' => count($dok), 'tepat' => $tepat, 'persen' => $dok === [] ? null : round($tepat / count($dok) * 100, 1)];
    }

    /**
     * Ketepatan pencatatan: seberapa banyak nota dan BST dicatat pada hari kejadiannya. Mode "ringkas" memuat angka per
     * jenis; mode "terlambat" memuat daftar dokumen yang dicatat setelah hari kejadian.
     *
     * @return array<string, mixed>
     */
    public function ketepatanPencatatan(string $dari, string $sampai, string $mode = 'ringkas'): array
    {
        $dok = $this->dokumenDenganKeterlambatan($dari, $sampai);
        $target = (float) config('simba.target_tepat_persen', 95);
        $subjudul = 'Periode ' . Tanggal::pendek($dari) . ' s.d. ' . Tanggal::pendek($sampai);
        $catatanDasar = 'Tanggal kejadian = tanggal yang dipilih saat mencatat; diinput = waktu sistem menyimpan. Dokumen yang dibatalkan tidak dihitung.';

        if ($mode === 'terlambat') {
            $telat = array_values(array_filter($dok, fn ($d) => $d['telat'] > 0));
            usort($telat, fn ($a, $b) => [$b['telat'], $a['tanggal']] <=> [$a['telat'], $b['tanggal']]);
            $baris = [];
            foreach ($telat as $i => $d) {
                $baris[] = [
                    'no' => $i + 1, 'jenis' => $d['jenis'], 'nomor' => $d['nomor'], 'tanggal' => Tanggal::pendek($d['tanggal']),
                    'diinput' => date('d/m/Y H:i', (int) strtotime($d['diinput'])), 'telat' => $d['telat'], 'oleh' => $d['oleh'],
                ];
            }

            return [
                'judul' => 'Dokumen yang Dicatat Setelah Hari Kejadian',
                'subjudul' => $subjudul,
                'orientasi' => 'portrait',
                'kolom' => [
                    ['kunci' => 'no', 'label' => 'No', 'format' => 'angka', 'rata' => 'tengah'],
                    ['kunci' => 'jenis', 'label' => 'Jenis', 'format' => 'teks', 'rata' => 'kiri'],
                    ['kunci' => 'nomor', 'label' => 'Nomor', 'format' => 'teks', 'rata' => 'kiri'],
                    ['kunci' => 'tanggal', 'label' => 'Tanggal kejadian', 'format' => 'teks', 'rata' => 'tengah'],
                    ['kunci' => 'diinput', 'label' => 'Diinput pada', 'format' => 'teks', 'rata' => 'tengah'],
                    ['kunci' => 'telat', 'label' => 'Terlambat (hari)', 'format' => 'angka', 'rata' => 'kanan'],
                    ['kunci' => 'oleh', 'label' => 'Dicatat oleh', 'format' => 'teks', 'rata' => 'kiri'],
                ],
                'baris' => $baris,
                'total' => null,
                'catatan' => ($baris === [] ? 'Semua dokumen pada periode ini dicatat pada hari kejadian. ' : count($baris) . ' dokumen dicatat setelah hari kejadian, yang paling terlambat di atas. ') . $catatanDasar,
            ];
        }

        $kelompok = ['Barang Keluar (nota)' => [], 'Barang Masuk (BST)' => [], 'Semua dokumen' => []];
        foreach ($dok as $d) {
            $kelompok[$d['jenis']][] = $d['telat'];
            $kelompok['Semua dokumen'][] = $d['telat'];
        }
        $baris = [];
        foreach ($kelompok as $jenis => $telatan) {
            $n = count($telatan);
            $tepat = count(array_filter($telatan, fn ($t) => $t === 0));
            $persen = $n === 0 ? null : round($tepat / $n * 100, 1);
            $baris[] = [
                'jenis' => $jenis,
                'jumlah' => $n,
                'tepat' => $tepat,
                'telat12' => count(array_filter($telatan, fn ($t) => $t >= 1 && $t <= 2)),
                'telat3' => count(array_filter($telatan, fn ($t) => $t >= 3)),
                'persen' => $persen === null ? '-' : number_format($persen, 1, ',', '.') . '%',
                'status' => $persen === null ? '-' : ($persen >= $target ? 'Tercapai' : 'Belum tercapai'),
            ];
        }

        return [
            'judul' => 'Ketepatan Pencatatan',
            'subjudul' => $subjudul,
            'orientasi' => 'portrait',
            'kolom' => [
                ['kunci' => 'jenis', 'label' => 'Jenis dokumen', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'jumlah', 'label' => 'Jumlah', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'tepat', 'label' => 'Tepat hari itu', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'telat12', 'label' => 'Terlambat 1 sampai 2 hari', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'telat3', 'label' => 'Terlambat lebih dari 2 hari', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'persen', 'label' => '% tepat hari itu', 'format' => 'teks', 'rata' => 'kanan'],
                ['kunci' => 'status', 'label' => 'Target ' . rtrim(rtrim(number_format($target, 1, ',', '.'), '0'), ',') . '%', 'format' => 'teks', 'rata' => 'tengah'],
            ],
            'baris' => $baris,
            'total' => null,
            'catatan' => 'Target PRD: minimal ' . rtrim(rtrim(number_format($target, 1, ',', '.'), '0'), ',') . '% dokumen tercatat pada hari kejadian. ' . $catatanDasar,
        ];
    }

    /**
     * Selisih penerimaan (FR-32): baris BST yang jumlah terimanya berbeda dari nota penyedia. Hanya BST berstatus
     * terbit. Selisih = diterima dikurangi menurut nota (negatif = kurang kirim, positif = lebih kirim), dalam satuan
     * beli sesuai nota.
     *
     * @return array<string, mixed>
     */
    public function selisihPenerimaan(string $dari, string $sampai): array
    {
        $data = DB::table('barang_masuk_rinci as r')
            ->join('barang_masuk as m', 'm.id', '=', 'r.barang_masuk_id')
            ->where('m.status', 'terbit')
            ->where('r.selisih', '<>', 0)
            ->whereBetween('m.tanggal', [$dari, $sampai])
            ->orderBy('m.tanggal')->orderBy('m.id')->orderBy('r.urut')
            ->get([
                'm.tanggal as tanggal', 'm.nomor as nomor', 'm.no_nota as no_nota', 'm.penyedia_nama as penyedia',
                'r.nama_barang as nama', 'r.jumlah_nota as nota', 'r.jumlah as terima', 'r.selisih as selisih',
                'r.satuan as satuan', 'r.keterangan as keterangan',
            ]);

        $baris = [];
        $kurang = 0;
        $lebih = 0;
        $bst = [];
        foreach ($data->values() as $i => $r) {
            $selisih = (int) $r->selisih;
            $selisih < 0 ? $kurang++ : $lebih++;
            $bst[$r->nomor] = true;
            $baris[] = [
                'no' => $i + 1,
                'tanggal' => Tanggal::pendek($r->tanggal),
                'nomor' => $r->nomor,
                'no_nota' => $r->no_nota ?? '',
                'penyedia' => $r->penyedia,
                'nama' => $r->nama,
                'nota' => (int) $r->nota,
                'terima' => (int) $r->terima,
                'selisih' => $selisih,
                'satuan' => $r->satuan,
                'keterangan' => $r->keterangan ?? '',
            ];
        }

        return [
            'judul' => 'Laporan Selisih Penerimaan (Nota vs Fisik)',
            'subjudul' => 'Periode ' . Tanggal::pendek($dari) . ' s.d. ' . Tanggal::pendek($sampai),
            'orientasi' => 'landscape',
            'kolom' => [
                ['kunci' => 'no', 'label' => 'No', 'format' => 'angka', 'rata' => 'tengah'],
                ['kunci' => 'tanggal', 'label' => 'Tanggal', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'nomor', 'label' => 'Nomor BST', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'no_nota', 'label' => 'No. nota', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'penyedia', 'label' => 'Penyedia', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'nama', 'label' => 'Nama barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'nota', 'label' => 'Menurut nota', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'terima', 'label' => 'Diterima', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'selisih', 'label' => 'Selisih', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'satuan', 'label' => 'Satuan', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'keterangan', 'label' => 'Keterangan', 'format' => 'teks', 'rata' => 'kiri'],
            ],
            'baris' => $baris,
            'total' => null,
            'catatan' => $baris === []
                ? 'Tidak ada selisih penerimaan pada periode ini.'
                : count($baris) . ' baris selisih pada ' . count($bst) . ' BST: ' . $kurang . ' kurang kirim, ' . $lebih . ' lebih kirim. '
                    . 'Selisih = diterima dikurangi menurut nota (negatif berarti kurang). Satuan mengikuti nota, jadi kolom tidak dijumlahkan antarbarang. BST yang dibatalkan tidak dihitung.',
        ];
    }

    /**
     * Rekap pengambilan (FR-44), hanya nota berstatus terbit, dalam satuan terkecil.
     * mode: barang (total per barang), penerima (per penerima per barang), rinci (baris demi baris).
     *
     * @return array<string, mixed>
     */
    public function rekapPengambilan(string $dari, string $sampai, string $mode): array
    {
        $mode = in_array($mode, ['barang', 'penerima', 'rinci'], true) ? $mode : 'barang';
        $dasar = DB::table('barang_keluar_rinci as r')
            ->join('barang_keluar as k', 'k.id', '=', 'r.barang_keluar_id')
            ->join('barang as b', 'b.id', '=', 'r.barang_id')
            ->where('k.status', 'terbit')
            ->whereBetween('k.tanggal', [$dari, $sampai]);

        $baris = [];
        $i = 0;
        if ($mode === 'barang') {
            $data = (clone $dasar)->groupBy('b.kode', 'b.nama_baku', 'r.satuan')
                ->selectRaw('b.kode as kode, b.nama_baku as nama, r.satuan as satuan, SUM(r.jumlah) as total, COUNT(DISTINCT k.id) as nota')
                ->orderBy('b.nama_baku')->get();
            foreach ($data as $r) {
                $i++;
                $baris[] = ['no' => $i, 'kode' => $r->kode, 'nama' => $r->nama, 'satuan' => $r->satuan, 'total' => (int) $r->total, 'nota' => (int) $r->nota];
            }
            $kolom = [
                ['kunci' => 'no', 'label' => 'No', 'format' => 'angka', 'rata' => 'tengah'],
                ['kunci' => 'kode', 'label' => 'Kode barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'nama', 'label' => 'Nama barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'satuan', 'label' => 'Satuan', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'total', 'label' => 'Total diambil', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'nota', 'label' => 'Jumlah nota', 'format' => 'angka', 'rata' => 'kanan'],
            ];
            $orientasi = 'portrait';
            $judulMode = 'per barang';
        } elseif ($mode === 'penerima') {
            $data = (clone $dasar)->groupBy('k.penerima_nama', 'k.unit_kerja', 'b.nama_baku', 'r.satuan')
                ->selectRaw('k.penerima_nama as penerima, k.unit_kerja as unit, b.nama_baku as nama, r.satuan as satuan, SUM(r.jumlah) as total')
                ->orderBy('k.penerima_nama')->orderBy('b.nama_baku')->get();
            foreach ($data as $r) {
                $i++;
                $baris[] = ['no' => $i, 'penerima' => $r->penerima, 'unit' => $r->unit, 'nama' => $r->nama, 'satuan' => $r->satuan, 'total' => (int) $r->total];
            }
            $kolom = [
                ['kunci' => 'no', 'label' => 'No', 'format' => 'angka', 'rata' => 'tengah'],
                ['kunci' => 'penerima', 'label' => 'Penerima', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'unit', 'label' => 'Unit kerja', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'nama', 'label' => 'Nama barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'satuan', 'label' => 'Satuan', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'total', 'label' => 'Total diambil', 'format' => 'angka', 'rata' => 'kanan'],
            ];
            $orientasi = 'landscape';
            $judulMode = 'per penerima';
        } else {
            $data = (clone $dasar)->orderBy('k.tanggal')->orderBy('k.id')->orderBy('r.urut')
                ->get(['k.tanggal as tanggal', 'k.nomor as nomor', 'k.penerima_nama as penerima', 'k.unit_kerja as unit', 'r.nama_barang as nama', 'r.jumlah as jumlah', 'r.satuan as satuan', 'r.keterangan as keterangan']);
            foreach ($data as $r) {
                $i++;
                $baris[] = [
                    'no' => $i, 'tanggal' => Tanggal::pendek($r->tanggal), 'nomor' => $r->nomor, 'penerima' => $r->penerima, 'unit' => $r->unit,
                    'nama' => $r->nama, 'jumlah' => (int) $r->jumlah, 'satuan' => $r->satuan, 'keterangan' => $r->keterangan,
                ];
            }
            $kolom = [
                ['kunci' => 'no', 'label' => 'No', 'format' => 'angka', 'rata' => 'tengah'],
                ['kunci' => 'tanggal', 'label' => 'Tanggal', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'nomor', 'label' => 'Nomor nota', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'penerima', 'label' => 'Penerima', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'unit', 'label' => 'Unit kerja', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'nama', 'label' => 'Nama barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'jumlah', 'label' => 'Jumlah', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'satuan', 'label' => 'Satuan', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'keterangan', 'label' => 'Keterangan', 'format' => 'teks', 'rata' => 'kiri'],
            ];
            $orientasi = 'landscape';
            $judulMode = 'rinci';
        }

        return [
            'judul' => 'Rekap Pengambilan Barang (' . $judulMode . ')',
            'subjudul' => 'Periode ' . Tanggal::pendek($dari) . ' s.d. ' . Tanggal::pendek($sampai) . ' · nota terbit saja (yang dibatalkan tidak dihitung)',
            'orientasi' => $orientasi,
            'kolom' => $kolom,
            'baris' => $baris,
            'total' => null,
            'catatan' => count($baris) . ' baris. Jumlah dalam satuan terkecil; dasar penginputan pengeluaran di SAKTI.',
        ];
    }

    /** @return array<string, mixed> */
    public function hasilRekonsiliasi(Rekonsiliasi $rekon): array
    {
        $baris = [];
        foreach (RekonsiliasiBaris::query()->where('rekonsiliasi_id', $rekon->id)->orderBy('id')->get() as $i => $r) {
            $baris[] = [
                'no' => $i + 1,
                'status' => RekonsiliasiBaris::LABEL[$r->status] ?? $r->status,
                'kode' => $r->kode,
                'nama' => $r->nama,
                'satuan_sakti' => $r->satuan_sakti,
                'saldo_sakti' => $r->saldo_sakti,
                'satuan_simba' => $r->satuan_simba,
                'saldo_simba' => $r->saldo_simba,
                'selisih' => $r->selisih,
                'catatan' => $r->catatan,
            ];
        }

        return [
            'judul' => 'Hasil Rekonsiliasi Persediaan SIMBA dengan SAKTI',
            'subjudul' => 'Tanggal acuan ' . Tanggal::pendek($rekon->tanggal_acuan) . ' · berkas UC: ' . $rekon->nama_file . ($rekon->uakpb ? ' · ' . $rekon->uakpb : ''),
            'orientasi' => 'landscape',
            'kolom' => [
                ['kunci' => 'no', 'label' => 'No', 'format' => 'angka', 'rata' => 'tengah'],
                ['kunci' => 'status', 'label' => 'Status', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'kode', 'label' => 'Kode barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'nama', 'label' => 'Nama barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'satuan_sakti', 'label' => 'Satuan SAKTI', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'saldo_sakti', 'label' => 'Saldo SAKTI', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'satuan_simba', 'label' => 'Satuan SIMBA', 'format' => 'teks', 'rata' => 'tengah'],
                ['kunci' => 'saldo_simba', 'label' => 'Saldo SIMBA', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'selisih', 'label' => 'Selisih (SIMBA - SAKTI)', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'catatan', 'label' => 'Catatan', 'format' => 'teks', 'rata' => 'kiri'],
            ],
            'baris' => $baris,
            'total' => null,
            'catatan' => sprintf(
                'Cocok %d · Selisih %d · Satuan beda %d · Hanya di SAKTI %d · Hanya di SIMBA %d · Saldo nol di kedua sisi %d (tidak ditampilkan).',
                $rekon->jumlah_cocok, $rekon->jumlah_selisih, $rekon->jumlah_satuan_beda, $rekon->jumlah_hanya_sakti, $rekon->jumlah_hanya_simba, $rekon->jumlah_nol
            ),
        ];
    }
}
