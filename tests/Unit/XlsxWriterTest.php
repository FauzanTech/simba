<?php

namespace Tests\Unit;

use App\Services\XlsxReader;
use App\Services\XlsxWriter;
use PHPUnit\Framework\TestCase;

class XlsxWriterTest extends TestCase
{
    private function laporan(): array
    {
        return [
            'judul' => 'Laporan Uji',
            'subjudul' => 'Periode uji',
            'orientasi' => 'landscape',
            'kolom' => [
                ['kunci' => 'no', 'label' => 'No', 'format' => 'angka', 'rata' => 'tengah'],
                ['kunci' => 'nama', 'label' => 'Nama barang', 'format' => 'teks', 'rata' => 'kiri'],
                ['kunci' => 'jumlah', 'label' => 'Jumlah', 'format' => 'angka', 'rata' => 'kanan'],
                ['kunci' => 'nilai', 'label' => 'Nilai (Rp)', 'format' => 'rupiah', 'rata' => 'kanan'],
            ],
            'baris' => [
                ['no' => 1, 'nama' => 'Pensil <2B> & "uji"', 'jumlah' => 1050, 'nilai' => 5040000],
                ['no' => 2, 'nama' => '  spasi tepi  ', 'jumlah' => 0, 'nilai' => 600.5],
                ['no' => 3, 'nama' => "kontrol\x01char", 'jumlah' => '', 'nilai' => null],
            ],
            'total' => ['nama' => 'Total', 'jumlah' => 1050, 'nilai' => 5040600.5],
            'catatan' => 'Dicetak dari SIMBA',
        ];
    }

    public function test_hasil_tulis_dapat_dibaca_kembali(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tes') . '.xlsx';
        file_put_contents($path, XlsxWriter::buat($this->laporan()));
        $baris = XlsxReader::bacaSheetPertama($path);
        unlink($path);

        $this->assertSame('Laporan Uji', $baris[1][0]);
        $this->assertSame('Nama barang', $baris[4][1], 'header di baris 4: judul, subjudul, baris kosong, lalu header');
        $this->assertSame('Pensil <2B> & "uji"', $baris[5][1], 'karakter khusus XML harus lolos');
        $this->assertSame('1050', $baris[5][2]);
        $this->assertSame('5040000', $baris[5][3]);
        $this->assertSame('  spasi tepi  ', $baris[6][1], 'spasi di tepi dipertahankan');
        $this->assertSame('600.5', $baris[6][3]);
        $this->assertSame('kontrolchar', $baris[7][1], 'karakter kontrol yang tidak sah di XML dibuang');
        $this->assertSame('Total', $baris[8][1]);
        $this->assertSame('5040600.5', $baris[8][3]);
    }

    public function test_berkas_berawalan_zip(): void
    {
        $this->assertSame('PK', substr(XlsxWriter::buat($this->laporan()), 0, 2));
    }
}
