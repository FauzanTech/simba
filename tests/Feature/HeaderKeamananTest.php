<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** Header keamanan dasar pada semua halaman, tanpa menimpa kebijakan yang lebih ketat milik controller. */
class HeaderKeamananTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private function adaHeaderDasar($respon): void
    {
        $respon->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
        $this->assertStringContainsString('camera=()', (string) $respon->headers->get('Permissions-Policy'));
    }

    public function test_halaman_tamu_dan_halaman_masuk_membawa_header_dasar(): void
    {
        $this->adaHeaderDasar($this->get(route('login')));
        $this->adaHeaderDasar($this->get(route('dashboard'))); // pengalihan ke login pun membawanya

        $this->actingAs($this->penggunaDengan());
        $this->adaHeaderDasar($this->get(route('dashboard'))->assertOk());
        $this->adaHeaderDasar($this->get(route('stok.index'))->assertOk());
    }

    public function test_ekspor_dan_pdf_juga_membawa_header(): void
    {
        $this->actingAs($this->penggunaDengan());
        $q = ['jenis' => 'stok'];

        $this->adaHeaderDasar($this->get(route('laporan.excel', $q))->assertOk());
        $this->adaHeaderDasar($this->get(route('laporan.pdf', $q))->assertOk());
    }

    public function test_hsts_hanya_lewat_https(): void
    {
        $http = $this->get(route('login'));
        $this->assertNull($http->headers->get('Strict-Transport-Security'));

        $https = $this->get('https://localhost/login');
        $this->assertStringStartsWith('max-age=', (string) $https->headers->get('Strict-Transport-Security'));
    }

    public function test_kebijakan_lebih_ketat_milik_controller_tidak_ditimpa(): void
    {
        Storage::fake('local');
        $b = $this->barangKertas();
        $masuk = $this->terbitkanBst($b);
        $jalur = (string) tempnam(sys_get_temp_dir(), 'img');
        imagepng(imagecreatetruecolor(10, 10), $jalur);
        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [new UploadedFile($jalur, 'foto.png', null, null, true)]])->assertSessionHasNoErrors();

        $r = $this->get(route('masuk.lampiran.unduh', [$masuk, $masuk->lampiran()->firstOrFail()]))->assertOk();
        $this->assertSame("default-src 'none'; style-src 'unsafe-inline'; sandbox", $r->headers->get('Content-Security-Policy'), 'CSP ketat gambar lampiran tetap');
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_middleware_terpasang_sekali_pada_grup_web(): void
    {
        $grup = $this->app['router']->getMiddlewareGroups()['web'];

        $this->assertSame(1, count(array_keys($grup, \App\Http\Middleware\HeaderKeamanan::class, true)));
        $this->assertLessThan(array_search(\Illuminate\Session\Middleware\StartSession::class, $grup, true), array_search(\App\Http\Middleware\HeaderKeamanan::class, $grup, true), 'membungkus sesi dan auth');
    }
}
