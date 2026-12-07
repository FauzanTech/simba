<?php

namespace App\Console\Commands;

use App\Services\AuditService;
use App\Services\Pencadangan;
use Illuminate\Console\Command;
use Throwable;

class UjiPemulihan extends Command
{
    protected $signature = 'simba:uji-pemulihan {--berkas= : Nama berkas cadangan (bawaan: yang terbaru)}';

    protected $description = 'Pulihkan cadangan ke database sementara, periksa isinya, lalu hapus database sementara itu.';

    public function handle(): int
    {
        try {
            $layanan = Pencadangan::dariKonfigurasi();
            $nama = (string) $this->option('berkas');
            if ($nama === '') {
                $daftar = $layanan->daftar();
                if ($daftar === []) {
                    $this->error('Belum ada cadangan. Jalankan simba:cadangkan dulu.');

                    return self::FAILURE;
                }
                $nama = $daftar[0]['nama'];
            }
            if (preg_match(Pencadangan::POLA_BERKAS, $nama) !== 1) {
                $this->error('Nama berkas cadangan tidak valid.');

                return self::FAILURE;
            }

            $this->info("Menguji pemulihan {$nama} ke database sementara ...");
            $h = $layanan->ujiPemulihan($layanan->folder() . DIRECTORY_SEPARATOR . $nama);
        } catch (Throwable $e) {
            $this->error('Uji pemulihan gagal: ' . $e->getMessage());
            AuditService::catat('uji_pemulihan', 'sistem', null, null, ['lulus' => false, 'galat' => mb_substr($e->getMessage(), 0, 300)]);

            return self::FAILURE;
        }

        $this->table(['Tabel', 'Jumlah baris'], collect($h['tabel'])->map(fn ($n, $t) => [$t, $n ?? '(tidak ada)'])->values()->all());
        $h['lulus']
            ? $this->info('LULUS: stok semua barang cocok dengan buku mutasi pada hasil pemulihan.')
            : $this->error("TIDAK LULUS: {$h['tidak_cocok']} barang stoknya tidak cocok dengan buku mutasi.");
        AuditService::catat('uji_pemulihan', 'sistem', null, null, ['lulus' => $h['lulus'], 'berkas' => $h['berkas'], 'barang' => $h['tabel']['barang'], 'mutasi' => $h['tabel']['mutasi_stok']]);

        return $h['lulus'] ? self::SUCCESS : self::FAILURE;
    }
}
