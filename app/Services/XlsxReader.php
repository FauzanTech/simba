<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Pembaca XLSX minimal tanpa pustaka luar (hanya butuh ekstensi zip dan simplexml).
 * Mengembalikan sheet pertama sebagai [nomorBarisExcel => [indeksKolom0 => nilai|null]].
 */
final class XlsxReader
{
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @return array<int, array<int, string|null>> */
    public static function bacaSheetPertama(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP "zip" belum aktif. Aktifkan extension=zip di php.ini lalu mulai ulang server.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Berkas bukan XLSX yang valid (tidak bisa dibuka sebagai zip).');
        }
        try {
            $shared = self::sharedStrings($zip);
            $xml = $zip->getFromName(self::pathSheetPertama($zip));
            if ($xml === false) {
                throw new RuntimeException('Sheet pertama tidak ditemukan di dalam berkas XLSX.');
            }

            return self::parseSheet($xml, $shared);
        } finally {
            $zip->close();
        }
    }

    /** @return string[] */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }
        $out = [];
        foreach (self::muat($xml)->xpath('//*[local-name()="si"]') ?: [] as $si) {
            $teks = '';
            $bagian = $si->xpath('./*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]') ?: [];
            foreach ($bagian as $t) {
                $teks .= (string) $t;
            }
            $out[] = $teks;
        }

        return $out;
    }

    private static function pathSheetPertama(ZipArchive $zip): string
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb !== false && $rels !== false) {
            $sheets = self::muat($wb)->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]') ?: [];
            if ($sheets !== []) {
                $rid = (string) ($sheets[0]->attributes(self::NS_REL)['id'] ?? '');
                foreach (self::muat($rels)->xpath('//*[local-name()="Relationship"]') ?: [] as $rel) {
                    if ($rid !== '' && (string) $rel['Id'] === $rid) {
                        $target = ltrim((string) $rel['Target'], '/');

                        return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @param  string[]  $shared
     * @return array<int, array<int, string|null>>
     */
    private static function parseSheet(string $xml, array $shared): array
    {
        $rows = [];
        $urut = 0;
        foreach (self::muat($xml)->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [] as $row) {
            $urut++;
            $nomor = (int) $row['r'] ?: $urut;
            $sel = [];
            foreach ($row->xpath('./*[local-name()="c"]') ?: [] as $c) {
                $kol = self::indeksKolom((string) $c['r']);
                if ($kol === null) {
                    $kol = $sel === [] ? 0 : max(array_keys($sel)) + 1;
                }
                $tipe = (string) $c['t'];
                $nilai = null;
                if ($tipe === 'inlineStr') {
                    $nilai = '';
                    foreach ($c->xpath('./*[local-name()="is"]//*[local-name()="t"]') ?: [] as $t) {
                        $nilai .= (string) $t;
                    }
                } else {
                    $v = $c->xpath('./*[local-name()="v"]') ?: [];
                    if ($v !== []) {
                        $mentah = (string) $v[0];
                        $nilai = match ($tipe) {
                            's' => $shared[(int) $mentah] ?? null,
                            'b' => $mentah === '1' ? 'TRUE' : 'FALSE',
                            default => $mentah,
                        };
                    }
                }
                $sel[$kol] = $nilai;
            }
            $rows[$nomor] = $sel;
        }

        return $rows;
    }

    /** "B4" => 1, "AA10" => 26 */
    private static function indeksKolom(string $ref): ?int
    {
        if (! preg_match('/^([A-Za-z]+)/', $ref, $m)) {
            return null;
        }
        $n = 0;
        foreach (str_split(strtoupper($m[1])) as $huruf) {
            $n = $n * 26 + (ord($huruf) - 64);
        }

        return $n - 1;
    }

    private static function muat(string $xml): SimpleXMLElement
    {
        $sebelumnya = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($sebelumnya);
        if ($doc === false) {
            throw new RuntimeException('Isi berkas XLSX rusak dan tidak bisa dibaca.');
        }

        return $doc;
    }
}
