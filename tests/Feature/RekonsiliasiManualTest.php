<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\JejakAudit;
use App\Models\Rekonsiliasi;
use App\Models\RekonsiliasiBaris;
use App\Models\SatuanBarang;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** FR-61: saldo SAKTI diketik sendiri, tanpa berkas UC. */
class RekonsiliasiManualTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private function stok(string $kode, string $nama, int $jumlah, string $tanggal, string $satuan = 'Buah'): Barang
    {
        $b = Barang::query()->create(['kode' => $kode, 'nama_baku' => $nama, 'satuan' => $satuan]);
        DB::transaction(fn () => app(StokService::class)->catat($b, 'saldo_awal', $jumlah, $tanggal));

        return $b;
    }

    private function kirim(string $daftar, bool $lengkap = false, ?string $tanggal = null)
    {
        return $this->post(route('rekon.manual'), array_filter([
            'tanggal_acuan' => $tanggal ?? now()->toDateString(), 'daftar' => $daftar, 'lengkap' => $lengkap ? '1' : null,
        ], fn ($v) => $v !== null));
    }

    private function bantu(): array
    {
        $this->actingAs($this->penggunaDengan());
        $a = $this->stok('1010301001000001', 'Pensil 2B', 10, '2026-01-02');
        $b = $this->stok('1010301001000002', 'Spidol Papan Tulis', 5, '2026-01-02');
        $c = $this->stok('1010301001000003', 'Map Folio', 3, '2026-01-02');

        return [$a, $b, $c];
    }

    public function test_daftar_sebagian_hanya_membandingkan_yang_diketik(): void
    {
        $this->bantu();

        $this->kirim("Pensil 2B ; 10 ; Buah\nSpidol Papan Tulis ; 7\nBarang Gaib ; 4 ; Pak")->assertSessionHasNoErrors();

        $rekon = Rekonsiliasi::query()->firstOrFail();
        $this->assertSame([1, 1, 1, 0], [$rekon->jumlah_cocok, $rekon->jumlah_selisih, $rekon->jumlah_hanya_sakti, $rekon->jumlah_hanya_simba], 'Map Folio tidak diketik, jadi tidak dilaporkan');
        $this->assertSame('Input manual SAKTI (3 baris, sebagian barang)', $rekon->nama_file);
        $this->assertSame('draft', $rekon->status);

        $spidol = RekonsiliasiBaris::query()->where('rekonsiliasi_id', $rekon->id)->where('nama', 'Spidol Papan Tulis')->firstOrFail();
        $this->assertSame(['selisih', 7, 5, -2], [$spidol->status, $spidol->saldo_sakti, $spidol->saldo_simba, $spidol->selisih]);
        $gaib = RekonsiliasiBaris::query()->where('rekonsiliasi_id', $rekon->id)->where('nama', 'Barang Gaib')->firstOrFail();
        $this->assertSame(['hanya_sakti', null], [$gaib->status, $gaib->barang_id]);

        $audit = JejakAudit::query()->where('aksi', 'buat')->where('objek_tipe', 'rekonsiliasi')->firstOrFail();
        $this->assertSame('manual', $audit->sesudah['sumber']);
        $this->assertFalse($audit->sesudah['lengkap']);

        $this->get(route('rekon.show', $rekon))->assertOk()->assertSee('Spidol Papan Tulis')->assertSee('Input manual SAKTI');
        $this->get(route('rekon.pdf', $rekon))->assertOk();
        $this->get(route('rekon.excel', $rekon))->assertOk();
    }

    public function test_daftar_lengkap_melaporkan_barang_yang_tidak_disebut(): void
    {
        $this->bantu();

        $this->kirim("Pensil 2B ; 10\nSpidol Papan Tulis ; 5", true)->assertSessionHasNoErrors();

        $rekon = Rekonsiliasi::query()->firstOrFail();
        $this->assertSame([2, 0, 0, 1], [$rekon->jumlah_cocok, $rekon->jumlah_selisih, $rekon->jumlah_hanya_sakti, $rekon->jumlah_hanya_simba]);
        $this->assertSame('Input manual SAKTI (2 baris, daftar lengkap)', $rekon->nama_file);
        $this->assertSame('Map Folio', RekonsiliasiBaris::query()->where('status', 'hanya_simba')->firstOrFail()->nama);
    }

    public function test_tanggal_acuan_memakai_stok_pada_tanggal_itu(): void
    {
        [$a] = $this->bantu();
        DB::transaction(fn () => app(StokService::class)->catat($a->fresh(), 'penyesuaian', -4, '2026-03-10', null, null, 'rusak'));

        $this->kirim('Pensil 2B ; 10', false, '2026-02-01')->assertSessionHasNoErrors();
        $this->assertSame([1, 0], [Rekonsiliasi::query()->latest('id')->first()->jumlah_cocok, Rekonsiliasi::query()->latest('id')->first()->jumlah_selisih], 'sebelum penyesuaian stoknya 10');

        $this->kirim('Pensil 2B ; 10', false, '2026-04-01')->assertSessionHasNoErrors();
        $this->assertSame([0, 1], [Rekonsiliasi::query()->latest('id')->first()->jumlah_cocok, Rekonsiliasi::query()->latest('id')->first()->jumlah_selisih], 'sesudahnya stok 6 melawan 10');
    }

    public function test_satuan_pembelian_dikonversi_seperti_pada_impor_uc(): void
    {
        $this->actingAs($this->penggunaDengan());
        $b = $this->stok('1010301001000001', 'Pensil 2B', 72, '2026-01-02');
        SatuanBarang::query()->create(['barang_id' => $b->id, 'nama' => 'Lusin', 'faktor' => 12]);

        $this->kirim('Pensil 2B ; 6 ; Lusin')->assertSessionHasNoErrors();
        $this->assertSame(1, Rekonsiliasi::query()->firstOrFail()->jumlah_cocok, '6 Lusin = 72 Buah');

        $this->kirim('Pensil 2B ; 6 ; Dus')->assertSessionHasNoErrors();
        $this->assertSame(1, Rekonsiliasi::query()->latest('id')->firstOrFail()->jumlah_satuan_beda, 'Dus belum ada konversinya');
    }

    public function test_baris_bermasalah_ditolak_semuanya_dengan_nomor_baris(): void
    {
        $this->bantu();

        $this->kirim("Pensil 2B ; 10\nSpidol Papan Tulis ; banyak\nMap Folio\nPensil 2B ; 3")
            ->assertSessionHasErrors('daftar');
        $pesan = session('errors')->get('daftar');
        $this->assertStringContainsString('Baris 2:', $pesan[0]);
        $this->assertStringContainsString('Baris 3:', $pesan[1]);
        $this->assertStringContainsString('Baris 4:', $pesan[2]);
        $this->assertSame(0, Rekonsiliasi::query()->count(), 'satu galat membatalkan semuanya');

        $this->kirim("   \n  ")->assertSessionHasErrors('daftar');
        $this->kirim('Pensil 2B ; 10', false, now()->addDay()->toDateString())->assertSessionHasErrors('tanggal_acuan');
        $this->assertSame(0, Rekonsiliasi::query()->count());
    }

    public function test_hanya_sepuluh_galat_pertama_ditampilkan(): void
    {
        $this->bantu();

        $this->kirim(implode("\n", array_map(fn ($i) => "Barang {$i} ; x", range(1, 14))))->assertSessionHasErrors('daftar');
        $pesan = session('errors')->get('daftar');
        $this->assertCount(11, $pesan);
        $this->assertStringContainsString('Dan 4 baris lain', $pesan[10]);
    }

    public function test_hak_akses_dan_tampilan_kartu_input(): void
    {
        $this->bantu();
        $this->actingAs($this->penggunaDengan(Peran::OPERATOR));
        $this->get(route('rekon.index'))->assertOk()->assertSee('Atau ketik saldo SAKTI sendiri')->assertSee('name="daftar"', false);
        $this->kirim('Pensil 2B ; 10')->assertSessionHasNoErrors();

        foreach ([Peran::BENDAHARA, Peran::PPK, Peran::PIMPINAN] as $peran) {
            $this->actingAs($this->penggunaDengan($peran));
            $this->kirim('Pensil 2B ; 10')->assertForbidden();
        }
        $this->actingAs($this->penggunaDengan(Peran::PIMPINAN));
        $this->get(route('rekon.index'))->assertOk()->assertDontSee('Atau ketik saldo SAKTI sendiri');
        $this->assertSame(1, Rekonsiliasi::query()->count());

        $this->app['auth']->forgetGuards();
        $this->kirim('Pensil 2B ; 10')->assertRedirect(route('login'));
    }
}
