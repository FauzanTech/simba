<?php

namespace App\Services;

use App\Support\Angka;
use App\Support\Tanggal;
use App\Support\Terbilang;

/**
 * Menyusun data untuk view bst.dokumen (Berita Acara Serah Terima).
 * Hanya memakai properti objek (tanpa query) agar bisa diuji tanpa database.
 */
class BstBuilder
{
    /**
     * @param  object  $masuk  baris barang_masuk beserta relasi rinci
     * @param  array<string, string>  $teks  config('simba.bst_teks')
     * @return array<string, mixed>
     */
    public static function bangun(object $masuk, array $teks): array
    {
        $tgl = $masuk->tanggal;
        $ganti = [
            '{hari}' => Tanggal::hari($tgl),
            '{tanggal_kata}' => Terbilang::kata((int) $tgl->format('j')),
            '{bulan}' => Tanggal::bulan($tgl),
            '{tahun_kata}' => Terbilang::kata((int) $tgl->format('Y')),
        ];

        $baris = [];
        $i = 0;
        foreach ($masuk->rinci as $r) {
            $i++;
            $ket = [];
            if ((int) $r->faktor > 1) {
                // Operator SAKTI menginput dalam satuan terkecil, jadi hasil konversinya ikut tercetak.
                $ket[] = '= ' . Angka::ribuan($r->jumlah_terkecil) . ' ' . $r->satuan_terkecil;
            }
            if (($r->keterangan ?? '') !== '') {
                $ket[] = (string) $r->keterangan;
            }
            $baris[] = [
                'no' => $i,
                'deskripsi' => (string) $r->nama_barang,
                'qty' => Angka::ribuan($r->jumlah),
                'satuan' => (string) $r->satuan,
                'jumlah' => Angka::rupiah($r->nilai),
                'keterangan' => implode('; ', $ket),
            ];
        }

        $ambil = static fn (string $kunci, string $bawaan = ''): string => strtr($teks[$kunci] ?? $bawaan, $ganti);

        return [
            'nomor' => (string) $masuk->nomor,
            'judul' => $ambil('judul', 'BERITA ACARA SERAH TERIMA'),
            'pembuka' => $ambil('pembuka'),
            'sebutan1' => $ambil('sebutan1'),
            'sebutan2' => $ambil('sebutan2'),
            'penyerahan' => $ambil('penyerahan'),
            'penutup' => $ambil('penutup'),
            'pihak1_nama' => (string) $masuk->penyedia_nama,
            'pihak1_jabatan' => (string) ($masuk->pihak1_jabatan ?? ''),
            'pihak2_nama' => (string) ($masuk->pihak2_nama ?? ''),
            'pihak2_alamat' => (string) ($masuk->pihak2_alamat ?? ''),
            'pihak2_jabatan' => (string) ($masuk->pihak2_jabatan ?? ''),
            'baris' => $baris,
            'ttd1' => $ambil('ttd1', 'Pihak Pertama'),
            'ttd2' => $ambil('ttd2', 'Pihak Kedua'),
            'ttd2_sub' => $ambil('ttd2_sub', 'Penerima Barang'),
            'dibatalkan' => ($masuk->status ?? '') === 'dibatalkan',
        ];
    }
}
