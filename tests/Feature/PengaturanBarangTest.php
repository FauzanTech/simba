<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\Pengaturan;
use App\Models\SatuanBarang;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** Pengaturan Admin: stok minimum bawaan untuk barang baru dan batas satuan pembelian tambahan per barang. */
class PengaturanBarangTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private function simpan(array $tambahan = [])
    {
        $this->actingAs($this->penggunaDengan(Peran::ADMIN));
        $r = $this->put(route('pengaturan.perbarui'), $tambahan + [
            'instansi_baris1' => 'BADAN PUSAT STATISTIK', 'instansi_baris2' => 'KABUPATEN PANGKAJENE DAN KEPULAUAN', 'kota_ttd' => 'Pangkajene',
            'pola_nomor_keluar' => '{no}/NPB/{tahun}', 'pola_nomor_bst' => 'BAST/B-{n}/7309/KA.040/{tahun}',
        ]);
        $this->actingAs($this->penggunaDengan());

        return $r;
    }

    public function test_bawaan_tanpa_pengaturan_adalah_nol_dan_dua(): void
    {
        $this->assertSame(0, Pengaturan::stokMinimumBawaan());
        $this->assertSame(2, Pengaturan::maksSatuanTambahan(), 'mengikuti config simba.maks_satuan_tambahan');

        $this->actingAs($this->penggunaDengan());
        $this->post(route('barang.simpan'), ['nama_baku' => 'Pensil 2B', 'satuan' => 'Buah'])->assertSessionHasNoErrors();
        $this->assertSame(0, Barang::query()->firstOrFail()->stok_minimum);
    }

    public function test_stok_minimum_bawaan_dipakai_bila_kolom_dikosongkan(): void
    {
        $this->simpan(['stok_minimum_bawaan' => '7'])->assertSessionHasNoErrors();

        $this->post(route('barang.simpan'), ['nama_baku' => 'Pensil 2B', 'satuan' => 'Buah'])->assertSessionHasNoErrors();
        $this->post(route('barang.simpan'), ['nama_baku' => 'Spidol Papan Tulis', 'satuan' => 'Buah', 'stok_minimum' => '3'])->assertSessionHasNoErrors();
        $this->post(route('barang.simpan'), ['nama_baku' => 'Map Folio', 'satuan' => 'Buah', 'stok_minimum' => '0'])->assertSessionHasNoErrors();

        $this->assertSame([7, 3, 0], Barang::query()->orderBy('id')->pluck('stok_minimum')->map(fn ($n) => (int) $n)->all(), 'kosong = bawaan; angka eksplisit termasuk 0 dihormati');
    }

    public function test_formulir_tambah_barang_terisi_bawaan_dan_formulir_ubah_tidak(): void
    {
        $this->simpan(['stok_minimum_bawaan' => '7']);
        $this->get(route('barang.baru'))->assertOk()->assertSee('name="stok_minimum" min="0" value="7"', false);

        $b = Barang::query()->create(['kode' => '1010301001000001', 'nama_baku' => 'Pensil 2B', 'satuan' => 'Buah', 'stok_minimum' => 2]);
        $this->get(route('barang.edit', $b))->assertOk()->assertSee('name="stok_minimum" min="0" value="2"', false);
    }

    public function test_mengubah_bawaan_tidak_mengubah_barang_yang_sudah_ada(): void
    {
        $this->simpan(['stok_minimum_bawaan' => '5']);
        $this->post(route('barang.simpan'), ['nama_baku' => 'Pensil 2B', 'satuan' => 'Buah']);
        $this->simpan(['stok_minimum_bawaan' => '9']);

        $this->assertSame(5, Barang::query()->firstOrFail()->stok_minimum);
    }

    public function test_batas_satuan_tambahan_dapat_dinaikkan_dan_diturunkan(): void
    {
        $b = Barang::query()->create(['kode' => '1010301001000001', 'nama_baku' => 'Pensil 2B', 'satuan' => 'Buah']);
        $this->simpan(['maks_satuan_tambahan' => '3'])->assertSessionHasNoErrors();
        $this->assertSame(3, Pengaturan::maksSatuanTambahan());

        foreach ([['Lusin', 12], ['Dus', 144], ['Gros', 288]] as [$nama, $faktor]) {
            $this->post(route('barang.satuan.tambah', $b), ['satuan_nama' => $nama, 'faktor' => $faktor])->assertSessionHasNoErrors();
        }
        $this->post(route('barang.satuan.tambah', $b), ['satuan_nama' => 'Kodi', 'faktor' => 20])->assertSessionHasErrors('satuan_nama');
        $this->assertStringContainsString('Maksimal 3 satuan', session('errors')->first('satuan_nama'));
        $this->assertSame(3, SatuanBarang::query()->count());

        $this->get(route('barang.edit', $b))->assertOk()->assertSee('Batas 3 satuan pembelian tambahan per barang sudah tercapai');

        // Diturunkan di bawah jumlah yang ada: yang sudah ada tetap, tetapi tidak bisa menambah lagi.
        $this->simpan(['maks_satuan_tambahan' => '1']);
        $this->assertSame(3, SatuanBarang::query()->count());
        $this->post(route('barang.satuan.tambah', $b), ['satuan_nama' => 'Kodi', 'faktor' => 20])->assertSessionHasErrors('satuan_nama');
        $this->assertStringContainsString('Maksimal 1 satuan', session('errors')->first('satuan_nama'));
    }

    public function test_kosong_mengembalikan_batas_satuan_ke_config(): void
    {
        $this->simpan(['maks_satuan_tambahan' => '4']);
        $this->assertSame(4, Pengaturan::maksSatuanTambahan());

        $this->simpan(['maks_satuan_tambahan' => '']);
        $this->assertSame(2, Pengaturan::maksSatuanTambahan());
        $this->assertSame('', Pengaturan::ambil('maks_satuan_tambahan'));
    }

    public function test_nilai_di_luar_batas_ditolak(): void
    {
        foreach (['-1', 'abc', '1000001', '2,5'] as $salah) {
            $this->simpan(['stok_minimum_bawaan' => $salah])->assertSessionHasErrors('stok_minimum_bawaan');
        }
        foreach (['0', '6', '-2', 'x', '1,5'] as $salah) {
            $this->simpan(['maks_satuan_tambahan' => $salah])->assertSessionHasErrors('maks_satuan_tambahan');
        }
        $this->assertSame(0, Pengaturan::stokMinimumBawaan());
        $this->assertSame(2, Pengaturan::maksSatuanTambahan());

        $this->simpan(['stok_minimum_bawaan' => '1000000', 'maks_satuan_tambahan' => '5'])->assertSessionHasNoErrors();
        $this->assertSame(5, Pengaturan::maksSatuanTambahan());
    }

    public function test_formulir_pengaturan_menampilkan_kedua_kolom_dan_menyimpan_tanpa_mengganggu_pengaturan_lain(): void
    {
        $this->simpan(['stok_minimum_bawaan' => '4', 'maks_satuan_tambahan' => '3', 'sesi_menit' => '45', 'kunci_periode' => '1']);

        $this->actingAs($this->penggunaDengan(Peran::ADMIN));
        $this->get(route('pengaturan.edit'))->assertOk()->assertSee('Stok minimum bawaan')->assertSee('Batas satuan pembelian tambahan per barang')
            ->assertSee('name="stok_minimum_bawaan"', false)->assertSee('value="4"', false)->assertSee('value="3"', false);
        $this->assertSame('45', Pengaturan::ambil('sesi_menit'));
        $this->assertSame('1', Pengaturan::ambil('kunci_periode'));
    }

    public function test_impor_uc_tidak_memakai_stok_minimum_bawaan(): void
    {
        $this->simpan(['stok_minimum_bawaan' => '8']);
        $uc = (new class { use \Tests\Support\MembuatXlsxUc; public function isi(array $b): string { return $this->isiXlsxUc($b, now()->format('d/m/Y')); } })->isi([['1010301001000001', 'Pensil 2B', 'Buah', 10]]);
        $this->post(route('impor.unggah'), ['berkas' => \Illuminate\Http\UploadedFile::fake()->createWithContent('UC.xlsx', $uc)])->assertSessionHasNoErrors();
        $batch = \App\Models\ImporBatch::query()->firstOrFail();
        $this->post(route('impor.sahkan', $batch), ['tanggal_cutoff' => now()->toDateString(), 'konfirmasi' => '1'])->assertSessionHasNoErrors();

        $this->assertSame(0, Barang::query()->firstOrFail()->stok_minimum, 'impor memuat barang apa adanya dari SAKTI');
    }
}
