<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Penulis XLSX sederhana tanpa pustaka luar (butuh ekstensi zip): satu sheet berisi judul, header beku,
 * angka bertipe angka (bisa dijumlah di Excel), dan baris total. Dipakai semua laporan.
 *
 * Bentuk $l: ['judul' => string, 'subjudul' => string, 'kolom' => [['kunci','label','format'(teks|angka|rupiah),'rata'(kiri|tengah|kanan)]],
 *             'baris' => [[kunci => nilai]], 'total' => [kunci => nilai]|null, 'catatan' => string|null, 'orientasi' => portrait|landscape]
 */
final class XlsxWriter
{
    // Indeks gaya (lihat styles.xml di bawah)
    private const S_BOLD = 1;
    private const S_HEADER = 2;
    private const S_KIRI = 3;
    private const S_INT = 4;
    private const S_DES = 5;
    private const S_TENGAH = 6;
    private const S_KANAN = 7;
    private const S_TOT_TEKS = 8;
    private const S_TOT_INT = 9;
    private const S_TOT_DES = 10;

    /** @param array<string, mixed> $l */
    public static function buat(array $l): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP "zip" belum aktif. Aktifkan extension=zip di php.ini lalu mulai ulang server.');
        }

        $kolom = $l['kolom'];
        $baris = $l['baris'];
        $total = $l['total'] ?? null;

        $xml = [];
        $r = 0;
        $lebar = [];
        foreach ($kolom as $i => $k) {
            $lebar[$i] = mb_strlen((string) $k['label']);
        }

        if (! empty($l['judul'])) {
            $r++;
            $xml[] = '<row r="' . $r . '">' . self::teks(0, $r, (string) $l['judul'], self::S_BOLD) . '</row>';
        }
        if (! empty($l['subjudul'])) {
            $r++;
            $xml[] = '<row r="' . $r . '">' . self::teks(0, $r, (string) $l['subjudul'], 0) . '</row>';
        }
        if ($r > 0) {
            $r++; // baris kosong pemisah
        }

        $r++;
        $barisHeader = $r;
        $sel = '';
        foreach ($kolom as $i => $k) {
            $sel .= self::teks($i, $r, (string) $k['label'], self::S_HEADER);
        }
        $xml[] = '<row r="' . $r . '" ht="22" customHeight="1">' . $sel . '</row>';

        foreach ($baris as $b) {
            $r++;
            $sel = '';
            foreach ($kolom as $i => $k) {
                $nilai = $b[$k['kunci']] ?? null;
                $sel .= self::sel($i, $r, $nilai, $k, false);
                $lebar[$i] = max($lebar[$i], mb_strlen(self::tampil($nilai, $k)));
            }
            $xml[] = '<row r="' . $r . '">' . $sel . '</row>';
        }

        if (is_array($total)) {
            $r++;
            $sel = '';
            foreach ($kolom as $i => $k) {
                $sel .= self::sel($i, $r, $total[$k['kunci']] ?? null, $k, true);
                $lebar[$i] = max($lebar[$i], mb_strlen(self::tampil($total[$k['kunci']] ?? null, $k)));
            }
            $xml[] = '<row r="' . $r . '">' . $sel . '</row>';
        }

        if (! empty($l['catatan'])) {
            $r += 2;
            $xml[] = '<row r="' . $r . '">' . self::teks(0, $r, (string) $l['catatan'], 0) . '</row>';
        }

        $cols = '';
        foreach ($lebar as $i => $w) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . min(60, max(6, $w + 2)) . '" customWidth="1"/>';
        }
        $landscape = ($l['orientasi'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $barisHeader . '" topLeftCell="A' . ($barisHeader + 1) . '" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft"/></sheetView></sheetViews>'
            . '<cols>' . $cols . '</cols>'
            . '<sheetData>' . implode('', $xml) . '</sheetData>'
            . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="' . $landscape . '" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';

        $berkas = tempnam(sys_get_temp_dir(), 'simba');
        if ($berkas === false) {
            throw new RuntimeException('Tidak bisa membuat berkas sementara untuk Excel.');
        }
        $zip = new ZipArchive();
        if ($zip->open($berkas, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($berkas);
            throw new RuntimeException('Tidak bisa menulis berkas Excel.');
        }
        $zip->addFromString('[Content_Types].xml', self::tipeKonten());
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Laporan" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', self::gaya());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        $isi = (string) file_get_contents($berkas);
        @unlink($berkas);

        return $isi;
    }

    /** @param array<string, string> $k */
    private static function sel(int $kol, int $baris, mixed $nilai, array $k, bool $total): string
    {
        $format = $k['format'] ?? 'teks';
        $rata = $k['rata'] ?? 'kiri';

        if (in_array($format, ['angka', 'rupiah'], true)) {
            if ($nilai === null || $nilai === '' || ! is_numeric($nilai)) {
                return self::kosong($kol, $baris, $total ? self::S_TOT_TEKS : self::S_KANAN);
            }
            $f = (float) $nilai;
            $desimal = abs($f - round($f)) >= 0.005;
            $gaya = $total ? ($desimal ? self::S_TOT_DES : self::S_TOT_INT) : ($desimal ? self::S_DES : self::S_INT);

            return '<c r="' . self::ref($kol, $baris) . '" s="' . $gaya . '"><v>' . ($desimal ? rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.') : (string) (int) round($f)) . '</v></c>';
        }

        $gaya = $total ? self::S_TOT_TEKS : match ($rata) {
            'tengah' => self::S_TENGAH,
            'kanan' => self::S_KANAN,
            default => self::S_KIRI,
        };
        if ($nilai === null || $nilai === '') {
            return self::kosong($kol, $baris, $gaya);
        }

        return self::teks($kol, $baris, (string) $nilai, $gaya);
    }

    private static function teks(int $kol, int $baris, string $isi, int $gaya): string
    {
        $isi = self::bersih($isi);
        $pertahankan = ($isi !== trim($isi)) ? ' xml:space="preserve"' : '';

        return '<c r="' . self::ref($kol, $baris) . '" s="' . $gaya . '" t="inlineStr"><is><t' . $pertahankan . '>'
            . htmlspecialchars($isi, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
    }

    private static function kosong(int $kol, int $baris, int $gaya): string
    {
        return '<c r="' . self::ref($kol, $baris) . '" s="' . $gaya . '"/>';
    }

    /** @param array<string, string> $k */
    private static function tampil(mixed $nilai, array $k): string
    {
        if ($nilai === null || $nilai === '') {
            return '';
        }
        if (in_array($k['format'] ?? 'teks', ['angka', 'rupiah'], true) && is_numeric($nilai)) {
            return number_format((float) $nilai, 0, ',', '.');
        }

        return (string) $nilai;
    }

    private static function ref(int $kol, int $baris): string
    {
        $huruf = '';
        $n = $kol + 1;
        while ($n > 0) {
            $sisa = ($n - 1) % 26;
            $huruf = chr(65 + $sisa) . $huruf;
            $n = intdiv($n - 1, 26);
        }

        return $huruf . $baris;
    }

    private static function bersih(string $s): string
    {
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s) ?? '';
    }

    private static function tipeKonten(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function gaya(): string
    {
        $tepi = '<border><left style="thin"><color auto="1"/></left><right style="thin"><color auto="1"/></right><top style="thin"><color auto="1"/></top><bottom style="thin"><color auto="1"/></bottom><diagonal/></border>';
        $xf = static fn (int $fmt, int $font, int $fill, int $border, ?string $rata, bool $bungkus = false): string => '<xf numFmtId="' . $fmt . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
            . ($font ? ' applyFont="1"' : '') . ($fill ? ' applyFill="1"' : '') . ($border ? ' applyBorder="1"' : '') . ($fmt ? ' applyNumberFormat="1"' : '')
            . ($rata !== null ? ' applyAlignment="1"><alignment horizontal="' . $rata . '" vertical="center"' . ($bungkus ? ' wrapText="1"' : '') . '/></xf>' : '/>');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFD9D9D9"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $tepi . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="11">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'          // 0 biasa
            . $xf(0, 1, 0, 0, null)                                                      // 1 tebal (judul)
            . $xf(0, 1, 2, 1, 'center', true)                                            // 2 header
            . $xf(0, 0, 0, 1, 'left')                                                    // 3 teks kiri
            . $xf(3, 0, 0, 1, 'right')                                                   // 4 angka bulat (#,##0)
            . $xf(4, 0, 0, 1, 'right')                                                   // 5 angka desimal (#,##0.00)
            . $xf(0, 0, 0, 1, 'center')                                                  // 6 teks tengah
            . $xf(0, 0, 0, 1, 'right')                                                   // 7 teks kanan
            . $xf(0, 1, 2, 1, 'left')                                                    // 8 total teks
            . $xf(3, 1, 2, 1, 'right')                                                   // 9 total bulat
            . $xf(4, 1, 2, 1, 'right')                                                   // 10 total desimal
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
