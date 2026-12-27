<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Teks;

/**
 * Membaca saldo SAKTI yang diketik atau ditempel pengguna (FR-61), satu barang per baris:
 *
 *     nama atau kode ; saldo ; satuan        (satuan boleh dikosongkan)
 *
 * Pemisah: titik koma, garis tegak (|), atau Tab (hasil salin dari Excel). Nama dicocokkan dengan nama baku di
 * master (huruf besar/kecil dan spasi ganda tidak dibedakan), kode dicocokkan persis. Hasilnya berbentuk sama
 * dengan keluaran UcParser sehingga bisa langsung dibandingkan oleh Rekonsiliator. Murni (tanpa database).
 */
final class SaldoManualParser
{
    public const MAKS_BARIS = 3000;

    private const SALDO_MAKS = 2000000000;

    /**
     * @param  array<int, array{id: int, kode: string, nama: string, satuan: string, aktif: bool}>  $barang
     * @return array{baris: array<int, array<string, mixed>>, galat: array<int, string>}
     */
    public static function baca(string $teks, array $barang): array
    {
        $perKode = [];
        $perNama = [];
        foreach ($barang as $b) {
            $perKode[$b['kode']] = $b;
            $perNama[Teks::kunci($b['nama'])][] = $b;
        }

        $baris = [];
        $galat = [];
        $terlihat = []; // kunci barang => nomor baris pertama, untuk menolak barang yang diketik dua kali
        $diproses = 0;

        foreach (preg_split('/\R/u', $teks) ?: [] as $i => $mentah) {
            $no = $i + 1;
            $garis = trim($mentah);
            if ($garis === '') {
                continue;
            }
            if (++$diproses > self::MAKS_BARIS) {
                $galat[] = 'Terlalu banyak baris: maksimal ' . self::MAKS_BARIS . ' baris sekali masuk.';
                break;
            }

            $bagian = array_map('trim', preg_split('/\t|;|\|/u', $garis) ?: []);
            while (count($bagian) > 2 && end($bagian) === '') {
                array_pop($bagian); // "nama ; 10 ;" : satuan dikosongkan
            }
            if (count($bagian) < 2 || $bagian[0] === '') {
                $galat[] = "Baris {$no}: tulis nama atau kode, lalu saldo (dan satuan bila perlu), dipisah titik koma, garis tegak, atau Tab.";
                continue;
            }
            if (count($bagian) > 3) {
                $galat[] = "Baris {$no}: terlalu banyak kolom. Bentuknya: nama atau kode ; saldo ; satuan.";
                continue;
            }

            [$saldo, $pesan] = self::saldo($bagian[1]);
            if ($pesan !== null) {
                $galat[] = "Baris {$no}: {$pesan}";
                continue;
            }

            $b = $perKode[$bagian[0]] ?? null;
            if ($b === null) {
                $calon = $perNama[Teks::kunci($bagian[0])] ?? [];
                $aktif = array_values(array_filter($calon, static fn (array $c) => $c['aktif']));
                if (count($aktif) === 1) {
                    $b = $aktif[0];
                } elseif (count($aktif) === 0 && count($calon) === 1) {
                    $b = $calon[0];
                } elseif (count($aktif) > 1 || count($calon) > 1) {
                    $galat[] = "Baris {$no}: nama \"{$bagian[0]}\" cocok dengan lebih dari satu barang di master. Tulis kodenya.";
                    continue;
                }
            }

            $kunci = $b !== null ? 'id:' . $b['id'] : 'teks:' . Teks::kunci($bagian[0]);
            if (isset($terlihat[$kunci])) {
                $galat[] = "Baris {$no}: \"{$bagian[0]}\" sudah ditulis di baris {$terlihat[$kunci]}.";
                continue;
            }
            $terlihat[$kunci] = $no;

            $satuan = $bagian[2] ?? '';
            $baris[] = [
                'baris_ke' => $no,
                'kode' => $b['kode'] ?? $bagian[0],
                'nama' => $b['nama'] ?? $bagian[0],
                'satuan' => $satuan !== '' ? $satuan : ($b['satuan'] ?? '-'),
                'saldo' => $saldo,
                'galat' => null,
            ];
        }

        return ['baris' => $baris, 'galat' => $galat];
    }

    /** @return array{0: int|null, 1: string|null} */
    private static function saldo(string $nilai): array
    {
        $s = preg_replace('/\s+/u', '', $nilai) ?? '';
        if ($s === '') {
            return [null, 'saldo kosong.'];
        }
        if (str_starts_with($s, '-')) {
            return [null, "saldo \"{$nilai}\" negatif."];
        }
        // Boleh memakai titik sebagai pemisah ribuan (1.250), tidak boleh desimal.
        if (preg_match('/^\d{1,3}(\.\d{3})+$|^\d+$/', $s) !== 1) {
            return [null, "saldo \"{$nilai}\" bukan bilangan bulat."];
        }
        $n = (int) str_replace('.', '', $s);
        if ($n > self::SALDO_MAKS) {
            return [null, 'saldo terlalu besar.'];
        }

        return [$n, null];
    }
}
