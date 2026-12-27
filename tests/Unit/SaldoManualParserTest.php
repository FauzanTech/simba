<?php

namespace Tests\Unit;

use App\Services\SaldoManualParser;
use PHPUnit\Framework\TestCase;

class SaldoManualParserTest extends TestCase
{
    /** @return array<int, array{id: int, kode: string, nama: string, satuan: string, aktif: bool}> */
    private function barang(): array
    {
        return [
            ['id' => 1, 'kode' => '1010301001000001', 'nama' => 'Pensil 2B', 'satuan' => 'Buah', 'aktif' => true],
            ['id' => 2, 'kode' => '1010301001000002', 'nama' => 'Kertas HVS A4 70 gr', 'satuan' => 'Rim', 'aktif' => true],
            ['id' => 3, 'kode' => 'TMP-000003', 'nama' => 'Spidol Papan Tulis', 'satuan' => 'Buah', 'aktif' => true],
            ['id' => 4, 'kode' => '1010301001000004', 'nama' => 'Spidol Papan Tulis', 'satuan' => 'Buah', 'aktif' => false],
            ['id' => 5, 'kode' => '1010301001000005', 'nama' => 'Map Lama', 'satuan' => 'Buah', 'aktif' => false],
        ];
    }

    private function baca(string $teks): array
    {
        return SaldoManualParser::baca($teks, $this->barang());
    }

    public function test_nama_dan_kode_dicocokkan_ke_master_dan_satuan_bawaan_dari_master(): void
    {
        $h = $this->baca("Pensil 2B ; 10 ; Buah\n1010301001000002;5");

        $this->assertSame([], $h['galat']);
        $this->assertSame(['1010301001000001', 'Pensil 2B', 'Buah', 10], [$h['baris'][0]['kode'], $h['baris'][0]['nama'], $h['baris'][0]['satuan'], $h['baris'][0]['saldo']]);
        $this->assertSame(['1010301001000002', 'Kertas HVS A4 70 gr', 'Rim', 5], [$h['baris'][1]['kode'], $h['baris'][1]['nama'], $h['baris'][1]['satuan'], $h['baris'][1]['saldo']], 'satuan dikosongkan: memakai satuan master');
        $this->assertNull($h['baris'][0]['galat']);
    }

    public function test_semua_pemisah_baris_baru_dan_spasi(): void
    {
        $h = $this->baca("Pensil 2B\t10\tBuah\r\n\r\n  kertas   hvs a4 70 GR | 1.250 | Rim \n\nPensil 2B-x;3;");
        // Tab dari Excel, CRLF, baris kosong, huruf besar/kecil, spasi ganda, titik ribuan, satuan kosong di ujung

        $this->assertSame(['Pensil 2B', 'Kertas HVS A4 70 gr', 'Pensil 2B-x'], array_column($h['baris'], 'nama'));
        $this->assertSame([10, 1250, 3], array_column($h['baris'], 'saldo'));
        $this->assertSame([1, 3, 5], array_column($h['baris'], 'baris_ke'), 'nomor baris sesuai teks asli untuk pesan galat');
    }

    public function test_nama_yang_tidak_ada_di_master_dibawa_apa_adanya(): void
    {
        $h = $this->baca('Barang Gaib ; 4 ; Pak');

        $this->assertSame([], $h['galat']);
        $this->assertSame(['Barang Gaib', 'Barang Gaib', 'Pak', 4], [$h['baris'][0]['kode'], $h['baris'][0]['nama'], $h['baris'][0]['satuan'], $h['baris'][0]['saldo']]);
        $h = $this->baca('Barang Gaib ; 4');
        $this->assertSame('-', $h['baris'][0]['satuan'], 'tanpa master dan tanpa satuan: tanda strip seperti UC');
    }

    public function test_nama_kembar_memilih_yang_aktif_dan_nonaktif_tunggal_tetap_dikenali(): void
    {
        $h = $this->baca("Spidol Papan Tulis ; 2\nMap Lama ; 1");

        $this->assertSame(['TMP-000003', '1010301001000005'], array_column($h['baris'], 'kode'), 'yang aktif didahulukan; satu-satunya yang nonaktif tetap boleh');
    }

    public function test_nama_ambigu_diminta_diganti_kode(): void
    {
        $b = $this->barang();
        $b[] = ['id' => 6, 'kode' => '1010301001000006', 'nama' => 'Spidol Papan Tulis', 'satuan' => 'Buah', 'aktif' => true];
        $h = SaldoManualParser::baca('Spidol Papan Tulis ; 2', $b);

        $this->assertSame([], $h['baris']);
        $this->assertStringContainsString('lebih dari satu barang', $h['galat'][0]);
        $this->assertStringContainsString('Baris 1', $h['galat'][0]);
    }

    public function test_galat_per_baris_dengan_nomor_baris(): void
    {
        $h = $this->baca(implode("\n", [
            'Pensil 2B',                      // 1: tidak ada saldo
            'Pensil 2B ; abc',                // 2: bukan angka
            'Pensil 2B ; -3',                 // 3: negatif
            'Pensil 2B ; 1,5',                // 4: desimal
            'Pensil 2B ; 3000000000',         // 5: terlalu besar
            'Pensil 2B ; 1 ; Buah ; lebih',   // 6: kolom berlebih
            ' ; 5',                           // 7: nama kosong
            'Pensil 2B ;',                    // 8: saldo kosong
            '1010301001000002 ; 5',           // 9: sah
        ]));

        $this->assertCount(1, $h['baris']);
        $this->assertSame(9, $h['baris'][0]['baris_ke']);
        $this->assertCount(8, $h['galat']);
        foreach ($h['galat'] as $i => $pesan) {
            $this->assertStringStartsWith('Baris ' . ($i + 1) . ':', $pesan);
        }
        $this->assertStringContainsString('negatif', $h['galat'][2]);
        $this->assertStringContainsString('bukan bilangan bulat', $h['galat'][3]);
        $this->assertStringContainsString('terlalu besar', $h['galat'][4]);
        $this->assertStringContainsString('terlalu banyak kolom', $h['galat'][5]);
    }

    public function test_barang_yang_sama_tidak_boleh_ditulis_dua_kali(): void
    {
        $h = $this->baca("Pensil 2B ; 10\n1010301001000001 ; 11\nBarang Gaib ; 1\nbarang   gaib ; 2");

        $this->assertCount(2, $h['baris']);
        $this->assertSame(['Baris 2: "1010301001000001" sudah ditulis di baris 1.', 'Baris 4: "barang   gaib" sudah ditulis di baris 3.'], $h['galat']);
    }

    public function test_ribuan_dan_nol_diterima(): void
    {
        $h = $this->baca("Pensil 2B ; 0\nKertas HVS A4 70 gr ; 1.000.000");

        $this->assertSame([0, 1000000], array_column($h['baris'], 'saldo'));
    }

    public function test_batas_jumlah_baris(): void
    {
        $teks = implode("\n", array_map(fn ($i) => "Barang {$i} ; 1", range(1, SaldoManualParser::MAKS_BARIS + 5)));
        $h = $this->baca($teks);

        $this->assertCount(SaldoManualParser::MAKS_BARIS, $h['baris']);
        $this->assertStringContainsString('Terlalu banyak baris', end($h['galat']));
    }
}
