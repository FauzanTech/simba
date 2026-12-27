<?php

namespace Tests\Unit;

use App\Support\NamaMirip;
use PHPUnit\Framework\TestCase;

class NamaMiripTest extends TestCase
{
    /** @return array<int, array{id: int, nama: string, kode: string, aktif: bool}> */
    private function daftar(string ...$nama): array
    {
        $d = [];
        foreach ($nama as $i => $n) {
            $d[] = ['id' => $i + 1, 'nama' => $n, 'kode' => sprintf('10103010010%05d', $i + 1), 'aktif' => true];
        }

        return $d;
    }

    private function nama(array $hasil): array
    {
        return array_column($hasil, 'nama');
    }

    public function test_beda_spasi_tanda_baca_dan_huruf_besar_dianggap_sama(): void
    {
        $d = $this->daftar('Kertas HVS A4 70 gr', 'Pensil 2B', 'Spidol Papan Tulis');

        $this->assertSame(['Pensil 2B'], $this->nama(NamaMirip::cari('PENSIL-2 B', $d)));
        $this->assertSame(['Kertas HVS A4 70 gr'], $this->nama(NamaMirip::cari('Kertas HVS A4 70gr.', $d)));
        $h = NamaMirip::cari('pensil 2b', $d);
        $this->assertSame(1.0, $h[0]['skor']);
        $this->assertStringContainsString('spasi, tanda baca', $h[0]['alasan']);
    }

    public function test_salah_ketik_pada_nama_cukup_panjang_ditandai(): void
    {
        $d = $this->daftar('Spidol Permanen Hitam', 'Kertas HVS A4 70 gr');

        $this->assertSame(['Spidol Permanen Hitam'], $this->nama(NamaMirip::cari('Spidol Permanent Hitam', $d)));
        $this->assertSame(['Spidol Permanen Hitam'], $this->nama(NamaMirip::cari('Spidol Pemanen Hitam', $d)), 'huruf hilang');
        $this->assertStringContainsString('salah ketik', NamaMirip::cari('Spidol Permanent Hitam', $d)[0]['alasan']);
    }

    public function test_varian_yang_hanya_beda_angka_tidak_dianggap_mirip(): void
    {
        $d = $this->daftar('Kertas HVS A4 70 gr', 'Buku Tulis Sidu 38 Lembar');

        $this->assertSame([], NamaMirip::cari('Kertas HVS A4 80 gr', $d));
        $this->assertSame([], NamaMirip::cari('Buku Tulis Sidu 58 Lembar', $d));
    }

    public function test_nama_pendek_tidak_diperiksa_salah_ketiknya_tetapi_kesamaan_tetap(): void
    {
        $d = $this->daftar('Baterai AA', 'Lem Kertas');

        $this->assertSame([], NamaMirip::cari('Baterai AAA', $d), 'terlalu pendek untuk menilai salah ketik');
        $this->assertSame(['Baterai AA'], $this->nama(NamaMirip::cari('baterai  aa', $d)), 'kesamaan tanpa spasi tetap tertangkap');
    }

    public function test_nama_yang_berbeda_jauh_tidak_ditandai(): void
    {
        $d = $this->daftar('Kertas HVS A4 70 gr', 'Spidol Permanen Hitam', 'Map Folio Biru');

        $this->assertSame([], NamaMirip::cari('Tinta Printer Epson Hitam', $d));
        $this->assertSame([], NamaMirip::cari('', $d));
        $this->assertSame([], NamaMirip::cari(' -- ', $d), 'tanpa huruf atau angka');
    }

    public function test_barang_sendiri_dikecualikan_dan_hasil_diurutkan_dibatasi(): void
    {
        $d = $this->daftar('Pensil 2B', 'pensil2b', 'Pensil-2B', 'PENSIL 2 B', 'Penghapus');

        $this->assertSame(3, count(NamaMirip::cari('Pensil 2B', $d)), 'dibatasi tiga');
        $this->assertSame(4, count(NamaMirip::cari('Pensil 2B', $d, null, 10)));
        $h = NamaMirip::cari('Pensil 2B', $d, 1, 10);
        $this->assertNotContains(1, array_column($h, 'id'), 'barang yang sedang diubah tidak melawan dirinya sendiri');
    }

