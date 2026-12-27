<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Periode cepat untuk laporan (FR-44: harian, mingguan, bulanan). Satu sumber untuk server dan layar:
 * layar membaca rentangnya dari atribut data-*, jadi tidak ada logika tanggal ganda di JavaScript.
 * Minggu dihitung Senin sampai hari ini; "minggu lalu" Senin sampai Minggu penuh.
 */
class Periode
{
    /** @return array<string, array{label: string, dari: string, sampai: string}> */
    public static function semua(Carbon $hariIni): array
    {
        $hari = $hariIni->copy()->startOfDay();
        $mingguIni = $hari->copy()->startOfWeek(Carbon::MONDAY);
        $mingguLalu = $mingguIni->copy()->subWeek();
        $bulanLalu = $hari->copy()->startOfMonth()->subMonthNoOverflow();

        return [
            'hari_ini' => ['label' => 'Hari ini', 'dari' => $hari->toDateString(), 'sampai' => $hari->toDateString()],
            'kemarin' => ['label' => 'Kemarin', 'dari' => $hari->copy()->subDay()->toDateString(), 'sampai' => $hari->copy()->subDay()->toDateString()],
            'minggu_ini' => ['label' => 'Minggu ini (Senin sampai hari ini)', 'dari' => $mingguIni->toDateString(), 'sampai' => $hari->toDateString()],
            'minggu_lalu' => ['label' => 'Minggu lalu (Senin sampai Minggu)', 'dari' => $mingguLalu->toDateString(), 'sampai' => $mingguLalu->copy()->endOfWeek(Carbon::SUNDAY)->toDateString()],
            'bulan_ini' => ['label' => 'Bulan ini', 'dari' => $hari->copy()->startOfMonth()->toDateString(), 'sampai' => $hari->toDateString()],
            'bulan_lalu' => ['label' => 'Bulan lalu', 'dari' => $bulanLalu->toDateString(), 'sampai' => $bulanLalu->copy()->endOfMonth()->toDateString()],
        ];
    }

    /** @return array{dari: string, sampai: string}|null null bila kode tidak dikenal */
    public static function cari(?string $kode, Carbon $hariIni): ?array
    {
        $p = self::semua($hariIni)[(string) $kode] ?? null;

        return $p === null ? null : ['dari' => $p['dari'], 'sampai' => $p['sampai']];
    }
}
