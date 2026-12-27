<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\JejakAudit;
use App\Models\Kategori;
use App\Models\MutasiStok;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** FR-10: kategori bernama untuk barang. Hanya pengelompokan; nama identik SAKTI dan stok tidak tersentuh. */
class KategoriBarangTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private function barang(string $nama, string $kode, ?int $kategoriId = null): Barang
    {
        return Barang::query()->create(['kode' => $kode, 'nama_baku' => $nama, 'satuan' => 'Buah', 'kategori_id' => $kategoriId]);
    }

    public function test_tambah_kategori_dan_nama_kembar_ditolak_walau_beda_spasi_atau_huruf(): void
    {
        $this->actingAs($this->penggunaDengan());

        $this->post(route('kategori.simpan'), ['nama' => '  Alat   Tulis Kantor '])->assertSessionHasNoErrors()->assertSessionHas('sukses');
        $this->assertSame('Alat Tulis Kantor', Kategori::query()->firstOrFail()->nama);

        $this->post(route('kategori.simpan'), ['nama' => 'alat tulis kantor'])->assertSessionHasErrors('nama');
        $this->assertSame(1, Kategori::query()->count());
        $this->assertTrue(JejakAudit::query()->where('objek_tipe', 'kategori')->where('aksi', 'tambah')->exists());
    }

    public function test_penyaring_kelompok_tidak_memuat_pilihan_kosong_untuk_barang_berkode_sementara(): void
    {
        $this->actingAs($this->penggunaDengan());
        $this->barang('Pensil 2B', '1010301001000001');
        $this->barang('Spidol', 'TMP-ABCD1234');

        foreach (['stok.index', 'barang.index'] as $rute) {
            $kelompok = $this->get(route($rute, ['status' => 'semua']))->assertOk()->viewData('kelompok');
            $this->assertSame(['1010301'], $kelompok->pluck('kelompok')->all(), $rute);
        }
    }

    public function test_ganti_nama_kategori_dan_bentrok_dengan_kategori_lain_ditolak(): void
    {
        $this->actingAs($this->penggunaDengan());
        $a = Kategori::query()->create(['nama' => 'ATK']);
        Kategori::query()->create(['nama' => 'Kebersihan']);

        $this->put(route('kategori.perbarui', $a), ['nama' => 'Alat Tulis'])->assertSessionHasNoErrors()->assertSessionHas('sukses');
        $this->assertSame('Alat Tulis', $a->fresh()->nama);

        $this->put(route('kategori.perbarui', $a), ['nama' => 'kebersihan'])->assertSessionHasErrors('nama');
        $this->assertSame('Alat Tulis', $a->fresh()->nama);

        // nama yang sama dengan dirinya sendiri (ganti huruf besar/kecil) boleh
        $this->put(route('kategori.perbarui', $a), ['nama' => 'alat tulis'])->assertSessionHasNoErrors();
    }

    public function test_kategori_yang_dipakai_tidak_bisa_dihapus_yang_kosong_bisa(): void
    {
        $this->actingAs($this->penggunaDengan());
        $dipakai = Kategori::query()->create(['nama' => 'ATK']);
        $kosong = Kategori::query()->create(['nama' => 'Lain-lain']);
        $b = $this->barang('Pensil 2B', '1010301001000001', $dipakai->id);

        $this->delete(route('kategori.hapus', $dipakai))->assertSessionHas('galat');
        $this->assertNotNull(Kategori::query()->find($dipakai->id));
        $this->assertSame($dipakai->id, $b->fresh()->kategori_id);

        $this->delete(route('kategori.hapus', $kosong))->assertSessionHas('sukses');
        $this->assertNull(Kategori::query()->find($kosong->id));
        $this->assertTrue(JejakAudit::query()->where('objek_tipe', 'kategori')->where('aksi', 'hapus')->exists());
    }

    public function test_barang_baru_dan_ubah_barang_menyimpan_kategori_tanpa_menyentuh_nama_atau_stok(): void
    {
        $this->actingAs($this->penggunaDengan());
        $atk = Kategori::query()->create(['nama' => 'ATK']);
        $cetak = Kategori::query()->create(['nama' => 'Bahan Cetak']);

        $this->post(route('barang.simpan'), ['nama_baku' => 'Pensil 2B', 'satuan' => 'Buah', 'kategori_id' => $atk->id])->assertSessionHasNoErrors();
        $b = Barang::query()->where('nama_baku', 'Pensil 2B')->firstOrFail();
        $this->assertSame($atk->id, $b->kategori_id);

        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Pensil 2B', 'satuan' => 'Buah', 'kategori_id' => $cetak->id])->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame($cetak->id, $b->kategori_id);
        $this->assertSame('Pensil 2B', $b->nama_baku);
        $this->assertSame(0, (int) $b->stok_saat_ini);
        $this->assertSame(0, MutasiStok::query()->count(), 'mengatur kategori tidak membuat mutasi stok');

        // kosongkan kategori
        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Pensil 2B', 'satuan' => 'Buah', 'kategori_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($b->fresh()->kategori_id);

        $audit = JejakAudit::query()->where('objek_tipe', 'barang')->where('aksi', 'ubah')->latest('id')->firstOrFail();
        $this->assertArrayHasKey('kategori_id', (array) $audit->sebelum);
    }

    public function test_kategori_yang_tidak_ada_ditolak(): void
    {
        $this->actingAs($this->penggunaDengan());

        $this->post(route('barang.simpan'), ['nama_baku' => 'Pensil 2B', 'satuan' => 'Buah', 'kategori_id' => 9999])->assertSessionHasErrors('kategori_id');
        $this->assertSame(0, Barang::query()->count());
    }

    public function test_penyaring_kategori_di_master_barang_dan_stok(): void
    {
        $this->actingAs($this->penggunaDengan());
        $atk = Kategori::query()->create(['nama' => 'ATK']);
        $this->barang('Pensil 2B', '1010301001000001', $atk->id);
        $this->barang('Sapu Lantai', '1010301001000002');

        foreach (['barang.index', 'stok.index'] as $rute) {
            $this->get(route($rute, ['kategori' => $atk->id]))->assertOk()->assertSee('Pensil 2B')->assertDontSee('Sapu Lantai');
            $this->get(route($rute, ['kategori' => 'tanpa']))->assertOk()->assertSee('Sapu Lantai')->assertDontSee('Pensil 2B');
            $this->get(route($rute))->assertOk()->assertSee('Pensil 2B')->assertSee('Sapu Lantai');
        }
    }

    public function test_hanya_admin_dan_pengurus_boleh_mengelola_kategori(): void
    {
        foreach ([Peran::ADMIN, Peran::PENGURUS] as $peran) {
            $this->actingAs($this->penggunaDengan($peran))->get(route('kategori.index'))->assertOk();
        }
        foreach ([Peran::OPERATOR, Peran::BENDAHARA, Peran::PPK, Peran::PIMPINAN] as $peran) {
            $this->actingAs($this->penggunaDengan($peran));
            $this->get(route('kategori.index'))->assertForbidden();
            $this->post(route('kategori.simpan'), ['nama' => 'X'])->assertForbidden();
        }
        $this->assertSame(0, Kategori::query()->count());
    }
}
