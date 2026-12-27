<?php

namespace Tests\Unit;

use App\Services\CsvReader;
use App\Services\UcParser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CsvReaderTest extends TestCase
{
    private function berkas(string $isi): string
    {
        $p = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($p, $isi);

        return $p;
    }

    public function test_titik_koma_koma_dan_tab_dikenali(): void
    {
        $data = [['Kode Barang', 'Nama Barang', 'Satuan', 'Saldo'], ['1010301001000001', 'Pensil 2B', 'Buah', '10']];
        foreach ([';', ',', "\t"] as $pemisah) {
            $isi = implode("\r\n", array_map(fn ($b) => implode($pemisah, $b), $data));
            $baris = CsvReader::bacaBaris($this->berkas($isi));
            $this->assertSame($data[1], $baris[2], "pemisah " . json_encode($pemisah));
        }
    }

    public function test_pemisah_dalam_tanda_kutip_dan_nama_berkoma(): void
    {
        $isi = "Kode Barang;Nama Barang;Satuan;Saldo\n1010301001000001;\"Pensil 2B, merk \"\"X\"\"\";Buah;10\n";
        $baris = CsvReader::bacaBaris($this->berkas($isi));

        $this->assertSame('Pensil 2B, merk "X"', $baris[2][1]);
    }

    public function test_bom_utf8_dibuang_dan_windows_1252_dikonversi(): void
    {
        $utf8 = "\xEF\xBB\xBFKode Barang;Nama Barang;Satuan;Saldo\n1010301001000001;Bambu\xC3\xA9;Buah;10";
        $this->assertSame('Kode Barang', CsvReader::bacaBaris($this->berkas($utf8))[1][0], 'BOM tidak boleh menempel di judul pertama');

        $ansi = "Kode Barang;Nama Barang;Satuan;Saldo\n1010301001000001;Bamb\xFA;Buah;10"; // \xFA = ú di Windows-1252
        $this->assertSame('Bambú', CsvReader::bacaBaris($this->berkas($ansi))[2][1]);
    }

    public function test_baris_kosong_dihitung_agar_nomor_baris_cocok_dengan_excel(): void
    {
        $baris = CsvReader::bacaBaris($this->berkas("a;b;c;d\n\n\n1;2;3;4\n"));

        $this->assertSame([1, 4], array_keys($baris));
    }

    public function test_berkas_biner_ditolak(): void
    {
        $this->expectException(RuntimeException::class);
        CsvReader::bacaBaris($this->berkas("abc\0def"));
    }

    public function test_uc_parser_membaca_csv_sama_dengan_xlsx_dan_menandai_kode_rusak(): void
    {
        $isi = implode("\n", [
            'Kode Barang;Nama Barang;Satuan;Saldo',
            '1010301001000001;Pensil 2B;Buah;10',
            '1010301001000002;Kertas HVS;Rim;0',
            '1,01031E+15;Kode Rusak Excel;Buah;3',
            '1010301001000003;Saldo Salah;Buah;1,5',
            '1010301001000001;Kode Ganda;Buah;2',
        ]);
        $h = UcParser::baca($this->berkas($isi), 'UC.csv');

        $this->assertSame(5, count($h['baris']));
        $this->assertSame(['1010301001000001', 'Pensil 2B', 'Buah', 10, null], [$h['baris'][0]['kode'], $h['baris'][0]['nama'], $h['baris'][0]['satuan'], $h['baris'][0]['saldo'], $h['baris'][0]['galat']]);
        $this->assertSame(0, $h['baris'][1]['saldo']);
        $this->assertStringContainsString('kolom kode tersimpan sebagai Angka', $h['baris'][2]['galat']);
        $this->assertStringContainsString('bukan bilangan bulat', $h['baris'][3]['galat']);
        $this->assertStringContainsString('Kode barang ganda', $h['baris'][4]['galat']);
        $this->assertSame([2, 3, 4, 5, 6], array_column($h['baris'], 'baris_ke'), 'nomor baris = nomor baris di Excel');
    }

    public function test_csv_tanpa_judul_yang_dikenali_ditolak_dan_ekstensi_tak_sepadan_dijelaskan(): void
    {
        try {
            UcParser::baca($this->berkas("a;b\n1;2"), 'x.csv');
            $this->fail('seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('baris judul', $e->getMessage());
        }
        try {
            UcParser::baca($this->berkas('bukan zip'), 'rusak.xlsx');
            $this->fail('seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('bukan .xlsx yang sebenarnya', $e->getMessage());
        }
        try {
            UcParser::baca($this->berkas("PK\x03\x04isi"), 'menyamar.csv');
            $this->fail('seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('isinya berkas Excel', $e->getMessage());
        }
    }
}
