<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Peringatan nama barang yang mirip dengan yang sudah ada (FR-12). Nama baku harus identik dengan SAKTI, jadi
 * salah ketik dan perbedaan spasi harus ketahuan sebelum menjadi barang ganda. Hanya memberi peringatan, tidak memblokir.
 *
 * Dua tingkat, keduanya pada kunci longgar (huruf dan angka saja, huruf kecil):
 *  1. sama persis      : berbeda hanya spasi, tanda baca, atau huruf besar/kecil;
 *  2. hampir sama      : kemiripan huruf (Levenshtein) minimal AMBANG pada nama yang cukup panjang. Pasangan yang hanya
 *                        berbeda angka (Kertas A4 70 gr dan 80 gr) dianggap varian, bukan salah ketik.
 */
final class NamaMirip
{
    public const AMBANG = 0.9;

    public const MIN_PANJANG = 10;

    /** Panjang minimum bagian huruf (tanpa angka) agar dua nama dianggap satu keluarga varian (FR-15). */
    public const MIN_PANJANG_KELUARGA = 6;

    /**
     * @param  iterable<array{id: int, nama: string, kode: string, aktif: bool}>  $kandidat
     * @return array<int, array{id: int, nama: string, kode: string, aktif: bool, skor: float, alasan: string}>
     */
    public static function cari(string $nama, iterable $kandidat, ?int $kecualiId = null, int $maks = 3): array
    {
        $acuan = Teks::longgar($nama);
        if ($acuan === '') {
            return [];
        }
        $acuanTanpaAngka = preg_replace('/\d+/u', '', $acuan) ?? $acuan;

        $hasil = [];
        foreach ($kandidat as $k) {
            if ($kecualiId !== null && $k['id'] === $kecualiId) {
                continue;
            }
            $kunci = Teks::longgar($k['nama']);
            if ($kunci === $acuan) {
                $hasil[] = $k + ['skor' => 1.0, 'alasan' => 'sama bila spasi, tanda baca, dan huruf besar/kecil diabaikan'];
                continue;
            }
            if (mb_strlen($acuan) < self::MIN_PANJANG || mb_strlen($kunci) < self::MIN_PANJANG) {
                continue;
            }
            if ((preg_replace('/\d+/u', '', $kunci) ?? $kunci) === $acuanTanpaAngka) {
                continue; // hanya beda angka: varian ukuran/tipe, bukan salah ketik
            }
            $skor = self::kemiripan($acuan, $kunci);
            if ($skor >= self::AMBANG) {
                $hasil[] = $k + ['skor' => round($skor, 3), 'alasan' => 'hanya beda sedikit huruf (mungkin salah ketik)'];
            }
        }

        usort($hasil, static fn (array $a, array $b) => [$b['skor'], $b['aktif'] ? 1 : 0] <=> [$a['skor'], $a['aktif'] ? 1 : 0]);

        return array_slice($hasil, 0, $maks);
    }

    /**
     * Varian baru (FR-15): barang yang bagian hurufnya sama dengan barang lain tetapi angkanya berbeda
     * (Kertas A4 80 gr bila Kertas A4 70 gr sudah ada). Ini bukan salah ketik, tetapi perlu dipastikan
     * angkanya persis seperti di SAKTI. Hanya informasi, tidak memblokir. Nama yang sama persis
     * (setelah spasi, tanda baca, dan huruf besar/kecil diabaikan) ditangani oleh cari(), bukan di sini.
     *
     * @param  iterable<array{id: int, nama: string, kode: string, aktif: bool}>  $kandidat
     * @return array<int, array{id: int, nama: string, kode: string, aktif: bool}>
     */
    public static function varian(string $nama, iterable $kandidat, ?int $kecualiId = null, int $maks = 3): array
    {
        $acuan = Teks::longgar($nama);
        $huruf = preg_replace('/\d+/u', '', $acuan) ?? $acuan;
        if (mb_strlen($huruf) < self::MIN_PANJANG_KELUARGA || $huruf === $acuan) {
            return []; // bagian huruf terlalu pendek (mis. hanya "A4"), atau tidak ada angka sama sekali
        }

        $hasil = [];
        foreach ($kandidat as $k) {
            if ($kecualiId !== null && $k['id'] === $kecualiId) {
                continue;
            }
            $kunci = Teks::longgar($k['nama']);
            if ($kunci === $acuan) {
                continue;
            }
            if ((preg_replace('/\d+/u', '', $kunci) ?? $kunci) === $huruf && $kunci !== $huruf) {
                $hasil[] = $k;
            }
        }

        usort($hasil, static fn (array $a, array $b) => [$b['aktif'] ? 1 : 0, $a['nama']] <=> [$a['aktif'] ? 1 : 0, $b['nama']]);

        return array_slice($hasil, 0, $maks);
    }

    /** Kalimat info varian baru untuk layar, atau null bila tidak ada keluarga yang cocok. */
    public static function kalimatVarian(string $nama, array $varian): ?string
    {
        if ($varian === []) {
            return null;
        }
        $daftar = array_map(
            static fn (array $m) => sprintf('"%s" (kode %s, %s)', $m['nama'], $m['kode'], $m['aktif'] ? 'aktif' : 'nonaktif'),
            $varian,
        );

        return sprintf('"%s" tampak sebagai varian baru dari barang yang sudah ada: %s. Pastikan angka dan ukurannya persis seperti di SAKTI.', $nama, implode(', ', $daftar));
    }

    /** 1 = identik, 0 = tak ada kesamaan. */
    public static function kemiripan(string $a, string $b): float
    {
        $maks = max(strlen($a), strlen($b));
        if ($maks === 0) {
            return 1.0;
        }

        return 1 - levenshtein(substr($a, 0, 255), substr($b, 0, 255)) / min($maks, 255);
    }

    /**
     * Kalimat peringatan untuk layar, atau null bila tidak ada yang mirip.
     *
     * @param  array<int, array{id: int, nama: string, kode: string, aktif: bool, skor: float, alasan: string}>  $mirip
     */
    public static function kalimat(array $mirip): ?string
    {
        if ($mirip === []) {
            return null;
        }
        $daftar = array_map(
            static fn (array $m) => sprintf('"%s" (kode %s, %s; %s)', $m['nama'], $m['kode'], $m['aktif'] ? 'aktif' : 'nonaktif', $m['alasan']),
            $mirip,
        );

        return 'Nama ini mirip dengan ' . implode(', ', $daftar) . '. Pastikan bukan duplikat; bila itu barang yang sama, pakai yang sudah ada (barang nonaktif bisa diaktifkan kembali).';
    }
}
