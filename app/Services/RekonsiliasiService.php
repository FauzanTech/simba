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
        $hasil = UcParser::baca($path);
        $tanggal = $tanggalAcuan ?: ($hasil['meta']['tanggal_cetak'] ?? Carbon::today()->toDateString());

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

        $banding = Rekonsiliator::bandingkan($hasil['baris'], $barang, $stok);
        $r = $banding['ringkas'];

        return DB::transaction(function () use ($banding, $r, $namaFile, $tanggal, $hasil, $userId) {
            $rekon = Rekonsiliasi::query()->create([
                'tanggal_acuan' => $tanggal,
                'nama_file' => mb_substr($namaFile, 0, 255),
                'uakpb' => $hasil['meta']['uakpb'] ?? null,
                'kode_uakpb' => $hasil['meta']['kode_uakpb'] ?? null,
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
