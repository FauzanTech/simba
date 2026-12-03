<?php

declare(strict_types=1);

namespace App\Support;

final class Peran
{
    public const ADMIN = 'admin';
    public const PENGURUS = 'pengurus_barang';
    public const OPERATOR = 'operator_sakti';
    public const BENDAHARA = 'bendahara';
    public const PPK = 'ppk';
    public const PIMPINAN = 'pimpinan';

    public const LABEL = [
        self::ADMIN => 'Admin Sistem',
        self::PENGURUS => 'Pengurus Barang',
        self::OPERATOR => 'Operator SAKTI',
        self::BENDAHARA => 'Bendahara',
        self::PPK => 'PPK',
        self::PIMPINAN => 'Pimpinan',
    ];

    /** @return string[] */
    public static function semua(): array
    {
        return array_keys(self::LABEL);
    }
}
