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

    private function hapusPohon(string $dir): void
    {
        foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
            if (in_array(basename($f), ['.', '..'], true)) {
                continue;
            }
            is_dir($f) ? $this->hapusPohon($f) : unlink($f);
        }
        @rmdir($dir);
    }

    public function test_salin_lampiran_bertahap_melewati_yang_sudah_ada_dan_memperbaiki_yang_terpotong(): void
    {
        $akar = sys_get_temp_dir() . '/simba-uji-lampiran-' . bin2hex(random_bytes(4));
        $sumber = $akar . '/sumber/lampiran-nota';
        $salinan = $akar . '/salinan';
        mkdir($sumber . '/2026', 0775, true);
        mkdir($sumber . '/2027', 0775, true);
        file_put_contents($sumber . '/2026/a.pdf', 'AAAA');
        file_put_contents($sumber . '/2026/b.jpg', 'BB');
        file_put_contents($sumber . '/2027/c.png', 'C');
        try {
            $this->assertSame(3, Pencadangan::salinLampiran($sumber, $salinan));
            $this->assertSame('AAAA', file_get_contents($salinan . '/lampiran-nota/2026/a.pdf'));
            $this->assertSame('C', file_get_contents($salinan . '/lampiran-nota/2027/c.png'));
            $this->assertSame(0, Pencadangan::salinLampiran($sumber, $salinan), 'kedua kali tidak ada yang baru');

            file_put_contents($sumber . '/2027/d.pdf', 'DDD');
            $this->assertSame(1, Pencadangan::salinLampiran($sumber, $salinan), 'hanya yang baru');

            unlink($sumber . '/2026/b.jpg');
            $this->assertSame(0, Pencadangan::salinLampiran($sumber, $salinan));
            $this->assertFileExists($salinan . '/lampiran-nota/2026/b.jpg', 'lampiran yang dihapus di SIMBA tetap aman di salinan');

            file_put_contents($salinan . '/lampiran-nota/2026/a.pdf', 'AA'); // salinan terpotong
            $this->assertSame(1, Pencadangan::salinLampiran($sumber, $salinan));
            $this->assertSame('AAAA', file_get_contents($salinan . '/lampiran-nota/2026/a.pdf'));
        } finally {
            $this->hapusPohon($akar);
        }
    }

    public function test_salin_lampiran_tanpa_folder_sumber_tidak_gagal(): void
    {
        $this->assertSame(0, Pencadangan::salinLampiran('/folder/yang/tidak/ada', sys_get_temp_dir() . '/simba-tak-dipakai'));
    }

    public function test_rotasi_cadangan_tidak_menyentuh_folder_lampiran(): void
    {
        $akar = sys_get_temp_dir() . '/simba-uji-rotasi-' . bin2hex(random_bytes(4));
        mkdir($akar . '/lampiran-nota/2026', 0775, true);
        file_put_contents($akar . '/lampiran-nota/2026/a.pdf', 'AAAA');
        foreach (range(1, 5) as $i) {
            file_put_contents($akar . "/simba-2020010{$i}-000000.sql.gz", 'x');
        }
        try {
            $layanan = new Pencadangan(['host' => '127.0.0.1', 'port' => 3306, 'database' => 'simba', 'username' => 'root', 'password' => ''], $akar, null, 'mysqldump', 'mysql', 30);
            $dihapus = $layanan->bersihkan($akar, new DateTimeImmutable('2026-12-08'));

            $this->assertCount(2, $dihapus, 'lima cadangan tua: tiga terbaru selalu disisakan');
            $this->assertFileExists($akar . '/lampiran-nota/2026/a.pdf');
        } finally {
            $this->hapusPohon($akar);
        }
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
