<?php

namespace App\Services;

use App\Exceptions\PeriodeTerkunci;
use App\Models\Pengaturan;
use App\Models\Rekonsiliasi;

/**
 * Penguncian periode (opsional, dimatikan secara bawaan). Bila diaktifkan Admin di Pengaturan, tanggal acuan
 * rekonsiliasi terakhir yang SELESAI, LENGKAP (dari UC, bukan sebagian), dan BERSIH (tanpa selisih, satuan beda, hanya di SAKTI,
 * hanya di SIMBA, maupun baris UC yang galat) menjadi batas kunci: transaksi bertanggal sampai batas itu ditolak.
 * Saldo awal dikecualikan karena hanya memuat saldo pembuka barang baru.
 */
final class PeriodeKunci
{
    public static function aktif(): bool
    {
        return Pengaturan::ambil('kunci_periode', '0') === '1';
    }

    /** Tanggal terakhir yang terkunci (Y-m-d), atau null bila kunci mati atau belum ada rekonsiliasi yang memenuhi syarat. */
    public static function tanggal(): ?string
    {
        if (! self::aktif()) {
            return null;
        }
        $tanggal = Rekonsiliasi::query()->pengunci()->max('tanggal_acuan');

        return $tanggal === null ? null : substr((string) $tanggal, 0, 10);
    }

    /** @throws PeriodeTerkunci */
    public static function periksa(string $tanggal): void
    {
        $kunci = self::tanggal();
        $tanggal = substr($tanggal, 0, 10);
        if ($kunci !== null && $tanggal <= $kunci) {
            throw new PeriodeTerkunci($kunci, $tanggal);
        }
    }
}
