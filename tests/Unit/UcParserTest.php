<?php

namespace Tests\Unit;

use App\Services\UcParser;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

/** Parser UC diuji dengan berkas XLSX mini yang dibuat saat tes berjalan (tanpa pustaka luar). */
class UcParserTest extends TestCase
{
    private array $berkas = [];

    protected function tearDown(): void
    {
        foreach ($this->berkas as $b) {
            @unlink($b);
        }
        parent::tearDown();
    }

    /** @param array<int, array<string, int|string>> $baris nomorBaris => [hurufKolom => nilai] */
    private function buatXlsx(array $baris): string
    {
        $path = tempnam(sys_get_temp_dir(), 'uc') . '.xlsx';
        $this->berkas[] = $path;
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Table 1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $rows = '';
        foreach ($baris as $r => $sel) {
            $rows .= '<row r="' . $r . '">';
            foreach ($sel as $huruf => $nilai) {
                $rows .= is_int($nilai)
                    ? '<c r="' . $huruf . $r . '"><v>' . $nilai . '</v></c>'
                    : '<c r="' . $huruf . $r . '" t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars($nilai, ENT_XML1) . '</t></is></c>';
            }
            $rows .= '</row>';
        }
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $rows . '</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    public function test_membaca_judul_meta_dan_baris_barang(): void
    {
        $path = $this->buatXlsx([
            1 => ['A' => "KODE UAKPB : 054.01.1900.428836.000.KD\nUAKPB : BPS PANGKEP"],
            2 => ['D' => 'Tanggal Cetak : Tanggal Opnam :', 'G' => '01/12/2026 08.06.17'],
            3 => ['A' => 'No.', 'B' => 'Kode Barang', 'C' => 'Nama Barang', 'E' => 'Satuan', 'F' => 'Saldo di Sistem'],
            4 => ['A' => 1, 'B' => '1010301001000002', 'C' => 'Pensil 2B', 'E' => 'Buah', 'F' => 5],
            5 => ['A' => '2', 'B' => '1010301001000003', 'C' => '  Spidol  ', 'E' => '', 'F' => '0'],
            6 => ['A' => '3', 'B' => '1010301001000004', 'C' => 'Salah', 'E' => 'Buah', 'F' => 'abc'],
            7 => ['A' => '4', 'B' => '1010301001000002', 'C' => 'Pensil 2B kembar', 'E' => 'Buah', 'F' => '1'],
            8 => ['A' => 'Halaman 2 dari 3'],
        ]);

        $hasil = UcParser::baca($path);

        $this->assertSame('054.01.1900.428836.000.KD', $hasil['meta']['kode_uakpb']);
        $this->assertSame('BPS PANGKEP', $hasil['meta']['uakpb']);
        $this->assertSame('2026-12-01', $hasil['meta']['tanggal_cetak']);

        $b = $hasil['baris'];
        $this->assertCount(4, $b, 'baris non-barang (judul halaman) harus dilewati');
        $this->assertSame(5, $b[0]['saldo']);
        $this->assertNull($b[0]['galat']);
        $this->assertSame('Spidol', $b[1]['nama']);
        $this->assertSame('-', $b[1]['satuan'], 'satuan kosong diisi tanda strip seperti di SAKTI');
        $this->assertSame(0, $b[1]['saldo']);
        $this->assertStringContainsString('bilangan bulat', (string) $b[2]['galat']);
        $this->assertStringContainsString('ganda', (string) $b[3]['galat']);
    }

    public function test_berkas_tanpa_baris_judul_ditolak(): void
    {
        $path = $this->buatXlsx([1 => ['A' => 'bukan', 'B' => 'uc']]);
        $this->expectException(RuntimeException::class);
        UcParser::baca($path);
    }
}
