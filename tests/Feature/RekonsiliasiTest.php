<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\Rekonsiliasi;
use App\Models\RekonsiliasiBaris;
use App\Models\User;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\MembuatXlsxUc;
use Tests\TestCase;

class RekonsiliasiTest extends TestCase
{
    use MembuatXlsxUc;
    use RefreshDatabase;

    private function user(string $role = Peran::OPERATOR): User
    {
        return User::query()->create([
            'name' => 'Uji ' . $role, 'username' => 'uji_' . $role, 'email' => "uji_{$role}@simba.local",
            'password' => 'rahasia123', 'role' => $role, 'aktif' => true,
        ]);
    }

    private function siapkanStok(): void
    {
        $a = Barang::query()->create(['kode' => '1010301001000001', 'nama_baku' => 'Pensil 2B', 'satuan' => 'Buah']);
        $b = Barang::query()->create(['kode' => '1010301001000002', 'nama_baku' => 'Spidol Permanen', 'satuan' => 'Buah']);
        DB::transaction(function () use ($a, $b) {
            app(StokService::class)->catat($a, 'saldo_awal', 10, '2026-12-01');
            app(StokService::class)->catat($b, 'saldo_awal', 5, '2026-12-01');
        });
    }

    private function unggah()
    {
        $isi = $this->isiXlsxUc([
            ['1010301001000001', 'Pensil 2B', 'Buah', 10],          // cocok
            ['1010301001000002', 'Spidol Permanen', 'Buah', 7],     // selisih: SIMBA 5, SAKTI 7
            ['1010301001000009', 'Barang Hanya SAKTI', 'Buah', 4],  // belum ada di SIMBA
            ['1010301001000010', 'Barang Nol', 'Buah', 0],
        ], '04/12/2026');

        return $this->post(route('rekon.unggah'), [
            'berkas' => UploadedFile::fake()->createWithContent('UC_uji.xlsx', $isi),
        ]);
    }

    public function test_membandingkan_uc_dengan_stok_simba(): void
    {
        $this->actingAs($this->user());
        $this->siapkanStok();

        $this->unggah()->assertSessionHasNoErrors();

        $r = Rekonsiliasi::query()->firstOrFail();
        $this->assertSame('2026-12-04', $r->tanggal_acuan->toDateString(), 'tanggal acuan diambil dari tanggal cetak UC');
        $this->assertSame(1, $r->jumlah_cocok);
        $this->assertSame(1, $r->jumlah_selisih);
        $this->assertSame(1, $r->jumlah_hanya_sakti);
        $this->assertSame(1, $r->jumlah_nol);
        $selisih = RekonsiliasiBaris::query()->where('status', 'selisih')->firstOrFail();
        $this->assertSame(-2, (int) $selisih->selisih);
    }

    public function test_catatan_disimpan_lalu_terkunci_setelah_selesai(): void
    {
        $this->actingAs($this->user());
        $this->siapkanStok();
        $this->unggah();
        $r = Rekonsiliasi::query()->firstOrFail();
        $baris = RekonsiliasiBaris::query()->where('status', 'selisih')->firstOrFail();

        $this->post(route('rekon.catatan', $r), ['catatan' => [$baris->id => 'menunggu hitung fisik']])->assertSessionHasNoErrors();
        $this->assertSame('menunggu hitung fisik', $baris->fresh()->catatan);

        $this->post(route('rekon.selesai', $r));
        $this->assertSame('selesai', $r->fresh()->status);

        $this->post(route('rekon.catatan', $r), ['catatan' => [$baris->id => 'diubah lagi']])->assertSessionHas('galat');
        $this->assertSame('menunggu hitung fisik', $baris->fresh()->catatan);
    }

    public function test_ekspor_excel_dan_pdf(): void
    {
        $this->actingAs($this->user());
        $this->siapkanStok();
        $this->unggah();
        $r = Rekonsiliasi::query()->firstOrFail();

        $excel = $this->get(route('rekon.excel', $r));
        $excel->assertOk();
        $this->assertSame('PK', substr($excel->getContent(), 0, 2));
        $this->get(route('rekon.pdf', $r))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_bendahara_tidak_boleh_membuka_rekonsiliasi(): void
    {
        $this->actingAs($this->user(Peran::BENDAHARA));

        $this->get(route('rekon.index'))->assertForbidden();
    }
}
