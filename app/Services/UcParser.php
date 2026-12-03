<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Teks;
use RuntimeException;

/**
 * Membaca berkas "Bahan Opname" (UC_PER014) hasil cetak SAKTI yang dikonversi ke XLSX.
 * Kolom dikenali dari baris judul (Kode Barang, Nama Barang, Satuan, Saldo), bukan dari posisi tetap,
 * dan hanya baris yang kolom kodenya berupa angka panjang yang dianggap barang.
 */
final class UcParser
{
    /**
     * @return array{meta: array<string, string|null>, baris: array<int, array<string, mixed>>}
     */
    public static function baca(string $path): array
    {
        $rows = XlsxReader::bacaSheetPertama($path);
        [$barisJudul, $kolom] = self::cariJudul($rows);
        if ($barisJudul === null) {
            throw new RuntimeException('Format tidak dikenali: baris judul "Kode Barang", "Nama Barang", "Satuan", "Saldo" tidak ditemukan. Pastikan ini berkas Bahan Opname (UC) dari SAKTI.');
        }

        $meta = self::bacaMeta($rows, $barisJudul);
        $hasil = [];
        $kodeTerlihat = [];
        foreach ($rows as $nomor => $sel) {
            if ($nomor <= $barisJudul) {
                continue;
            }
            $kode = Teks::bersih($sel[$kolom['kode']] ?? null);
            if (! preg_match('/^\d{10,20}$/', $kode)) {
                continue; // judul halaman, footer, baris kosong
            }

            $nama = Teks::bersih($sel[$kolom['nama']] ?? null);
            $satuan = Teks::bersih($sel[$kolom['satuan']] ?? null);
            [$saldo, $galat] = self::saldo($sel[$kolom['saldo']] ?? null);

            if ($nama === '') {
                $galat ??= 'Nama barang kosong.';
            }
            if (mb_strlen($nama) > 255) {
                $galat ??= 'Nama barang lebih dari 255 karakter.';
            }
            if (mb_strlen($satuan) > 50) {
                $galat ??= 'Satuan lebih dari 50 karakter.';
            }
            if (isset($kodeTerlihat[$kode])) {
                $galat ??= 'Kode barang ganda di dalam berkas (sama dengan baris ' . $kodeTerlihat[$kode] . ').';
            }
            $kodeTerlihat[$kode] ??= $nomor;

            $hasil[] = [
                'baris_ke' => $nomor,
                'kode' => $kode,
                'nama' => $nama,
                'satuan' => $satuan === '' ? '-' : $satuan,
                'saldo' => $saldo,
                'galat' => $galat,
            ];
        }

        return ['meta' => $meta, 'baris' => $hasil];
    }

    /**
     * @param  array<int, array<int, string|null>>  $rows
     * @return array{0: int|null, 1: array<string, int>}
     */
    private static function cariJudul(array $rows): array
    {
        $dicek = 0;
        foreach ($rows as $nomor => $sel) {
            if (++$dicek > 40) {
                break;
            }
            $peta = [];
            foreach ($sel as $kol => $nilai) {
                $t = mb_strtolower(Teks::bersih($nilai), 'UTF-8');
                if ($t === 'kode barang') {
                    $peta['kode'] = $kol;
                } elseif ($t === 'nama barang') {
                    $peta['nama'] = $kol;
                } elseif ($t === 'satuan') {
                    $peta['satuan'] = $kol;
                } elseif (str_starts_with($t, 'saldo')) {
                    $peta['saldo'] = $kol;
                }
            }
            if (count($peta) === 4) {
                return [$nomor, $peta];
            }
        }

        return [null, []];
    }

    /**
     * @param  array<int, array<int, string|null>>  $rows
     * @return array<string, string|null>
     */
    private static function bacaMeta(array $rows, int $barisJudul): array
    {
        $teks = '';
        foreach ($rows as $nomor => $sel) {
            if ($nomor >= $barisJudul) {
                break;
            }
            $teks .= implode("\n", array_filter($sel, static fn ($v) => $v !== null && $v !== '')) . "\n";
        }

        $meta = ['kode_uakpb' => null, 'uakpb' => null, 'tanggal_cetak' => null];
        if (preg_match('/KODE UAKPB\s*:\s*([^\r\n]+)/i', $teks, $m)) {
            $meta['kode_uakpb'] = Teks::bersih($m[1]);
        }
        if (preg_match('/(?<!KODE )UAKPB\s*:\s*([^\r\n]+)/i', $teks, $m)) {
            $meta['uakpb'] = Teks::bersih($m[1]);
        }
        if (preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $teks, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            $meta['tanggal_cetak'] = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }

        return $meta;
    }

    /** @return array{0: int|null, 1: string|null} [saldo, pesanGalat] */
    private static function saldo(?string $mentah): array
    {
        $s = Teks::bersih($mentah);
        if ($s === '') {
            return [null, 'Saldo kosong.'];
        }
        if (preg_match('/^-?\d+(\.0+)?$/', $s)) {
            $n = (int) $s;
            if ($n < 0) {
                return [null, 'Saldo negatif (' . $n . ').'];
            }
            if ($n > 2147483647) {
                return [null, 'Saldo terlalu besar.'];
            }

            return [$n, null];
        }

        return [null, 'Saldo "' . $s . '" bukan bilangan bulat.'];
    }
}
