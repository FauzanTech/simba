<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Teks;

/**
 * Perbandingan saldo SAKTI (hasil baca UC) dengan stok SIMBA pada tanggal acuan (FR-60 sampai FR-63).
 * Murni (tanpa database) supaya mudah diuji. Pencocokan memakai kode barang SAKTI; barang SIMBA yang
 * kodenya masih sementara (TMP-...) dicocokkan lewat nama. Satuan yang berbeda dikonversi bila SAKTI memakai
 * salah satu satuan pembelian yang terdaftar di SIMBA (mis. SAKTI 6 Lusin = SIMBA 72 Buah).
 */
final class Rekonsiliator
{
    /** Urutan tampil: yang perlu ditindaklanjuti lebih dulu. */
    public const URUTAN = ['selisih' => 0, 'satuan_beda' => 1, 'hanya_sakti' => 2, 'hanya_simba' => 3, 'cocok' => 4];

    /**
     * @param  array<int, array<string, mixed>>  $uc  baris dari UcParser::baca() (kode, nama, satuan, saldo, galat)
     * @param  array<int, array{id: int, kode: string, nama: string, satuan: string, sementara: bool, konversi: array<string, int>}>  $barang
     * @param  array<int|string, int>  $stok  barang_id => stok SIMBA pada tanggal acuan (satuan terkecil)
     * @param  bool  $lengkap  true: daftar SAKTI memuat semua barang (UC), sehingga barang SIMBA yang tidak ada di daftar
     *                         dilaporkan "hanya di SIMBA". false: daftar sebagian (input manual), barang yang tidak
     *                         disebut dilewati karena tidak ada klaim apa pun tentang saldonya di SAKTI.
     * @return array{baris: array<int, array<string, mixed>>, ringkas: array<string, int>}
     */
    public static function bandingkan(array $uc, array $barang, array $stok, bool $lengkap = true): array
    {
        $perKode = [];
        $sementaraPerNama = [];
        foreach ($barang as $b) {
            $perKode[$b['kode']] = $b;
            if ($b['sementara']) {
                $sementaraPerNama[Teks::kunci($b['nama'])][] = $b;
            }
        }

        $ringkas = ['cocok' => 0, 'selisih' => 0, 'satuan_beda' => 0, 'hanya_sakti' => 0, 'hanya_simba' => 0, 'nol' => 0, 'galat_uc' => 0];
        $baris = [];
        $dipakai = [];

        foreach ($uc as $u) {
            if (($u['galat'] ?? null) !== null) {
                $ringkas['galat_uc']++;
                continue;
            }
            $saldo = (int) $u['saldo'];
            $catatan = null;

            $b = $perKode[$u['kode']] ?? null;
            if ($b === null && $saldo > 0) {
                $calon = $sementaraPerNama[Teks::kunci((string) $u['nama'])] ?? [];
                if (count($calon) === 1) {
                    $b = $calon[0];
                    $catatan = 'Kode di SIMBA masih sementara (' . $b['kode'] . '): ganti ke ' . $u['kode'] . ' lewat Master Barang > Ubah.';
                }
            }

            if ($b === null) {
                if ($saldo === 0) {
                    $ringkas['nol']++;
                    continue;
                }
                $baris[] = self::baris(null, (string) $u['kode'], (string) $u['nama'], (string) $u['satuan'], $saldo, null, null, null, null, 'hanya_sakti', 'Belum ada di master SIMBA.');
                $ringkas['hanya_sakti']++;
                continue;
            }

            $dipakai[$b['id']] = true;
            $simba = (int) ($stok[$b['id']] ?? 0);
            if ($saldo === 0 && $simba === 0) {
                $ringkas['nol']++;
                continue;
            }

            $satSakti = mb_strtolower((string) $u['satuan']);
            $konversi = null;
            if ($satSakti === mb_strtolower($b['satuan']) || $u['satuan'] === '-') {
                $konversi = $saldo;
                if ($u['satuan'] === '-') {
                    $catatan ??= 'Satuan SAKTI "-": dibandingkan apa adanya.';
                }
            } elseif (isset($b['konversi'][$satSakti])) {
                $konversi = $saldo * $b['konversi'][$satSakti];
                $catatan ??= $saldo . ' ' . $u['satuan'] . ' x ' . $b['konversi'][$satSakti] . ' = ' . $konversi . ' ' . $b['satuan'] . '.';
            }

            if ($konversi === null) {
                $status = 'satuan_beda';
                $selisih = null;
                $catatan ??= 'Satuan SAKTI (' . $u['satuan'] . ') berbeda dengan SIMBA (' . $b['satuan'] . ') dan belum ada konversinya: tambahkan di Master Barang > Ubah.';
            } else {
                $selisih = $simba - $konversi;
                $status = $selisih === 0 ? 'cocok' : 'selisih';
            }
            $ringkas[$status]++;
            $baris[] = self::baris($b['id'], $b['kode'], $b['nama'], (string) $u['satuan'], $saldo, $b['satuan'], $simba, $konversi, $selisih, $status, $catatan);
        }

        foreach ($lengkap ? $barang : [] as $b) {
            if (isset($dipakai[$b['id']])) {
                continue;
            }
            $simba = (int) ($stok[$b['id']] ?? 0);
            if ($simba === 0) {
                continue;
            }
            $baris[] = self::baris($b['id'], $b['kode'], $b['nama'], null, null, $b['satuan'], $simba, null, $simba, 'hanya_simba', 'Tidak ada di UC (saldo SAKTI dianggap 0).');
            $ringkas['hanya_simba']++;
        }

        usort($baris, static function (array $a, array $c): int {
            return [self::URUTAN[$a['status']], mb_strtolower($a['nama'])] <=> [self::URUTAN[$c['status']], mb_strtolower($c['nama'])];
        });

        return ['baris' => $baris, 'ringkas' => $ringkas];
    }

    /** @return array<string, mixed> */
    private static function baris(?int $barangId, string $kode, string $nama, ?string $satSakti, ?int $saldoSakti, ?string $satSimba, ?int $saldoSimba, ?int $saldoSaktiKonversi, ?int $selisih, string $status, ?string $catatan): array
    {
        return [
            'barang_id' => $barangId,
            'kode' => $kode,
            'nama' => $nama,
            'satuan_sakti' => $satSakti,
            'saldo_sakti' => $saldoSakti,
            'satuan_simba' => $satSimba,
            'saldo_simba' => $saldoSimba,
            'saldo_sakti_konversi' => $saldoSaktiKonversi,
            'selisih' => $selisih,
            'status' => $status,
            'catatan' => $catatan,
        ];
    }
}
