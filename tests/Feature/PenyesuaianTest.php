<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\MutasiStok;
use App\Models\User;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PenyesuaianTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = Peran::PENGURUS): User
    {
        return User::query()->create([
            'name' => 'Uji ' . $role, 'username' => 'uji_' . $role, 'email' => "uji_{$role}@simba.local",
            'password' => 'rahasia123', 'role' => $role, 'aktif' => true,
        ]);
    }

    private function barang(int $stok, array $o = []): Barang
    {
        $b = Barang::query()->create($o + ['kode' => '1010301001000002', 'nama_baku' => 'Spidol Permanen', 'satuan' => 'Buah']);
        if ($stok > 0) {
            DB::transaction(fn () => app(StokService::class)->catat($b, 'saldo_awal', $stok, '2026-12-01'));
        }

        return $b->fresh();
    }

    private function kirim(Barang $b, string $mode, int $jumlah, string $alasan = 'selisih hitung fisik')
    {
        return $this->post(route('penyesuaian.store'), [
            'barang_id' => $b->id, 'mode' => $mode, 'jumlah' => $jumlah, 'tanggal' => now()->toDateString(), 'alasan' => $alasan,
        ]);
    }

    public function test_atur_stok_menjadi_angka_hitung_fisik(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang(10);

        $this->kirim($b, 'set', 7)->assertSessionHasNoErrors();

        $this->assertSame(7, $b->fresh()->stok_saat_ini);
        $m = MutasiStok::query()->where('jenis', 'penyesuaian')->firstOrFail();
        $this->assertSame(-3, $m->jumlah);
        $this->assertStringContainsString('selisih hitung fisik', (string) $m->keterangan);
    }

    public function test_tambah_dan_kurangi(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang(10);

        $this->kirim($b, 'tambah', 5);
        $this->kirim($b, 'kurang', 2);

        $this->assertSame(13, $b->fresh()->stok_saat_ini);
    }

    public function test_kurangi_melebihi_stok_ditolak(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang(3);

        $this->kirim($b, 'kurang', 5)->assertSessionHasErrors('jumlah');

        $this->assertSame(3, $b->fresh()->stok_saat_ini);
    }

    public function test_tanpa_perubahan_dan_alasan_pendek_ditolak(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang(4);

        $this->kirim($b, 'set', 4)->assertSessionHasErrors('jumlah');
        $this->kirim($b, 'tambah', 1, 'x')->assertSessionHasErrors('alasan');

        $this->assertSame(4, $b->fresh()->stok_saat_ini);
    }

    public function test_barang_nonaktif_aktif_lagi_bila_stok_menjadi_positif(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang(0, ['aktif' => false]);

        $this->kirim($b, 'tambah', 6)->assertSessionHasNoErrors();

        $this->assertTrue($b->fresh()->aktif);
        $this->assertSame(6, $b->fresh()->stok_saat_ini);
    }

    public function test_operator_sakti_tidak_boleh_menyesuaikan(): void
    {
        $this->actingAs($this->user(Peran::OPERATOR));

        $this->get(route('penyesuaian.index'))->assertForbidden();
    }
}
