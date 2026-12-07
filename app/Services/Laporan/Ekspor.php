<?php

namespace App\Services\Laporan;

use App\Models\Pengaturan;
use App\Services\XlsxWriter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Mengirim laporan sebagai berkas Excel atau PDF. */
final class Ekspor
{
    /** @param array<string, mixed> $laporan */
    public static function excel(array $laporan, string $nama): Response
    {
        $isi = XlsxWriter::buat($laporan);

        return response($isi, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . self::nama($nama) . '.xlsx"',
            'Content-Length' => (string) strlen($isi),
        ]);
    }

    /** @param array<string, mixed> $laporan */
    public static function pdf(array $laporan, string $nama, bool $unduh): Response
    {
        $pdf = Pdf::loadView('laporan.pdf', [
            'l' => $laporan,
            'logo' => self::logo(),
            'pengaturan' => Pengaturan::semua(),
        ])->setPaper('a4', ($laporan['orientasi'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait');

        return $unduh ? $pdf->download(self::nama($nama) . '.pdf') : $pdf->stream(self::nama($nama) . '.pdf');
    }

    private static function nama(string $nama): string
    {
        return Str::slug($nama) ?: 'laporan';
    }

    private static function logo(): ?string
    {
        $berkas = public_path('img/logo-bps.png');

        return is_file($berkas) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($berkas)) : null;
    }
}