    public function test_yang_aktif_didahulukan_pada_skor_sama(): void
    {
        $d = [
            ['id' => 1, 'nama' => 'Pensil 2B', 'kode' => '1', 'aktif' => false],
            ['id' => 2, 'nama' => 'Pensil-2B', 'kode' => '2', 'aktif' => true],
        ];

        $this->assertSame([2, 1], array_column(NamaMirip::cari('pensil 2b', $d), 'id'));
    }

    public function test_kalimat_peringatan_memuat_nama_kode_status_dan_saran(): void
    {
        $this->assertNull(NamaMirip::kalimat([]));
        $k = NamaMirip::kalimat(NamaMirip::cari('Pensil 2B', [['id' => 1, 'nama' => 'Pensil-2B', 'kode' => '1010301001000001', 'aktif' => false]]));

        $this->assertStringContainsString('"Pensil-2B" (kode 1010301001000001, nonaktif;', $k);
        $this->assertStringContainsString('diaktifkan kembali', $k);
    }

    public function test_kemiripan_batas_nilai(): void
    {
        $this->assertSame(1.0, NamaMirip::kemiripan('abc', 'abc'));
        $this->assertSame(1.0, NamaMirip::kemiripan('', ''));
        $this->assertEqualsWithDelta(0.0, NamaMirip::kemiripan('abc', 'xyz'), 0.0001);
        $this->assertEqualsWithDelta(0.9, NamaMirip::kemiripan('abcdefghij', 'abcdefghix'), 0.0001);
    }

    public function test_varian_baru_beda_angka_pada_keluarga_nama_yang_sama(): void
    {
        $d = $this->daftar('Kertas HVS A4 70 gr', 'Kertas HVS A4 80 gr', 'Buku Tulis Sidu 38 Lembar', 'Pensil 2B');

        $this->assertSame(['Kertas HVS A4 70 gr', 'Kertas HVS A4 80 gr'], $this->nama(NamaMirip::varian('Kertas HVS A4 75 gr', $d)));
        $this->assertSame(['Buku Tulis Sidu 38 Lembar'], $this->nama(NamaMirip::varian('Buku Tulis Sidu 58 Lembar', $d)));
        $this->assertSame([], $this->nama(NamaMirip::varian('Map Folio Biru', $d)), 'tanpa angka dan tanpa keluarga');
    }

    public function test_varian_tidak_mencakup_nama_sama_persis_diri_sendiri_atau_bagian_huruf_terlalu_pendek(): void
    {
        $d = $this->daftar('Kertas HVS A4 70 gr', 'Pensil 2B', 'Pensil 4B', 'Lem 3');

        $this->assertSame([], NamaMirip::varian('Kertas HVS A4 70gr', $d), 'sama persis ditangani cari(), bukan varian');
        $this->assertSame([], NamaMirip::varian('Kertas HVS A4 70 gr', $d, 1), 'dirinya sendiri dikecualikan');
        $this->assertSame([], NamaMirip::varian('Lem 5', $d), 'bagian huruf "lem" terlalu pendek untuk dianggap satu keluarga');
        $this->assertSame([], NamaMirip::varian('A4 80', $this->daftar('A4 70')), 'bagian huruf hanya "a"');
        $this->assertSame(['Pensil 2B', 'Pensil 4B'], $this->nama(NamaMirip::varian('Pensil 3B', $d)), 'bagian huruf "pensilb" cukup panjang');
    }

    public function test_kalimat_varian(): void
    {
        $d = $this->daftar('Kertas HVS A4 70 gr');
        $k = NamaMirip::kalimatVarian('Kertas HVS A4 80 gr', NamaMirip::varian('Kertas HVS A4 80 gr', $d));

        $this->assertStringContainsString('varian baru', (string) $k);
        $this->assertStringContainsString('"Kertas HVS A4 70 gr" (kode 1010301001000001, aktif)', (string) $k);
        $this->assertStringContainsString('persis seperti di SAKTI', (string) $k);
        $this->assertNull(NamaMirip::kalimatVarian('X', []));
    }
}
