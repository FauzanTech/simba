<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\JejakAudit;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\SatuanBarang;
use App\Models\User;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Alur master: barang (UAT 6, 7), pegawai, pengguna, pengaturan. */
class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $peran = Peran::PENGURUS): User
    {
        return User::query()->create([
            'name' => 'Uji '.$peran, 'username' => 'uji_'.$peran, 'email' => "uji_{$peran}@simba.local",
            'password' => 'rahasia123', 'role' => $peran, 'aktif' => true,
        ]);
    }

    private function barang(array $o = []): Barang
    {
        return Barang::query()->create($o + ['kode' => '1010301001000001', 'nama_baku' => 'Pensil 2B', 'satuan' => 'Buah']);
    }

    private function isiStok(Barang $b, int $jumlah): void
    {
        DB::transaction(fn () => app(StokService::class)->catat($b, 'saldo_awal', $jumlah, '2026-12-01'));
    }

    // ---------- Barang ----------

    public function test_barang_baru_tanpa_kode_diberi_kode_sementara_lalu_diganti_kode_sakti(): void
    {
        $this->actingAs($this->user());

        $this->post(route('barang.simpan'), ['nama_baku' => 'Kertas HVS A4 70 gr', 'satuan' => 'Rim', 'stok_minimum' => 5])
            ->assertSessionHasNoErrors()->assertSessionHas('sukses');
        $b = Barang::query()->firstOrFail();
        $this->assertTrue($b->kodeSementara());
        $this->assertSame(0, $b->stok_saat_ini);
        $this->assertSame(5, $b->stok_minimum);
        $this->assertTrue($b->aktif);

        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Kertas HVS A4 70 gr', 'satuan' => 'Rim', 'stok_minimum' => 5, 'kode' => '1010301001000123'])
            ->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame('1010301001000123', $b->kode);
        $this->assertSame('1010301', $b->kelompok, 'kelompok mengikuti kode SAKTI yang baru');

        // Kode SAKTI yang sudah resmi tidak boleh diganti lewat formulir.
        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Kertas HVS A4 70 gr', 'satuan' => 'Rim', 'kode' => '1010301001000999'])
            ->assertSessionHasNoErrors();
        $this->assertSame('1010301001000123', $b->fresh()->kode);
    }

    public function test_kode_barang_kembar_dan_format_salah_ditolak(): void
    {
        $this->actingAs($this->user());
        $this->barang();

        $this->post(route('barang.simpan'), ['kode' => '1010301001000001', 'nama_baku' => 'Barang Lain', 'satuan' => 'Buah'])
            ->assertSessionHasErrors('kode');
        $this->post(route('barang.simpan'), ['kode' => 'ABC', 'nama_baku' => 'Barang Lain', 'satuan' => 'Buah'])
            ->assertSessionHasErrors('kode');
        $this->assertSame(1, Barang::query()->count());
    }

    public function test_nama_aktif_kembar_ditolak_di_formulir_tetapi_nama_nonaktif_boleh(): void
    {
        $this->actingAs($this->user());
        $this->barang();

        // Huruf besar/kecil dan spasi ganda dianggap nama yang sama.
        $this->post(route('barang.simpan'), ['nama_baku' => '  pensil   2b ', 'satuan' => 'Buah'])
            ->assertSessionHasErrors('nama_baku');
        $this->assertSame(1, Barang::query()->count());

        $nonaktif = $this->barang(['kode' => '1010301001000002', 'nama_baku' => 'Spidol Papan Tulis', 'aktif' => false]);
        $this->post(route('barang.simpan'), ['nama_baku' => 'Spidol Papan Tulis', 'satuan' => 'Buah'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Barang::query()->where('nama_baku', 'Spidol Papan Tulis')->count());

        // Mengaktifkan kembali yang lama ditolak karena nama sudah dipakai barang aktif.
        $this->post(route('barang.toggle', $nonaktif))->assertSessionHas('galat');
        $this->assertFalse($nonaktif->fresh()->aktif);
    }

    public function test_satuan_dikunci_setelah_ada_mutasi(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Pensil 2B', 'satuan' => 'Lusin'])->assertSessionHasNoErrors();
        $this->assertSame('Lusin', $b->fresh()->satuan, 'tanpa mutasi satuan masih boleh diubah');

        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Pensil 2B', 'satuan' => 'Buah'])->assertSessionHasNoErrors();
        $this->isiStok($b, 10);
        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Pensil 2B HB', 'satuan' => 'Dus'])->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame('Buah', $b->satuan, 'setelah ada mutasi satuan terkunci');
        $this->assertSame('Pensil 2B HB', $b->nama_baku, 'nama tetap boleh dibetulkan');
        $this->assertSame(10, $b->stok_saat_ini);
    }

    public function test_barang_yang_punya_mutasi_tetap_bisa_diubah_lewat_formulir(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Pensil 2B'])->assertSessionHasErrors('satuan');

        // Kolom satuan yang terkunci berstatus disabled, jadi browser tidak mengirimkannya.
        $this->isiStok($b, 10);
        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Pensil 2B', 'stok_minimum' => 5])->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame(5, $b->stok_minimum);
        $this->assertSame('Buah', $b->satuan);
    }

    public function test_satuan_pembelian_tambahan_maksimal_dua_dan_aturannya(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();

        $this->post(route('barang.satuan.tambah', $b), ['satuan_nama' => 'Lusin', 'faktor' => 12])->assertSessionHasNoErrors();
        $this->post(route('barang.satuan.tambah', $b), ['satuan_nama' => 'Dus', 'faktor' => 144])->assertSessionHasNoErrors();
        $this->post(route('barang.satuan.tambah', $b), ['satuan_nama' => 'Gros', 'faktor' => 288])->assertSessionHasErrors('satuan_nama');
        $this->assertSame(2, $b->satuanTambahan()->count());

        $this->post(route('barang.satuan.tambah', $b), ['satuan_nama' => 'lusin', 'faktor' => 12])->assertSessionHasErrors('satuan_nama');
        $this->post(route('barang.satuan.tambah', $b), ['satuan_nama' => 'buah', 'faktor' => 2])->assertSessionHasErrors('satuan_nama');
        $this->post(route('barang.satuan.tambah', $b), ['satuan_nama' => 'Kodi', 'faktor' => 1])->assertSessionHasErrors('faktor');

        $lusin = SatuanBarang::query()->where('nama', 'Lusin')->firstOrFail();
        $lain = $this->barang(['kode' => '1010301001000002', 'nama_baku' => 'Penghapus']);
        $this->delete(route('barang.satuan.hapus', [$lain, $lusin]))->assertNotFound();
        $this->delete(route('barang.satuan.hapus', [$b, $lusin]))->assertSessionHas('sukses');
        $this->assertSame(1, $b->satuanTambahan()->count());
    }

    public function test_nonaktifkan_hanya_bila_stok_nol(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        $this->isiStok($b, 5);

        $this->post(route('barang.toggle', $b))->assertSessionHas('galat');
        $this->assertTrue($b->fresh()->aktif);

        $kosong = $this->barang(['kode' => '1010301001000002', 'nama_baku' => 'Penghapus']);
        $this->post(route('barang.toggle', $kosong))->assertSessionHas('sukses');
        $this->assertFalse($kosong->fresh()->aktif);
        $this->assertNull($kosong->fresh()->nama_kunci, 'barang nonaktif tidak memegang nama');
        $this->post(route('barang.toggle', $kosong))->assertSessionHas('sukses');
        $this->assertTrue($kosong->fresh()->aktif);
    }

    public function test_stok_tidak_bisa_diubah_lewat_formulir_barang(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        $this->isiStok($b, 5);

        $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Pensil 2B', 'satuan' => 'Buah', 'stok_saat_ini' => 999, 'stok_minimum' => 3]);
        $this->assertSame(5, $b->fresh()->stok_saat_ini);
        $this->assertSame(3, $b->fresh()->stok_minimum);

        $b->fill(['stok_saat_ini' => 777]);
        $this->assertSame(5, $b->stok_saat_ini, 'stok_saat_ini tidak boleh diisi massal');
    }

    public function test_operator_dan_bendahara_tidak_boleh_menulis_master(): void
    {
        $b = $this->barang();
        foreach ([Peran::OPERATOR, Peran::BENDAHARA, Peran::PPK, Peran::PIMPINAN] as $peran) {
            $this->actingAs($this->user($peran));
            $this->post(route('barang.simpan'), ['nama_baku' => 'X', 'satuan' => 'Buah'])->assertForbidden();
            $this->put(route('barang.perbarui', $b), ['nama_baku' => 'Y', 'satuan' => 'Buah'])->assertForbidden();
            $this->post(route('barang.toggle', $b))->assertForbidden();
            $this->post(route('pegawai.simpan'), ['nama' => 'Z'])->assertForbidden();
        }
        $this->assertSame('Pensil 2B', $b->fresh()->nama_baku);
    }

    public function test_pencarian_barang_untuk_layar_keluar_dan_masuk(): void
    {
        $this->actingAs($this->user());
        $aktif = $this->barang(['nama_baku' => 'Pensil 2B Faber']);
        $this->isiStok($aktif, 4);
        $this->barang(['kode' => '1010301001000002', 'nama_baku' => 'Pensil Warna', 'aktif' => false]);

        $keluar = $this->getJson(route('api.barang.cari', ['q' => 'pensil']))->assertOk()->json();
        $this->assertCount(1, $keluar, 'Barang Keluar hanya menampilkan barang aktif');
        $this->assertSame(4, $keluar[0]['stok']);

        $masuk = $this->getJson(route('api.barang.cari_masuk', ['q' => 'pensil']))->assertOk()->json();
        $this->assertCount(2, $masuk, 'Barang Masuk menampilkan juga yang nonaktif');
        $this->assertSame([], $this->getJson(route('api.barang.cari', ['q' => 'p']))->json(), 'kurang dari 2 huruf: kosong');
        $this->assertSame([], $this->getJson(route('api.barang.cari', ['q' => '%%']))->json(), 'tanda % bukan pola LIKE');
    }

    // ---------- Pegawai ----------

    public function test_pegawai_tambah_ubah_dan_nonaktifkan(): void
    {
        $this->actingAs($this->user());

        $this->post(route('pegawai.simpan'), ['nama' => '  Siti   Rahma ', 'nip' => '199001012015012001', 'unit_kerja' => 'Statistik Sosial'])
            ->assertSessionHasNoErrors();
        $p = Pegawai::query()->firstOrFail();
        $this->assertSame('Siti   Rahma', $p->nama, 'spasi ujung dibuang, spasi tengah dibiarkan');

        $this->put(route('pegawai.perbarui', $p), ['nama' => 'Siti Rahma', 'unit_kerja' => 'Neraca'])->assertSessionHasNoErrors();
        $this->assertSame('Neraca', $p->fresh()->unit_kerja);
        $this->assertNull($p->fresh()->nip, 'kolom yang dikosongkan menjadi NULL');

        $this->post(route('pegawai.toggle', $p));
        $this->assertFalse($p->fresh()->aktif);
        $this->post(route('pegawai.simpan'), ['nama' => ''])->assertSessionHasErrors('nama');
        $this->assertTrue(JejakAudit::query()->where('objek_tipe', 'pegawai')->where('aksi', 'nonaktifkan')->exists());
    }

    public function test_impor_tempel_pegawai_melewati_nama_yang_sudah_ada(): void
    {
        $this->actingAs($this->user());
        Pegawai::query()->create(['nama' => 'Budi Santoso']);

        $daftar = "Budi Santoso\t1985\tUmum\n\nAndi Pratama|198801012012011001|Produksi|Statistisi\r\nCitra Dewi;;Distribusi\n   \nAndi Pratama|dobel";
        $this->post(route('pegawai.impor'), ['daftar' => $daftar])->assertSessionHasNoErrors()
            ->assertSessionHas('sukses', '2 pegawai ditambahkan, 2 dilewati karena nama sudah ada.');

        $andi = Pegawai::query()->where('nama', 'Andi Pratama')->firstOrFail();
        $this->assertSame('Statistisi', $andi->jabatan);
        $citra = Pegawai::query()->where('nama', 'Citra Dewi')->firstOrFail();
        $this->assertNull($citra->nip);
        $this->assertSame('Distribusi', $citra->unit_kerja);
        $this->assertSame(3, Pegawai::query()->count());

        $this->post(route('pegawai.impor'), ['daftar' => ''])->assertSessionHasErrors('daftar');
    }

    // ---------- Pengguna ----------

    public function test_admin_membuat_dan_mengubah_pengguna(): void
    {
        $this->actingAs($this->user(Peran::ADMIN));

        $this->post(route('pengguna.simpan'), ['name' => 'Rina', 'username' => 'Rina_S', 'role' => Peran::BENDAHARA, 'password' => 'sandi12345'])
            ->assertSessionHasNoErrors();
        $rina = User::query()->where('username', 'rina_s')->firstOrFail();
        $this->assertSame(Peran::BENDAHARA, $rina->role);
        $this->assertNotSame('sandi12345', $rina->getRawOriginal('password'));

        $this->post(route('pengguna.simpan'), ['name' => 'Rina Dua', 'username' => 'rina_s', 'role' => Peran::PPK, 'password' => 'sandi12345'])
            ->assertSessionHasErrors('username');
        $this->post(route('pengguna.simpan'), ['name' => 'X', 'username' => 'xx', 'role' => 'superuser', 'password' => 'sandi12345'])
            ->assertSessionHasErrors('role');
        $this->post(route('pengguna.simpan'), ['name' => 'X', 'username' => 'xx', 'role' => Peran::PPK, 'password' => 'pendek'])
            ->assertSessionHasErrors('password');

        $this->put(route('pengguna.perbarui', $rina), ['name' => 'Rina S.', 'role' => Peran::PPK, 'password' => ''])
            ->assertSessionHasNoErrors();
        $rina->refresh();
        $this->assertSame(Peran::PPK, $rina->role);
        $this->assertFalse($rina->aktif, 'kotak aktif tidak dicentang = dinonaktifkan');

        $this->put(route('pengguna.perbarui', $rina), ['name' => 'Rina S.', 'role' => Peran::PPK, 'aktif' => '1', 'password' => 'baru-sekali-123']);
        $this->assertTrue($rina->fresh()->aktif);
        $this->assertTrue(Hash::check('baru-sekali-123', $rina->fresh()->getRawOriginal('password')));
    }

    public function test_admin_aktif_terakhir_tidak_bisa_dinonaktifkan_atau_diturunkan(): void
    {
        $admin = $this->user(Peran::ADMIN);
        $this->actingAs($admin);

        $this->put(route('pengguna.perbarui', $admin), ['name' => 'Admin', 'role' => Peran::ADMIN])->assertSessionHas('galat');
        $this->put(route('pengguna.perbarui', $admin), ['name' => 'Admin', 'role' => Peran::PENGURUS, 'aktif' => '1'])->assertSessionHas('galat');
        $this->assertSame(Peran::ADMIN, $admin->fresh()->role);
        $this->assertTrue($admin->fresh()->aktif);

        $kedua = User::query()->create(['name' => 'Admin 2', 'username' => 'admin2', 'email' => 'a2@simba.local', 'password' => 'rahasia123', 'role' => Peran::ADMIN, 'aktif' => true]);
        $this->put(route('pengguna.perbarui', $kedua), ['name' => 'Admin 2', 'role' => Peran::PENGURUS, 'aktif' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(Peran::PENGURUS, $kedua->fresh()->role, 'dengan admin lain, penurunan peran boleh');
    }

    public function test_hanya_admin_mengelola_pengguna_pengaturan_dan_audit(): void
    {
        $this->actingAs($this->user(Peran::PENGURUS));

        $this->get(route('pengguna.index'))->assertForbidden();
        $this->post(route('pengguna.simpan'), ['name' => 'X', 'username' => 'x1', 'role' => Peran::ADMIN, 'password' => 'sandi12345'])->assertForbidden();
        $this->get(route('pengaturan.edit'))->assertForbidden();
        $this->get(route('audit.index'))->assertForbidden();
        $this->get(route('cadangan.index'))->assertForbidden();
        $this->assertSame(1, User::query()->count());
    }

    // ---------- Pengaturan ----------

    private function dataPengaturan(array $o = []): array
    {
        return $o + [
            'instansi_baris1' => 'BADAN PUSAT STATISTIK', 'instansi_baris2' => 'KABUPATEN PANGKAJENE DAN KEPULAUAN',
            'kota_ttd' => 'Pangkajene', 'admin_gudang_nama' => 'Hj. Nurhayati', 'admin_gudang_nip' => '197001011995032001',
            'permintaan_bawaan' => 'ATK', 'pola_nomor_keluar' => '{no}/NPB/{tahun}', 'pola_nomor_bst' => 'BAST/B-{n}/7309/KA.040/{tahun}',
            'tampilkan_nomor_nota' => '1',
        ];
    }

    public function test_pengaturan_disimpan_dan_tampil_di_formulir(): void
    {
        $this->actingAs($this->user(Peran::ADMIN));

        $this->put(route('pengaturan.perbarui'), $this->dataPengaturan(['admin_gudang_nama' => 'Hj. Nurhayati']))
            ->assertSessionHasNoErrors()->assertSessionHas('sukses');
        $this->get(route('pengaturan.edit'))->assertOk()->assertSee('Hj. Nurhayati');
        $this->assertSame('197001011995032001', Pengaturan::ambil('admin_gudang_nip'));
    }

    public function test_pola_nomor_wajib_memuat_penanda_dan_nomor_bst_tidak_boleh_mundur(): void
    {
        $this->actingAs($this->user(Peran::ADMIN));

        $this->put(route('pengaturan.perbarui'), $this->dataPengaturan(['pola_nomor_keluar' => 'NPB/{tahun}']))->assertSessionHasErrors('pola_nomor_keluar');
        $this->put(route('pengaturan.perbarui'), $this->dataPengaturan(['pola_nomor_bst' => 'BAST/{tahun}']))->assertSessionHasErrors('pola_nomor_bst');

        $tahun = (int) now()->format('Y');
        $this->put(route('pengaturan.perbarui'), $this->dataPengaturan(['nomor_bst_terakhir' => 270]))->assertSessionHasNoErrors();
        $this->assertSame(270, (int) DB::table('penomoran')->where('jenis', 'bst')->where('tahun', $tahun)->value('terakhir'));

        $this->put(route('pengaturan.perbarui'), $this->dataPengaturan(['nomor_bst_terakhir' => 100]))->assertSessionHasErrors('nomor_bst_terakhir');
        $this->assertSame(270, (int) DB::table('penomoran')->where('jenis', 'bst')->where('tahun', $tahun)->value('terakhir'));
    }
}
