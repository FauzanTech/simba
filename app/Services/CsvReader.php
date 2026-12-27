<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Membaca berkas CSV menjadi larik baris yang bentuknya sama dengan keluaran XlsxReader, sehingga UcParser memakai
 * logika pengenalan kolom yang sama untuk keduanya. Menangani BOM UTF-8, sandi Windows-1252 (CSV dari Excel
 * berbahasa Indonesia) dan pemisah koma, titik koma, atau Tab.
 */
final class CsvReader
{
    private const MAKS_BYTE = 25 * 1024 * 1024;

    /** @return array<int, array<int, string|null>> nomor baris (mulai 1, sama dengan nomor baris di Excel) => sel */
    public static function bacaBaris(string $path): array
    {
        $isi = @file_get_contents($path, false, null, 0, self::MAKS_BYTE + 1);
        if ($isi === false) {
            throw new RuntimeException('Berkas CSV tidak bisa dibaca.');
        }
        if (strlen($isi) > self::MAKS_BYTE) {
            throw new RuntimeException('Berkas CSV terlalu besar (maksimal 25 MB).');
        }
        if (str_contains($isi, "\0")) {
            throw new RuntimeException('Berkas ini bukan teks CSV yang valid.');
        }
        if (str_starts_with($isi, "\xEF\xBB\xBF")) {
            $isi = substr($isi, 3);
        }
        if (! mb_check_encoding($isi, 'UTF-8')) {
            $isi = mb_convert_encoding($isi, 'UTF-8', 'Windows-1252');
        }

        $pemisah = self::pemisah($isi);
        $h = fopen('php://temp', 'r+');
        if ($h === false) {
            throw new RuntimeException('Berkas CSV tidak bisa diproses.');
        }
        fwrite($h, $isi);
        rewind($h);

        $baris = [];
        $nomor = 0;
        while (($rekam = fgetcsv($h, 0, $pemisah, '"', '')) !== false) {
            $nomor++;
            if ($rekam === [null]) {
                continue; // baris kosong tetap dihitung agar nomor baris cocok dengan yang terlihat di Excel
            }
            $baris[$nomor] = array_map(static fn ($v) => $v === null ? null : (string) $v, $rekam);
        }
        fclose($h);

        return $baris;
    }

    /** Memilih pemisah yang memecah paling banyak baris awal menjadi 4 kolom atau lebih (UC punya 4 kolom bermakna). */
    private static function pemisah(string $isi): string
    {
        $contoh = [];
        foreach (preg_split('/\R/u', $isi) ?: [] as $garis) {
            if (trim($garis) !== '') {
                $contoh[] = $garis;
            }
            if (count($contoh) >= 20) {
                break;
            }
        }

        $terbaik = ',';
        $skorTerbaik = -1;
        foreach ([';', "\t", ','] as $kandidat) {
            $lebar = 0;
            $jumlah = 0;
            foreach ($contoh as $garis) {
                $n = count(str_getcsv($garis, $kandidat, '"', ''));
                $jumlah += $n;
                $lebar += $n >= 4 ? 1 : 0;
            }
            $skor = $lebar * 100000 + $jumlah;
            if ($skor > $skorTerbaik) {
                $skorTerbaik = $skor;
                $terbaik = $kandidat;
            }
        }

        return $terbaik;
    }
}
