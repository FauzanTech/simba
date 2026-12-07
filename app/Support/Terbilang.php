<?php

declare(strict_types=1);

namespace App\Support;

/** Angka menjadi kata berbahasa Indonesia, huruf awal kapital tiap kata: 12 => "Dua Belas", 2026 => "Dua Ribu Dua Puluh Enam". */
final class Terbilang
{
    private const SATUAN = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

    public static function kata(int $n): string
    {
        if ($n < 0) {
            return 'Minus ' . self::kata(-$n);
        }
        if ($n === 0) {
            return 'Nol';
        }

        return self::rangkai($n);
    }

    private static function rangkai(int $n): string
    {
        $sisa = static fn (int $x, int $pembagi): string => $x % $pembagi > 0 ? ' ' . self::rangkai($x % $pembagi) : '';

        return match (true) {
            $n < 12 => self::SATUAN[$n],
            $n < 20 => self::SATUAN[$n - 10] . ' Belas',
            $n < 100 => self::SATUAN[intdiv($n, 10)] . ' Puluh' . $sisa($n, 10),
            $n < 200 => 'Seratus' . $sisa($n, 100),
            $n < 1000 => self::SATUAN[intdiv($n, 100)] . ' Ratus' . $sisa($n, 100),
            $n < 2000 => 'Seribu' . $sisa($n, 1000),
            $n < 1_000_000 => self::rangkai(intdiv($n, 1000)) . ' Ribu' . $sisa($n, 1000),
            $n < 1_000_000_000 => self::rangkai(intdiv($n, 1_000_000)) . ' Juta' . $sisa($n, 1_000_000),
            default => self::rangkai(intdiv($n, 1_000_000_000)) . ' Miliar' . $sisa($n, 1_000_000_000),
        };
    }
}
