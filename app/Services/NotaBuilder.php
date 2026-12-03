<?php

namespace App\Services;

use App\Support\Tanggal;

/**
 * Menyusun data untuk view nota.dokumen (formulir "Nota Pengambilan Barang").
 * Sengaja hanya memakai properti objek (tanpa query) agar bisa diuji tanpa database.
 */
class NotaBuilder
{
    /**
     * @param  object  $keluar  baris barang_keluar beserta relasi rinci
     * @param  array<string, string>  $pengaturan  hasil Pengaturan::semua()
     * @return array<string, mixed>
     */
    public static function bangun(object $keluar, array $pengaturan, ?string $logo, int $maksBaris = 15): array
    {
        $baris = [];
        $i = 0;
        foreach ($keluar->rinci as $r) {
            $i++;
            $baris[] = [
                'no' => $i,
                'nama' => (string) $r->nama_barang,
                'jumlah' => (string) $r->jumlah,
                'satuan' => (string) $r->satuan,
                'keterangan' => (string) ($r->keterangan ?? ''),
            ];
        }
        // Formulir kertas selalu berisi 15 baris bernomor; baris sisa dibiarkan kosong.
        while ($i < $maksBaris) {
            $i++;
            $baris[] = ['no' => $i, 'nama' => '', 'jumlah' => '', 'satuan' => '', 'keterangan' => ''];
        }

        return [
            'nomor' => (string) $keluar->nomor,
            'kop1' => $pengaturan['instansi_baris1'] ?? '',
            'kop2' => $pengaturan['instansi_baris2'] ?? '',
            'logo' => $logo,
            'unit_kerja' => (string) ($keluar->unit_kerja ?? ''),
            'permintaan' => (string) ($keluar->permintaan ?? ''),
            'baris' => $baris,
            'kota' => $pengaturan['kota_ttd'] ?? '',
            'tanggal' => Tanggal::indo($keluar->tanggal),
            'admin_nama' => (string) (($keluar->admin_nama ?? '') !== '' ? $keluar->admin_nama : ($pengaturan['admin_gudang_nama'] ?? '')),
            'admin_nip' => (string) (($keluar->admin_nip ?? '') !== '' ? $keluar->admin_nip : ($pengaturan['admin_gudang_nip'] ?? '')),
            'penerima_nama' => (string) ($keluar->penerima_nama ?? ''),
            'penerima_nip' => (string) ($keluar->penerima_nip ?? ''),
            'tampilkan_nomor' => ($pengaturan['tampilkan_nomor_nota'] ?? '1') === '1',
            'dibatalkan' => ($keluar->status ?? '') === 'dibatalkan',
        ];
    }
}
