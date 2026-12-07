<?php

declare(strict_types=1);

namespace App\Support;

final class Angka
{
    /** 1050 => "1.050" */
    public static function ribuan(int|float|string|null $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }

        return number_format((float) $v, 0, ',', '.');
    }

    /** 5040000 => "5.040.000"; 600.5 => "600,50" (pecahan hanya ditampilkan bila ada). */
    public static function rupiah(int|float|string|null $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        $f = (float) $v;

        return abs($f - round($f)) < 0.005 ? number_format($f, 0, ',', '.') : number_format($f, 2, ',', '.');
    }

    /** Tampilan sel laporan menurut format kolom: teks | angka | rupiah. */
    public static function format(mixed $v, string $format = 'teks'): string
    {
        if ($v === null || $v === '') {
            return '';
        }

        return match ($format) {
            'angka' => is_numeric($v) ? self::ribuan($v) : (string) $v,
            'rupiah' => is_numeric($v) ? self::rupiah($v) : (string) $v,
            default => (string) $v,
        };
    }
}
