<?php

namespace App\Services\Laporan;

use App\Models\Barang;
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
