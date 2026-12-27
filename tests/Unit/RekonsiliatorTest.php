<?php

namespace Tests\Unit;

use App\Services\Rekonsiliator;
use PHPUnit\Framework\TestCase;

class RekonsiliatorTest extends TestCase
{
    private function b(int $id, string $kode, string $nama, string $satuan = 'Buah', bool $sementara = false, array $konversi = []): array
    {
        return ['id' => $id, 'kode' => $kode, 'nama' => $nama, 'satuan' => $satuan, 'sementara' => $sementara, 'konversi' => $konversi];
    }

    private function u(string $kode, string $nama, string $satuan, int $saldo, ?string $galat = null): array
    {
        return ['baris_ke' => 1, 'kode' => $kode, 'nama' => $nama, 'satuan' => $satuan, 'saldo' => $saldo, 'galat' => $galat];
    }

    /** @return array<string, array<string, mixed>> status => baris, dikunci menurut kode */
    private function perKode(array $hasil): array
    {
        $out = [];
        foreach ($hasil['baris'] as $r) {
            $out[$r['kode']] = $r;
        }

        return $out;
    }

    public function test_daftar_sebagian_tidak_melaporkan_hanya_simba(): void
    {
        $barang = [$this->b(1, '1010301001000001', 'Pensil 2B'), $this->b(2, '1010301001000002', 'Spidol'), $this->b(3, '1010301001000003', 'Map')];
        $uc = [$this->u('1010301001000001', 'Pensil 2B', 'Buah', 10)];
        $stok = [1 => 10, 2 => 5, 3 => 4];

        $lengkap = Rekonsiliator::bandingkan($uc, $barang, $stok);
        $this->assertSame(2, $lengkap['ringkas']['hanya_simba'], 'daftar lengkap: yang tidak disebut dianggap 0 di SAKTI');

        $sebagian = Rekonsiliator::bandingkan($uc, $barang, $stok, false);
        $this->assertSame(0, $sebagian['ringkas']['hanya_simba']);
        $this->assertSame(1, $sebagian['ringkas']['cocok']);
        $this->assertCount(1, $sebagian['baris'], 'hanya barang yang disebut yang dibandingkan');
    }

    public function test_cocok_selisih_dan_nol(): void
    {
        $barang = [$this->b(1, '1010301001000001', 'Pensil 2B'), $this->b(2, '1010301001000002', 'Spidol'), $this->b(3, '1010301001000003', 'Lama')];
        $uc = [
            $this->u('1010301001000001', 'Pensil 2B', 'Buah', 10),
            $this->u('1010301001000002', 'Spidol', 'Buah', 5),
            $this->u('1010301001000003', 'Lama', 'Buah', 0),
        ];
        $h = Rekonsiliator::bandingkan($uc, $barang, [1 => 10, 2 => 3]);
        $r = $this->perKode($h);

        $this->assertSame('cocok', $r['1010301001000001']['status']);
        $this->assertSame('selisih', $r['1010301001000002']['status']);
        $this->assertSame(-2, $r['1010301001000002']['selisih'], 'selisih = SIMBA - SAKTI');
        $this->assertArrayNotHasKey('1010301001000003', $r, 'saldo nol di kedua sisi tidak ditampilkan');
        $this->assertSame(1, $h['ringkas']['nol']);
        $this->assertSame('selisih', $h['baris'][0]['status'], 'yang perlu ditindaklanjuti tampil lebih dulu');
    }

    public function test_satuan_sakti_dikonversi_lewat_satuan_pembelian(): void
    {
        $barang = [$this->b(1, '1010301001000001', 'Pensil 2B', 'Buah', false, ['lusin' => 12])];
        $h = Rekonsiliator::bandingkan([$this->u('1010301001000001', 'pensil 2B', 'Lusin', 6)], $barang, [1 => 72]);
        $r = $this->perKode($h)['1010301001000001'];

        $this->assertSame('cocok', $r['status']);
        $this->assertSame(72, $r['saldo_sakti_konversi']);
        $this->assertSame(0, $r['selisih']);
    }

    public function test_satuan_berbeda_tanpa_konversi_ditandai_bukan_dihitung_selisih(): void
    {
        $barang = [$this->b(1, '1010301001000001', 'Kertas', 'Rim')];
        $h = Rekonsiliator::bandingkan([$this->u('1010301001000001', 'Kertas', 'Dos', 3)], $barang, [1 => 15]);
        $r = $this->perKode($h)['1010301001000001'];

        $this->assertSame('satuan_beda', $r['status']);
        $this->assertNull($r['selisih']);
    }

    public function test_hanya_di_sakti_dan_hanya_di_simba(): void
    {
        $barang = [$this->b(1, '1010301001000001', 'Ada di SIMBA saja'), $this->b(2, '1010301001000002', 'Habis')];
        $uc = [$this->u('1010301001000009', 'Ada di SAKTI saja', 'Buah', 4), $this->u('1010301001000010', 'Nol di SAKTI', 'Buah', 0)];
        $h = Rekonsiliator::bandingkan($uc, $barang, [1 => 7, 2 => 0]);
        $r = $this->perKode($h);

        $this->assertSame('hanya_sakti', $r['1010301001000009']['status']);
        $this->assertSame('hanya_simba', $r['1010301001000001']['status']);
        $this->assertSame(7, $r['1010301001000001']['selisih']);
        $this->assertSame(1, $h['ringkas']['nol'], 'baris UC bersaldo 0 yang tidak ada di master dihitung nol');
        $this->assertArrayNotHasKey('1010301001000002', $r);
    }

    public function test_barang_berkode_sementara_dicocokkan_lewat_nama(): void
    {
        $barang = [$this->b(1, 'TMP-AB12CD34', 'VPKRT27-BL', 'Set', true)];
        $h = Rekonsiliator::bandingkan([$this->u('1010399999009999', 'vpkrt27-bl', 'Set', 1050)], $barang, [1 => 1050]);

        $this->assertSame(1, count($h['baris']));
        $this->assertSame('cocok', $h['baris'][0]['status']);
        $this->assertStringContainsString('TMP-AB12CD34', (string) $h['baris'][0]['catatan']);
        $this->assertSame(0, $h['ringkas']['hanya_simba'], 'barang sementara yang sudah cocok tidak boleh muncul lagi sebagai hanya di SIMBA');
    }

    public function test_baris_uc_galat_dilewati_dan_dihitung(): void
    {
        $h = Rekonsiliator::bandingkan([$this->u('1010301001000001', 'X', 'Buah', 0, 'Saldo rusak')], [], []);

        $this->assertSame(1, $h['ringkas']['galat_uc']);
        $this->assertSame([], $h['baris']);
    }
}
