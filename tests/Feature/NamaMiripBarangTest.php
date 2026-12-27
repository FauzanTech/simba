<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** FR-12: peringatan (bukan pemblokiran) nama mirip saat menambah dan mengganti nama barang. */
class NamaMiripBarangTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private function barang(string $nama, string $kode, bool $aktif = true): Barang
    {
        return Barang::query()->create(['kode' => $kode, 'nama_baku' => $nama, 'satuan' => 'Buah', 'aktif' => $aktif]);
    }

    public function test_tambah_barang_dengan_nama_beda_spasi_tersimpan_dan_diperingatkan(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Pensil 2B', '1010301001000001');

        $this->post(route('barang.simpan'), ['nama_baku' => 'Pensil2B', 'satuan' => 'Buah'])->assertSessionHasNoErrors()
            ->assertSessionHas('sukses')->assertSessionHas('peringatan');
        $this->assertStringContainsString('"Pensil 2B" (kode 1010301001000001, aktif;', session('peringatan'));
        $this->assertSame(2, Barang::query()->count(), 'peringatan tidak memblokir');
    }

    public function test_tambah_barang_salah_ketik_dan_nonaktif_juga_diperingatkan(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Spidol Permanen Hitam', '1010301001000001', false);

        $this->post(route('barang.simpan'), ['nama_baku' => 'Spidol Permanent Hitam', 'satuan' => 'Buah'])->assertSessionHas('peringatan');
        $this->assertStringContainsString('nonaktif', session('peringatan'));
        $this->assertStringContainsString('salah ketik', session('peringatan'));
    }

    public function test_nama_berbeda_atau_varian_angka_tidak_menimbulkan_peringatan(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Kertas HVS A4 70 gr', '1010301001000001');

        $this->post(route('barang.simpan'), ['nama_baku' => 'Kertas HVS A4 80 gr', 'satuan' => 'Rim'])->assertSessionHas('sukses')->assertSessionMissing('peringatan');
        $this->post(route('barang.simpan'), ['nama_baku' => 'Tinta Printer Epson Hitam', 'satuan' => 'Botol'])->assertSessionMissing('peringatan');
    }

    public function test_ganti_nama_menjadi_mirip_diperingatkan_tetapi_ubah_data_lain_tidak(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Spidol Permanen Hitam', '1010301001000001');
        $lain = $this->barang('Map Folio Biru', '1010301001000002');

        $this->put(route('barang.perbarui', $lain), ['nama_baku' => 'Spidol Permanent Hitam', 'satuan' => 'Buah'])
            ->assertSessionHasNoErrors()->assertSessionHas('sukses')->assertSessionHas('peringatan');
        $this->assertSame('Spidol Permanent Hitam', $lain->fresh()->nama_baku);

        // Mengubah merek/stok minimum tanpa menyentuh nama: tidak ada peringatan berulang.
        $this->put(route('barang.perbarui', $lain), ['nama_baku' => 'Spidol Permanent Hitam', 'satuan' => 'Buah', 'merek' => 'Snowman'])
            ->assertSessionHas('sukses')->assertSessionMissing('peringatan');
    }

    public function test_ganti_nama_tidak_membandingkan_barang_dengan_dirinya_sendiri(): void
    {
        $this->actingAs($this->penggunaDengan());
        $b = $this->barang('Pensil 2B', '1010301001000001');

        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'PENSIL 2B', 'satuan' => 'Buah'])->assertSessionHas('sukses')->assertSessionMissing('peringatan');
        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Pensil 2 B', 'satuan' => 'Buah'])->assertSessionHas('sukses')->assertSessionMissing('peringatan');
    }

    public function test_peringatan_tampil_di_layar_setelah_pengalihan(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Pensil 2B', '1010301001000001');

        $this->followingRedirects()->post(route('barang.simpan'), ['nama_baku' => 'Pensil2B', 'satuan' => 'Buah'])
            ->assertOk()->assertSee('Nama ini mirip dengan');
    }

    public function test_nama_aktif_kembar_tetap_ditolak_keras(): void
    {
        $this->actingAs($this->penggunaDengan(Peran::ADMIN));
        $this->barang('Pensil 2B', '1010301001000001');

        $this->post(route('barang.simpan'), ['nama_baku' => '  pensil   2b ', 'satuan' => 'Buah'])->assertSessionHasErrors('nama_baku');
        $this->assertSame(1, Barang::query()->count());
    }
}
