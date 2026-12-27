<?php

namespace Tests\Feature;

use App\Models\JejakAudit;
use App\Models\User;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Alur masuk/keluar dan ganti kata sandi dengan kata sandi sungguhan (bukan actingAs). */
class AutentikasiTest extends TestCase
{
    use RefreshDatabase;

    private function akun(array $o = []): User
    {
        return User::query()->create($o + [
            'name' => 'Budi', 'username' => 'budi', 'email' => 'budi@simba.local',
            'password' => 'rahasia123', 'role' => Peran::PENGURUS, 'aktif' => true,
        ]);
    }

    /** Galat sesi bisa berbentuk objek atau larik tergantung kapan dibaca; ambil pesan pertama untuk satu kolom. */
    private function pesanGalat(string $kolom): string
    {
        $e = session('errors');

        return (string) (is_array($e) ? ($e['default']['messages'][$kolom][0] ?? '') : $e?->first($kolom));
    }

    public function test_kata_sandi_tersimpan_sebagai_hash_bukan_teks_biasa(): void
    {
        $u = $this->akun();

        $this->assertNotSame('rahasia123', $u->getRawOriginal('password'));
        $this->assertTrue(Hash::check('rahasia123', $u->getRawOriginal('password')));
    }

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('stok.index'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Username');
    }

    public function test_masuk_dengan_kata_sandi_benar_lalu_keluar(): void
    {
        $u = $this->akun();

        $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'rahasia123'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($u);
        $this->assertTrue(JejakAudit::query()->where('aksi', 'masuk')->where('objek_id', $u->id)->exists(), 'masuk tercatat di jejak audit');

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(JejakAudit::query()->where('aksi', 'keluar')->where('objek_id', $u->id)->exists());
    }

    public function test_tidak_ada_ingat_saya_sesi_harus_habis_saat_tidak_aktif(): void
    {
        $u = $this->akun();

        $this->get(route('login'))->assertOk()->assertDontSee('Ingat saya')->assertSee('Sesi berakhir otomatis');
        $r = $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'rahasia123', 'ingat' => '1']);
        $r->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($u);
        $this->assertEmpty(
            array_filter($r->headers->getCookies(), fn ($c) => str_starts_with($c->getName(), 'remember_')),
            'tidak boleh ada cookie ingat-saya, walau dikirim lewat permintaan buatan',
        );
        $this->assertEmpty($u->fresh()->getRememberToken(), 'token ingat-saya tidak dibuat');
    }

    public function test_lima_percobaan_gagal_mengunci_sementara_walau_sandi_kemudian_benar(): void
    {
        $this->akun();

        for ($i = 1; $i <= 5; $i++) {
            $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'salah' . $i])
                ->assertSessionHasErrors('username');
            $this->assertStringContainsString('Username atau kata sandi salah', $this->pesanGalat('username'));
        }

        $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'rahasia123'])->assertSessionHasErrors('username');
        $this->assertStringContainsString('Terlalu banyak percobaan', $this->pesanGalat('username'));
        $this->assertGuest();
        $this->assertSame(1, JejakAudit::query()->where('aksi', 'login_dikunci')->count(), 'penguncian dicatat sekali, bukan setiap percobaan');

        $this->travel(16)->minutes();
        $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'rahasia123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_penguncian_hanya_untuk_kombinasi_username_dan_ip_yang_sama(): void
    {
        $this->akun();
        $this->akun(['name' => 'Siti', 'username' => 'siti', 'email' => 'siti@simba.local']);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'salah']);
        }

        // Akun lain dari IP yang sama tidak terkunci (kantor berbagi satu IP).
        $this->post(route('login.proses'), ['username' => 'siti', 'password' => 'rahasia123'])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));
        // Akun yang sama dari IP lain juga tidak terkunci (pemilik sah tidak ikut terhukum).
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.8.7'])
            ->post(route('login.proses'), ['username' => 'budi', 'password' => 'rahasia123'])->assertRedirect(route('dashboard'));
        // Huruf besar/kecil username tidak bisa dipakai menghindari penguncian (kembali ke IP semula).
        $this->post(route('logout'));
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post(route('login.proses'), ['username' => 'BUDI', 'password' => 'rahasia123']);
        $this->assertStringContainsString('Terlalu banyak percobaan', $this->pesanGalat('username'));
    }

    public function test_login_berhasil_mengosongkan_hitungan_gagal(): void
    {
        $this->akun();
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'salah']);
        }
        $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'rahasia123'])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'salah']);
        }
        $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'rahasia123'])->assertRedirect(route('dashboard'));
    }

    public function test_kata_sandi_salah_ditolak(): void
    {
        $this->akun();

        $this->from(route('login'))->post(route('login.proses'), ['username' => 'budi', 'password' => 'salah-salah'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_akun_nonaktif_tidak_bisa_masuk(): void
    {
        $this->akun(['aktif' => false]);

        $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'rahasia123'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_akun_yang_dinonaktifkan_saat_masuk_langsung_ditolak_di_halaman_berperan(): void
    {
        $u = $this->akun();
        $this->actingAs($u);
        $u->aktif = false;
        $u->save();

        $this->get(route('barang.baru'))->assertForbidden();
    }

    public function test_ganti_kata_sandi_butuh_sandi_lama_yang_benar(): void
    {
        $u = $this->akun();
        $this->actingAs($u);

        $this->from(route('akun.sandi'))->put(route('akun.sandi.ubah'), [
            'sandi_lama' => 'bukan-sandi-lama', 'sandi_baru' => 'baru12345', 'sandi_baru_confirmation' => 'baru12345',
        ])->assertSessionHasErrors('sandi_lama');
        $this->assertTrue(Hash::check('rahasia123', $u->fresh()->getRawOriginal('password')));

        $this->put(route('akun.sandi.ubah'), [
            'sandi_lama' => 'rahasia123', 'sandi_baru' => 'pendek', 'sandi_baru_confirmation' => 'pendek',
        ])->assertSessionHasErrors('sandi_baru');

        $this->put(route('akun.sandi.ubah'), [
            'sandi_lama' => 'rahasia123', 'sandi_baru' => 'baru12345', 'sandi_baru_confirmation' => 'baru12345',
        ])->assertSessionHasNoErrors()->assertSessionHas('sukses');
        $this->assertTrue(Hash::check('baru12345', $u->fresh()->getRawOriginal('password')));
        $this->assertTrue(JejakAudit::query()->where('aksi', 'ganti_sandi')->exists());

        $this->post(route('logout'));
        $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'rahasia123'])->assertSessionHasErrors('username');
        $this->post(route('login.proses'), ['username' => 'budi', 'password' => 'baru12345'])->assertRedirect(route('dashboard'));
    }
}
