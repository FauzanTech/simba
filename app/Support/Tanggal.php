<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;

final class Tanggal
{
    private const BULAN = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    private const HARI = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    /** 2026-11-12 => "Kamis" (dihitung dari tanggal, bukan diketik). */
    public static function hari(DateTimeInterface|string $t): string
    {
        $d = $t instanceof DateTimeInterface ? $t : new DateTimeImmutable($t);

        return self::HARI[(int) $d->format('N')];
    }

    /** 2026-11-12 => "November" */
    public static function bulan(DateTimeInterface|string $t): string
    {
        $d = $t instanceof DateTimeInterface ? $t : new DateTimeImmutable($t);

        return self::BULAN[(int) $d->format('n')];
    }

    /** 2026-12-02 => "2 Desember 2026" */
    public static function indo(DateTimeInterface|string|null $t): string
    {
        if ($t === null || $t === '') {
            return '';
        }
        $d = $t instanceof DateTimeInterface ? $t : new DateTimeImmutable($t);

        return $d->format('j') . ' ' . self::BULAN[(int) $d->format('n')] . ' ' . $d->format('Y');
    }

    /** 2026-12-02 => "02/12/2026" */
    public static function pendek(DateTimeInterface|string|null $t): string
    {
        if ($t === null || $t === '') {
            return '';
        }
        $d = $t instanceof DateTimeInterface ? $t : new DateTimeImmutable($t);

        return $d->format('d/m/Y');
    }
}
