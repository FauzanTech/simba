<?php

namespace Tests\Unit;

use App\Support\Angka;
use App\Support\Tanggal;
use App\Support\Terbilang;
use PHPUnit\Framework\TestCase;

class TerbilangTest extends TestCase
{
    public function test_angka_menjadi_kata_seperti_pada_bst(): void
    {
        $this->assertSame('Dua Belas', Terbilang::kata(12));
        $this->assertSame('Dua Ribu Dua Puluh Enam', Terbilang::kata(2026));
        $this->assertSame('Sebelas', Terbilang::kata(11));
        $this->assertSame('Dua Puluh', Terbilang::kata(20));
        $this->assertSame('Tiga Puluh Satu', Terbilang::kata(31));
        $this->assertSame('Seratus Lima', Terbilang::kata(105));
        $this->assertSame('Seribu', Terbilang::kata(1000));
        $this->assertSame('Satu Juta Dua Ratus Ribu', Terbilang::kata(1200000));
    }

    public function test_nama_hari_dihitung_dari_tanggal(): void
    {
        $this->assertSame('Kamis', Tanggal::hari('2026-11-12'));
        $this->assertSame('Senin', Tanggal::hari('2026-11-02'));
        $this->assertSame('November', Tanggal::bulan('2026-11-12'));
    }

    public function test_format_angka_rupiah(): void
    {
        $this->assertSame('5.040.000', Angka::rupiah(5040000));
        $this->assertSame('600,50', Angka::rupiah('600.5'));
        $this->assertSame('1.050', Angka::ribuan(1050));
        $this->assertSame('', Angka::rupiah(null));
    }
}
