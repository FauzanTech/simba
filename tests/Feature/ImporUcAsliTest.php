<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Services\ImporUcService;
use App\Services\RekonsiliasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/**
 * Uji dengan berkas UC asli dari SAKTI. Berkas tidak disertakan di repositori (data kantor);
 * jalankan dengan: SIMBA_UC_ASLI="C:\path\UC_PER014_Bahan_Opname_Fisik.xlsx" php artisan test --filter=ImporUcAsliTest
 * Angka yang diharapkan berlaku untuk berkas cetak 01/12/2026: 2.370 barang, 83 bersaldo, total saldo 1.233.
 */
class ImporUcAsliTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private function berkas(): string
    {
        $path = (string) (getenv('SIMBA_UC_ASLI') ?: '');
        if ($path === '' || ! is_file($path)) {
            $this->markTestSkipped('Set SIMBA_UC_ASLI ke berkas UC asli untuk menjalankan tes ini.');
        }

        return $path;
    }

    public function test_impor_uc_asli_lalu_sahkan_dan_rekonsiliasi_cocok(): void
    {
        $path = $this->berkas();
        $user = $this->penggunaDengan();

        $batch = app(ImporUcService::class)->buatBatch($path, basename($path), null, $user->id);
        $this->assertSame(2370, $batch->jumlah_baris);
        $this->assertSame(0, $batch->jumlah_galat);
        $this->assertSame(83, $batch->jumlah_bersaldo);

        $hasil = app(ImporUcService::class)->sahkan($batch->fresh(), '2026-12-01');
        $this->assertSame(2370, $hasil['barang_baru']);
        $this->assertSame(83, $hasil['saldo_awal']);
        $this->assertSame(1233, (int) Barang::query()->sum('stok_saat_ini'));
        $this->assertSame(0, Barang::query()->where('stok_saat_ini', '<', 0)->count());

        $rk = app(RekonsiliasiService::class)->buat($path, basename($path), '2026-12-01', $user->id);
        $this->assertSame(83, $rk->jumlah_cocok);
        $this->assertSame(0, $rk->jumlah_selisih);
        $this->assertSame(0, $rk->jumlah_hanya_simba);
    }
}
