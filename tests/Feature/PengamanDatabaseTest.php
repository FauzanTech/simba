<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\User;
use App\Services\AuditService;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Aturan yang tidak boleh dilanggar harus ditegakkan database, bukan hanya kode. Tes ini menyerang
 * database LANGSUNG (melewati StokService dan model) dan mengharapkan semuanya ditolak.
 * Pengaman ini hanya dipasang di MySQL/MariaDB; di SQLite tes dilewati.
 * Jalankan di MySQL: php artisan test --configuration=phpunit.mysql.xml
 */
class PengamanDatabaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Pengaman database hanya dipasang di MySQL/MariaDB (koneksi sekarang: ' . DB::getDriverName() . ').');
        }
    }

    private function barang(string $kode = '1010301001000001', string $nama = 'Pensil 2B'): Barang
    {
        return Barang::query()->create(['kode' => $kode, 'nama_baku' => $nama, 'satuan' => 'Buah']);
    }

    private function catat(Barang $b, string $jenis, int $jumlah, ?int $membatalkan = null)
    {
        return DB::transaction(fn () => app(StokService::class)->catat($b, $jenis, $jumlah, '2026-12-01', null, null, null, $membatalkan));
    }

    private function assertDitolak(callable $aksi, string $potongan): void
    {
        try {
            $aksi();
        } catch (QueryException $e) {
            $this->assertStringContainsStringIgnoringCase($potongan, $e->getMessage(), 'ditolak, tetapi bukan oleh pengaman yang dimaksud');

            return;
        }
        $this->fail("Database seharusnya menolak ({$potongan}), tetapi menerima.");
    }

    public function test_buku_mutasi_tidak_bisa_diubah_atau_dihapus(): void
    {
        $b = $this->barang();
        $m = $this->catat($b, 'saldo_awal', 10);

        $this->assertDitolak(fn () => DB::table('mutasi_stok')->where('id', $m->id)->update(['jumlah' => 999]), 'hanya-tambah');
        $this->assertDitolak(fn () => DB::table('mutasi_stok')->where('id', $m->id)->delete(), 'hanya-tambah');
        $this->assertDitolak(fn () => DB::table('mutasi_stok')->delete(), 'hanya-tambah');
        $this->assertSame(10, (int) DB::table('mutasi_stok')->where('id', $m->id)->value('jumlah'));
    }

    public function test_jejak_audit_tidak_bisa_diubah_atau_dihapus(): void
    {
        $this->actingAs(User::query()->create([
            'name' => 'A', 'username' => 'a', 'email' => 'a@simba.local', 'password' => 'rahasia123', 'role' => Peran::ADMIN, 'aktif' => true,
        ]));
        AuditService::catat('uji', 'sistem', null);
        $id = (int) DB::table('jejak_audit')->value('id');

        $this->assertDitolak(fn () => DB::table('jejak_audit')->where('id', $id)->update(['aksi' => 'dipalsukan']), 'hanya-tambah');
        $this->assertDitolak(fn () => DB::table('jejak_audit')->where('id', $id)->delete(), 'hanya-tambah');
        $this->assertSame('uji', DB::table('jejak_audit')->where('id', $id)->value('aksi'));
    }

    public function test_stok_negatif_ditolak_database(): void
    {
        $b = $this->barang();

        $this->assertDitolak(fn () => DB::table('barang')->where('id', $b->id)->update(['stok_saat_ini' => -1]), 'ck_barang_stok_tak_negatif');
        $this->assertDitolak(fn () => DB::table('barang')->insert([
            'kode' => '1010301001000002', 'nama_baku' => 'Negatif', 'satuan' => 'Buah', 'stok_saat_ini' => -5,
            'created_at' => now(), 'updated_at' => now(),
        ]), 'ck_barang_stok_tak_negatif');
        $this->assertSame(0, $b->fresh()->stok_saat_ini);
    }

    public function test_nama_aktif_kembar_ditolak_tetapi_banyak_nonaktif_boleh(): void
    {
        $this->barang('1010301001000001', 'Pensil 2B');
        $baris = fn (string $kode, ?string $kunci) => [
            'kode' => $kode, 'nama_baku' => 'Pensil 2B', 'nama_kunci' => $kunci, 'satuan' => 'Buah',
            'aktif' => $kunci !== null, 'created_at' => now(), 'updated_at' => now(),
        ];

        $this->assertDitolak(fn () => DB::table('barang')->insert($baris('1010301001000002', 'pensil 2b')), 'nama_kunci');
        DB::table('barang')->insert($baris('1010301001000003', null));
        DB::table('barang')->insert($baris('1010301001000004', null));
        $this->assertSame(3, Barang::query()->where('nama_baku', 'Pensil 2B')->count());
    }

    public function test_saldo_awal_dan_pembatalan_masing_masing_hanya_sekali(): void
    {
        $b = $this->barang();
        $awal = $this->catat($b, 'saldo_awal', 10);

        $this->assertDitolak(fn () => DB::table('mutasi_stok')->insert([
            'barang_id' => $b->id, 'tanggal' => '2026-12-02', 'jenis' => 'saldo_awal', 'jumlah' => 5, 'saldo_awal_kunci' => $b->id,
        ]), 'saldo_awal_kunci');

        $masuk = $this->catat($b->fresh(), 'masuk', 4);
        $this->catat($b->fresh(), 'penyesuaian', -4, $masuk->id);
        $this->assertDitolak(fn () => DB::table('mutasi_stok')->insert([
            'barang_id' => $b->id, 'tanggal' => '2026-12-02', 'jenis' => 'penyesuaian', 'jumlah' => -4, 'membatalkan_id' => $masuk->id,
        ]), 'membatalkan_id');
        $this->assertSame(10, $b->fresh()->stok_saat_ini);
        $this->assertSame(0, app(StokService::class)->periksaIntegritas()->count());
        $this->assertNotNull($awal->id);
    }

    public function test_barang_yang_punya_mutasi_tidak_bisa_dihapus(): void
    {
        $b = $this->barang();
        $this->catat($b, 'saldo_awal', 3);

        $this->assertDitolak(fn () => DB::table('barang')->where('id', $b->id)->delete(), 'foreign key');
    }

    public function test_dua_dokumen_tidak_boleh_bernomor_sama(): void
    {
        $user = User::query()->create(['name' => 'A', 'username' => 'a', 'email' => 'a@simba.local', 'password' => 'rahasia123', 'role' => Peran::ADMIN, 'aktif' => true]);
        $this->assertNotNull($user->id);

        $kolom = DB::getSchemaBuilder()->getColumnListing('barang_keluar');
        $this->assertContains('nomor', $kolom);
        $indeks = collect(DB::select("SHOW INDEX FROM barang_keluar WHERE Non_unique = 0"))->pluck('Column_name')->all();
        $this->assertContains('nomor', $indeks, 'nomor nota harus unik di database');
        $indeksMasuk = collect(DB::select("SHOW INDEX FROM barang_masuk WHERE Non_unique = 0"))->pluck('Column_name')->all();
        $this->assertContains('nomor', $indeksMasuk, 'nomor BST harus unik di database');
    }
}
