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

    /** Pola memakai {no} (4 digit) dan {tahun}. Contoh: "{no}/NPB/{tahun}" => "0007/NPB/2026". */
    public function format(string $pola, int $nomor, int $tahun): string
    {
        return strtr($pola, [
            '{no}' => str_pad((string) $nomor, 4, '0', STR_PAD_LEFT),
            '{tahun}' => (string) $tahun,
        ]);
    }
}
