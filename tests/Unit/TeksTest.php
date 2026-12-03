<?php

namespace Tests\Unit;

use App\Support\Tanggal;
use App\Support\Teks;
use PHPUnit\Framework\TestCase;

class TeksTest extends TestCase
{
    public function test_kunci_merapatkan_spasi_dan_memakai_huruf_kecil(): void
    {
        $this->assertSame('pensil 2b', Teks::kunci("  Pensil   2B "));
        $this->assertSame(Teks::kunci('Kertas HVS A4'), Teks::kunci("kertas\u{00A0}hvs  a4"));
    }

    public function test_bersih_menjaga_spasi_tengah_agar_nama_identik_dengan_sakti(): void
    {
        $this->assertSame('pensil  2B', Teks::bersih(" pensil  2B\n"));
    }

    public function test_longgar_hanya_huruf_dan_angka(): void
    {
        $this->assertSame('pensil2b', Teks::longgar("Pensil 2 B'"));
    }

    public function test_like_aman_meloloskan_karakter_khusus(): void
    {
        $this->assertSame('100\\%\\_', Teks::likeAman('100%_'));
    }

    public function test_tanggal_indonesia(): void
    {
        $this->assertSame('2 Desember 2026', Tanggal::indo('2026-12-02'));
        $this->assertSame('02/12/2026', Tanggal::pendek('2026-12-02'));
        $this->assertSame('', Tanggal::indo(null));
    }
}
