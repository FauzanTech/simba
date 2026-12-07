<?php

namespace Tests\Support;

use ZipArchive;

/** Membuat berkas XLSX mini berformat Bahan Opname (UC) untuk tes. */
trait MembuatXlsxUc
{
    /**
     * @param  array<int, array{0: string, 1: string, 2: string, 3: int}>  $barang  [kode, nama, satuan, saldo]
     * @return string isi berkas XLSX
     */
    protected function isiXlsxUc(array $barang, string $tanggalCetak = ''): string
    {
        $baris = [
            1 => ['A' => "KODE UAKPB : 054.01.1900.428836.000.KD\nUAKPB : BPS UJI"],
            2 => ['G' => $tanggalCetak !== '' ? $tanggalCetak . ' 08.00.00' : 'tanpa tanggal'],
            3 => ['A' => 'No.', 'B' => 'Kode Barang', 'C' => 'Nama Barang', 'E' => 'Satuan', 'F' => 'Saldo di Sistem'],
        ];
        $n = 3;
        foreach ($barang as $i => [$kode, $nama, $satuan, $saldo]) {
            $baris[++$n] = ['A' => $i + 1, 'B' => $kode, 'C' => $nama, 'E' => $satuan, 'F' => $saldo];
        }

        $path = tempnam(sys_get_temp_dir(), 'uc') . '.xlsx';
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

        $isi = (string) file_get_contents($path);
        unlink($path);

        return $isi;
    }
}
