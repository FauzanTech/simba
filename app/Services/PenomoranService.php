<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Penomoran dokumen otomatis per jenis dan tahun. Baris penghitung dikunci selama transaksi,
 * jadi dua pengguna yang menyimpan bersamaan tidak akan mendapat nomor yang sama; bila transaksi
 * dibatalkan, penghitung ikut kembali sehingga nomor tidak berlubang.
 */
class PenomoranService
{
    public function berikutnya(string $jenis, int $tahun): int
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('PenomoranService harus dipanggil di dalam DB::transaction().');
        }

        DB::table('penomoran')->insertOrIgnore(['jenis' => $jenis, 'tahun' => $tahun, 'terakhir' => 0]);
        $baris = DB::table('penomoran')->where('jenis', $jenis)->where('tahun', $tahun)->lockForUpdate()->first();
        $nomor = (int) $baris->terakhir + 1;
        DB::table('penomoran')->where('id', $baris->id)->update(['terakhir' => $nomor]);

        return $nomor;
    }

    /** Nomor yang akan dipakai berikutnya (hanya untuk tampilan; tidak mengunci dan tidak menaikkan penghitung). */
    public function pratinjau(string $jenis, int $tahun): int
    {
        return (int) DB::table('penomoran')->where('jenis', $jenis)->where('tahun', $tahun)->value('terakhir') + 1;
    }

    /**
     * Pola: {no} = nomor 4 digit ("0007"), {n} = nomor apa adanya ("7"), {tahun} = tahun.
     * Contoh: "{no}/NPB/{tahun}" => "0007/NPB/2026"; "BAST/B-{n}/7309/KA.040/{tahun}" => "BAST/B-271/7309/KA.040/2026".
     */
    public function format(string $pola, int $nomor, int $tahun): string
    {
        return strtr($pola, [
            '{no}' => str_pad((string) $nomor, 4, '0', STR_PAD_LEFT),
            '{n}' => (string) $nomor,
            '{tahun}' => (string) $tahun,
        ]);
    }
}
