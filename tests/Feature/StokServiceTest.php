<?php

namespace Tests\Feature;

use App\Exceptions\StokTidakCukup;
use App\Models\Barang;
use App\Models\MutasiStok;
use App\Services\StokService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class StokServiceTest extends TestCase
{
    use RefreshDatabase;

    private function barang(array $o = []): Barang
    {
        return Barang::query()->create($o + ['kode' => '1010301001000002', 'nama_baku' => 'Pensil 2B', 'satuan' => 'Buah']);
    }

    public function test_stok_adalah_jumlah_seluruh_mutasi(): void
    {
        $b = $this->barang();
        $svc = app(StokService::class);
        DB::transaction(function () use ($svc, $b) {
            $svc->catat($b, 'saldo_awal', 10, '2026-12-01');
            $svc->catat($b, 'keluar', -2, '2026-12-02');
            $svc->catat($b, 'keluar', -1, '2026-12-02');
        });

        $this->assertSame(7, $b->fresh()->stok_saat_ini);
        $this->assertSame(7, (int) MutasiStok::query()->where('barang_id', $b->id)->sum('jumlah'));
        $this->assertCount(0, $svc->periksaIntegritas());
    }

    public function test_keluar_melebihi_stok_ditolak_dan_tidak_mengubah_apa_apa(): void
    {
        $b = $this->barang();
        $svc = app(StokService::class);
        DB::transaction(fn () => $svc->catat($b, 'saldo_awal', 3, '2026-12-01'));

        try {
            DB::transaction(fn () => $svc->catat($b, 'keluar', -5, '2026-12-02'));
            $this->fail('StokTidakCukup seharusnya dilempar.');
        } catch (StokTidakCukup $e) {
            $this->assertSame(5, $e->diminta);
            $this->assertSame(3, $e->sisa);
        }

        $this->assertSame(3, $b->fresh()->stok_saat_ini);
        $this->assertSame(1, MutasiStok::query()->where('barang_id', $b->id)->count());
    }

    public function test_pembatalan_membuat_mutasi_lawan_dan_hanya_boleh_sekali(): void
    {
        $b = $this->barang();
        $svc = app(StokService::class);
        $keluar = DB::transaction(function () use ($svc, $b) {
            $svc->catat($b, 'saldo_awal', 10, '2026-12-01');

            return $svc->catat($b, 'keluar', -4, '2026-12-02');
        });
        $this->assertSame(6, $b->fresh()->stok_saat_ini);

        DB::transaction(fn () => $svc->batalkan($keluar, 'salah input'));
        $this->assertSame(10, $b->fresh()->stok_saat_ini);
        $this->assertSame(3, MutasiStok::query()->where('barang_id', $b->id)->count(), 'mutasi asal tidak boleh dihapus');

        $this->expectException(LogicException::class);
        DB::transaction(fn () => $svc->batalkan($keluar->fresh(), 'sekali lagi'));
    }

    public function test_membatalkan_barang_masuk_yang_sudah_terpakai_ditolak(): void
    {
        $b = $this->barang();
        $svc = app(StokService::class);
        $masuk = DB::transaction(function () use ($svc, $b) {
            $m = $svc->catat($b, 'masuk', 5, '2026-12-01');
            $svc->catat($b, 'keluar', -4, '2026-12-02');

            return $m;
        });

        $this->expectException(StokTidakCukup::class);
        DB::transaction(fn () => $svc->batalkan($masuk, 'salah catat'));
    }

    public function test_saldo_awal_hanya_boleh_sekali_per_barang(): void
    {
        $b = $this->barang();
        $svc = app(StokService::class);
        DB::transaction(fn () => $svc->catat($b, 'saldo_awal', 5, '2026-12-01'));

        $this->expectException(QueryException::class);
        DB::transaction(fn () => $svc->catat($b, 'saldo_awal', 5, '2026-12-01'));
    }

    public function test_nama_aktif_ganda_ditolak_tetapi_nama_sama_pada_barang_nonaktif_boleh(): void
    {
        $this->barang(['kode' => '1010301001000001', 'nama_baku' => 'Pensil 2B']);
        $nonaktif = $this->barang(['kode' => '1010301001000003', 'nama_baku' => 'pensil  2b', 'aktif' => false]);
        $this->assertNull($nonaktif->nama_kunci);

        $this->expectException(QueryException::class);
        $this->barang(['kode' => '1010301001000004', 'nama_baku' => 'PENSIL 2B']);
    }
}
