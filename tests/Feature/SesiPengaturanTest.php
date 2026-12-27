<?php

namespace Tests\Feature;

use App\Models\Pengaturan;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** Waktu habis sesi diatur Admin di Pengaturan (PRD), dengan batas 5 sampai 1440 menit. */
class SesiPengaturanTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private function simpan(array $tambahan = [])
    {
        $this->actingAs($this->penggunaDengan(Peran::ADMIN));

        return $this->put(route('pengaturan.perbarui'), $tambahan + [
            'instansi_baris1' => 'BADAN PUSAT STATISTIK', 'instansi_baris2' => 'KABUPATEN PANGKAJENE DAN KEPULAUAN', 'kota_ttd' => 'Pangkajene',
            'pola_nomor_keluar' => '{no}/NPB/{tahun}', 'pola_nomor_bst' => 'BAST/B-{n}/7309/KA.040/{tahun}',
        ]);
    }

    public function test_tanpa_pengaturan_memakai_nilai_env(): void
    {
        config(['session.lifetime' => 120]);
        $this->get(route('login'))->assertOk();

        $this->assertSame(120, config('session.lifetime'));
    }

    public function test_nilai_dari_pengaturan_dipakai_pada_permintaan_berikutnya(): void
    {
        config(['session.lifetime' => 120]);
        $this->simpan(['sesi_menit' => '30'])->assertSessionHasNoErrors();
        $this->assertSame('30', Pengaturan::ambil('sesi_menit'));

        config(['session.lifetime' => 120]); // simulasi proses baru yang memuat bawaan .env
        $this->app['auth']->forgetGuards(); // sebagai tamu
        $this->get(route('login'))->assertOk()->assertSee('Sesi berakhir otomatis bila tidak dipakai 30 menit.');
        $this->assertSame(30, config('session.lifetime'));
    }

    public function test_kosong_mengembalikan_ke_nilai_env(): void
    {
        $this->simpan(['sesi_menit' => '45'])->assertSessionHasNoErrors();
        $this->simpan(['sesi_menit' => ''])->assertSessionHasNoErrors();
        $this->assertSame('', Pengaturan::ambil('sesi_menit'));

        config(['session.lifetime' => 120]);
        $this->app['auth']->forgetGuards();
        $this->get(route('login'))->assertOk()->assertSee('tidak dipakai 120 menit');
    }

    public function test_di_luar_batas_atau_bukan_angka_ditolak_dan_tidak_menyimpan(): void
    {
        foreach (['4', '1441', '0', '-10', 'abc', '30,5'] as $salah) {
            $this->simpan(['sesi_menit' => $salah])->assertSessionHasErrors('sesi_menit');
        }
        $this->assertSame('', Pengaturan::ambil('sesi_menit'));

        $this->simpan(['sesi_menit' => '5'])->assertSessionHasNoErrors();
        $this->simpan(['sesi_menit' => '1440'])->assertSessionHasNoErrors();
        $this->assertSame('1440', Pengaturan::ambil('sesi_menit'));
    }

    public function test_menyimpan_pengaturan_lain_tanpa_kolom_sesi_tidak_merusak(): void
    {
        $this->simpan(['sesi_menit' => '60']);
        $this->simpan(['admin_gudang_nama' => 'Hj. Nurhayati'])->assertSessionHasNoErrors();

        $this->assertSame('Hj. Nurhayati', Pengaturan::ambil('admin_gudang_nama'));
        $this->assertSame('', Pengaturan::ambil('sesi_menit'), 'kolom yang tidak dikirim berarti dikosongkan, seperti kotak centang lain');
    }

    public function test_formulir_pengaturan_menampilkan_kolom_dan_hanya_admin(): void
    {
        $this->simpan(['sesi_menit' => '90'])->assertSessionHasNoErrors();
        $this->get(route('pengaturan.edit'))->assertOk()->assertSee('Waktu habis sesi')->assertSee('value="90"', false);

        $this->actingAs($this->penggunaDengan());
        $this->put(route('pengaturan.perbarui'), ['sesi_menit' => '10'])->assertForbidden();
        $this->assertSame('90', Pengaturan::ambil('sesi_menit'));
    }

    public function test_middleware_berjalan_sebelum_mulai_sesi(): void
    {
        $grup = $this->app['router']->getMiddlewareGroups()['web'];

        $this->assertSame(\App\Http\Middleware\AturSesi::class, $grup[0], 'paling awal pada grup web');
        $this->assertLessThan(array_search(\Illuminate\Session\Middleware\StartSession::class, $grup, true), array_search(\App\Http\Middleware\AturSesi::class, $grup, true));
        $this->assertSame(1, count(array_keys($grup, \App\Http\Middleware\AturSesi::class, true)), 'tidak terpasang ganda');
    }

    public function test_middleware_tidak_gagal_bila_database_atau_tabel_tidak_tersedia(): void
    {
        // Tanpa DDL (yang akan melepas transaksi tes): koneksi dibuat tidak valid agar setiap kueri melempar galat.
        Pengaturan::simpan([]); // buang cache statis
        $asli = config('database.default');
        config(['database.default' => 'koneksi-tidak-ada', 'session.lifetime' => 120]);
        try {
            $hasil = (new \App\Http\Middleware\AturSesi())->handle(\Illuminate\Http\Request::create('/login'), fn () => response('ok'));
        } finally {
            config(['database.default' => $asli]);
        }

        $this->assertSame('ok', $hasil->getContent(), 'permintaan tetap berjalan');
        $this->assertSame(120, config('session.lifetime'), 'memakai nilai .env');
    }
}
