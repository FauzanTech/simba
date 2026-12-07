<?php

namespace Tests\Unit;

use App\Services\Pencadangan;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Bagian murni Pencadangan (tanpa mysqldump): nama berkas, rotasi, dan berkas opsi klien. */
class PencadanganTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/simba-uji-cadangan-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0775, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($this->dir);
    }

    private function layanan(int $hari = 30): Pencadangan
    {
        return new Pencadangan(['host' => '127.0.0.1', 'port' => 3306, 'database' => 'simba', 'username' => 'root', 'password' => 'a"b\\c'], $this->dir, null, 'mysqldump', 'mysql', $hari);
    }

    public function test_waktu_dibaca_dari_nama_berkas(): void
    {
        $w = Pencadangan::waktuDariNama('simba-20261204-180005.sql.gz');
        $this->assertSame('2026-12-04 18:00:05', $w->format('Y-m-d H:i:s'));
        $this->assertNull(Pencadangan::waktuDariNama('simba-lain.sql.gz'));
        $this->assertNull(Pencadangan::waktuDariNama('../simba-20261204-180005.sql.gz'));
    }

    public function test_rotasi_menghapus_yang_lebih_dari_batas_tetapi_menyisakan_tiga_terbaru(): void
    {
        foreach (['20260101-010101', '20260110-010101', '20261120-010101', '20261201-010101', '20261203-010101'] as $n) {
            file_put_contents("{$this->dir}/simba-{$n}.sql.gz", 'x');
        }
        file_put_contents("{$this->dir}/catatan.txt", 'bukan cadangan');

        $dihapus = $this->layanan(30)->bersihkan($this->dir, new DateTimeImmutable('2026-12-04 18:00:00'));

        $this->assertSame(['simba-20260110-010101.sql.gz', 'simba-20260101-010101.sql.gz'], $dihapus);
        $this->assertCount(3, $this->layanan()->daftar());
        $this->assertFileExists("{$this->dir}/catatan.txt");
    }

    public function test_cadangan_tidak_pernah_habis_walau_semuanya_lama(): void
    {
        foreach (['20250101-010101', '20250102-010101', '20250103-010101'] as $n) {
            file_put_contents("{$this->dir}/simba-{$n}.sql.gz", 'x');
        }

        $this->assertSame([], $this->layanan(30)->bersihkan($this->dir, new DateTimeImmutable('2026-12-04')));
        $this->assertCount(3, $this->layanan()->daftar());
    }

    public function test_berkas_opsi_klien_meloloskan_tanda_kutip_dan_garis_miring(): void
    {
        $jalur = $this->layanan()->tulisOpsiKlien();
        $isi = (string) file_get_contents($jalur);
        unlink($jalur);

        $this->assertStringContainsString("[client]\n", $isi);
        $this->assertStringContainsString('password="a\\"b\\\\c"', $isi);
        $this->assertStringContainsString('port=3306', $isi);
    }
}
