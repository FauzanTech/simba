<?php

namespace Tests\Feature;

use App\Models\Barang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** FR-15: info varian baru saat menambah atau mengganti nama barang. Hanya informasi, tidak memblokir. */
class VarianBaruBarangTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private function barang(string $nama, string $kode, bool $aktif = true): Barang
    {
        return Barang::query()->create(['kode' => $kode, 'nama_baku' => $nama, 'satuan' => 'Rim', 'aktif' => $aktif]);
    }

    public function test_tambah_varian_baru_tersimpan_dengan_info_bukan_peringatan_salah_ketik(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Kertas HVS A4 70 gr', '1010301001000001');

        $this->post(route('barang.simpan'), ['nama_baku' => 'Kertas HVS A4 80 gr', 'satuan' => 'Rim'])
            ->assertSessionHasNoErrors()->assertSessionHas('sukses')->assertSessionHas('info')->assertSessionMissing('peringatan');
        $this->assertStringContainsString('varian baru', session('info'));
        $this->assertStringContainsString('"Kertas HVS A4 70 gr" (kode 1010301001000001, aktif)', session('info'));
        $this->assertSame(2, Barang::query()->count(), 'info tidak memblokir');
    }

    public function test_varian_dari_barang_nonaktif_juga_diinfokan(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Buku Tulis Sidu 38 Lembar', '1010301001000001', false);

        $this->post(route('barang.simpan'), ['nama_baku' => 'Buku Tulis Sidu 58 Lembar', 'satuan' => 'Buah'])->assertSessionHas('info');
        $this->assertStringContainsString('nonaktif', session('info'));
    }

    public function test_barang_tanpa_keluarga_tidak_diinfokan(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Kertas HVS A4 70 gr', '1010301001000001');

        $this->post(route('barang.simpan'), ['nama_baku' => 'Tinta Printer Epson Hitam', 'satuan' => 'Botol'])
            ->assertSessionHas('sukses')->assertSessionMissing('info')->assertSessionMissing('peringatan');
    }

    public function test_ganti_nama_menjadi_varian_diinfokan_tetapi_ubah_data_lain_tidak(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Kertas HVS A4 70 gr', '1010301001000001');
        $lain = $this->barang('Kertas Folio Putih', '1010301001000002');

        $this->put(route('barang.perbarui', $lain), ['nama_baku' => 'Kertas HVS A4 80 gr', 'satuan' => 'Rim'])
            ->assertSessionHasNoErrors()->assertSessionHas('info');
        $this->assertSame('Kertas HVS A4 80 gr', $lain->fresh()->nama_baku);

        // mengubah merek saja (nama tetap) tidak memunculkan info lagi
        $this->put(route('barang.perbarui', $lain->fresh()), ['nama_baku' => 'Kertas HVS A4 80 gr', 'satuan' => 'Rim', 'merek' => 'Sinar Dunia'])
            ->assertSessionHas('sukses')->assertSessionMissing('info');
    }

    public function test_info_tampil_di_layar_dan_dikemas_sebagai_kotak_info(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Kertas HVS A4 70 gr', '1010301001000001');

        $this->followingRedirects()->post(route('barang.simpan'), ['nama_baku' => 'Kertas HVS A4 80 gr', 'satuan' => 'Rim'])
            ->assertOk()->assertSee('alert-info', false)->assertSee('varian baru');
    }

    public function test_nama_mirip_dan_varian_muncul_bersamaan_di_kotak_masing_masing(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Spidol Permanen Hitam 1', '1010301001000001');  // salah ketik dari nama baru ("Permanen" tanpa t)
        $this->barang('Spidol Permanent Hitam 2', '1010301001000002'); // keluarga yang sama, angka beda

        $this->post(route('barang.simpan'), ['nama_baku' => 'Spidol Permanent Hitam 1', 'satuan' => 'Buah'])
            ->assertSessionHasNoErrors()->assertSessionHas('peringatan')->assertSessionHas('info');
        $this->assertStringContainsString('"Spidol Permanen Hitam 1"', session('peringatan'));
        $this->assertStringContainsString('"Spidol Permanent Hitam 2"', session('info'));
        $this->assertStringNotContainsString('"Spidol Permanent Hitam 2"', session('peringatan'));
    }

    public function test_nama_aktif_kembar_tetap_ditolak_keras_tanpa_info(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Spidol Permanen Hitam 1', '1010301001000001');

        $this->post(route('barang.simpan'), ['nama_baku' => 'spidol  permanen hitam 1', 'satuan' => 'Buah'])->assertSessionHasErrors('nama_baku')->assertSessionMissing('info');
        $this->assertSame(1, Barang::query()->count());
    }
}
