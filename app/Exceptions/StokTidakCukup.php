<?php

namespace App\Exceptions;

use RuntimeException;

class StokTidakCukup extends RuntimeException
{
    public function __construct(
        public readonly string $namaBarang,
        public readonly int $diminta,
        public readonly int $sisa,
        public readonly string $satuan = '',
    ) {
        parent::__construct(sprintf(
            'Stok "%s" tidak cukup: diminta %d %s, sisa %d %s.',
            $namaBarang,
            $diminta,
            $satuan,
            $sisa,
            $satuan
        ));
    }
}
