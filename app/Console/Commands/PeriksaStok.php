<?php

namespace App\Console\Commands;

use App\Services\AuditService;
use App\Services\StokService;
use Illuminate\Console\Command;

class PeriksaStok extends Command
{
    protected $signature = 'simba:periksa-stok';

    protected $description = 'Periksa apakah stok_saat_ini cocok dengan jumlah seluruh mutasi (jalankan tiap malam).';

    public function handle(StokService $stok): int
    {
        $selisih = $stok->periksaIntegritas();
        if ($selisih->isEmpty()) {
            $this->info('Semua stok cocok dengan buku mutasi.');

            return self::SUCCESS;
        }

        $this->error($selisih->count() . ' barang tidak cocok dengan buku mutasi:');
        $this->table(
            ['Kode', 'Nama', 'Stok tercatat', 'Jumlah mutasi'],
            $selisih->map(fn ($r) => [$r->kode, $r->nama_baku, $r->stok_saat_ini, $r->jumlah_mutasi])->all()
        );
        AuditService::catat('integritas_gagal', 'barang', null, null, ['jumlah_barang' => $selisih->count()]);

        return self::FAILURE;
    }
}
