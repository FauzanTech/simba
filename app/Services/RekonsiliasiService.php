<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\Rekonsiliasi;
use App\Models\RekonsiliasiBaris;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Membaca UC, menghitung stok SIMBA pada tanggal acuan, membandingkan, lalu menyimpan hasilnya (FR-60 sampai FR-63). */
class RekonsiliasiService
{
    public function buat(string $path, string $namaFile, ?string $tanggalAcuan, int $userId): Rekonsiliasi
    {
        $hasil = UcParser::baca($path, $namaFile);
        $tanggal = $tanggalAcuan ?: ($hasil['meta']['tanggal_cetak'] ?? Carbon::today()->toDateString());

        return $this->proses($hasil['baris'], $hasil['meta'], $tanggal, $namaFile, $userId, true, 'uc');
    }

    /** Daftar barang untuk SaldoManualParser (semua barang, termasuk yang nonaktif). */
    public function barangUntukManual(): array
    {
        return Barang::query()->get(['id', 'kode', 'nama_baku', 'satuan', 'aktif'])
            ->map(static fn (Barang $b) => ['id' => $b->id, 'kode' => $b->kode, 'nama' => $b->nama_baku, 'satuan' => $b->satuan, 'aktif' => (bool) $b->aktif])
            ->all();
    }

    /**
     * Rekonsiliasi dari saldo SAKTI yang diketik (FR-61). $lengkap = true bila pengguna menyatakan daftarnya memuat
     * semua barang; selain itu barang yang tidak disebut tidak dilaporkan "hanya di SIMBA".
     *
     * @param  array<int, array<string, mixed>>  $baris  keluaran SaldoManualParser::baca()['baris']
     */
    public function buatManual(array $baris, string $tanggal, int $userId, bool $lengkap): Rekonsiliasi
    {
        $nama = 'Input manual SAKTI (' . count($baris) . ' baris, ' . ($lengkap ? 'daftar lengkap' : 'sebagian barang') . ')';

        return $this->proses($baris, [], $tanggal, $nama, $userId, $lengkap, 'manual');
    }

    /**
     * @param  array<int, array<string, mixed>>  $barisSakti
     * @param  array<string, mixed>  $meta
     */
    private function proses(array $barisSakti, array $meta, string $tanggal, string $namaFile, int $userId, bool $lengkap, string $sumber): Rekonsiliasi
    {
        $barang = Barang::query()->with('satuanTambahan')->get(['id', 'kode', 'nama_baku', 'satuan'])
            ->map(static fn (Barang $b) => [
                'id' => $b->id,
                'kode' => $b->kode,
                'nama' => $b->nama_baku,
                'satuan' => $b->satuan,
                'sementara' => $b->kodeSementara(),
                'konversi' => $b->satuanTambahan->mapWithKeys(static fn ($s) => [mb_strtolower($s->nama) => (int) $s->faktor])->all(),
            ])->all();

        // Stok SIMBA pada tanggal acuan = jumlah mutasi sampai tanggal itu (transaksi sesudahnya tidak ikut).
        $stok = DB::table('mutasi_stok')->where('tanggal', '<=', $tanggal)->groupBy('barang_id')
            ->selectRaw('barang_id, SUM(jumlah) as total')->pluck('total', 'barang_id')
            ->map(static fn ($v) => (int) $v)->all();

        $banding = Rekonsiliator::bandingkan($barisSakti, $barang, $stok, $lengkap);
        $r = $banding['ringkas'];

        return DB::transaction(function () use ($banding, $r, $namaFile, $tanggal, $meta, $userId, $lengkap, $sumber) {
            $rekon = Rekonsiliasi::query()->create([
                'tanggal_acuan' => $tanggal,
                'nama_file' => mb_substr($namaFile, 0, 255),
                'lengkap' => $lengkap,
                'uakpb' => $meta['uakpb'] ?? null,
                'kode_uakpb' => $meta['kode_uakpb'] ?? null,
                'status' => 'draft',
                'jumlah_cocok' => $r['cocok'],
                'jumlah_selisih' => $r['selisih'],
                'jumlah_satuan_beda' => $r['satuan_beda'],
                'jumlah_hanya_sakti' => $r['hanya_sakti'],
                'jumlah_hanya_simba' => $r['hanya_simba'],
                'jumlah_nol' => $r['nol'],
                'jumlah_galat_uc' => $r['galat_uc'],
                'dibuat_oleh' => $userId,
            ]);

            foreach (array_chunk($banding['baris'], 500) as $potong) {
                $potong = array_map(static fn (array $b) => $b + ['rekonsiliasi_id' => $rekon->id], $potong);
                RekonsiliasiBaris::query()->insert($potong);
            }

            AuditService::catat('buat', 'rekonsiliasi', $rekon->id, null, [
                'sumber' => $sumber,
                'lengkap' => $lengkap,
                'tanggal_acuan' => $tanggal,
                'cocok' => $r['cocok'],
                'selisih' => $r['selisih'],
                'hanya_sakti' => $r['hanya_sakti'],
                'hanya_simba' => $r['hanya_simba'],
            ]);

            return $rekon;
        });
    }
}
