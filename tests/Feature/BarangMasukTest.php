<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\BarangMasuk;
use App\Models\SatuanBarang;
use App\Models\User;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BarangMasukTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = Peran::PENGURUS): User
    {
        return User::query()->create([
            'name' => 'Uji ' . $role,
            'username' => 'uji_' . $role,
            'email' => "uji_{$role}@simba.local",
            'password' => 'rahasia123',
            'role' => $role,
            'aktif' => true,
        ]);
    }

    private function barang(array $o = []): Barang
    {
        return Barang::query()->create($o + ['kode' => '1010301001000002', 'nama_baku' => 'VPKRT27-KK', 'satuan' => 'Set']);
    }

    /** @param array<int, array<string, mixed>> $baris */
    private function terbitkan(array $baris, array $header = [])
    {
        return $this->post(route('masuk.store'), array_merge([
            'tanggal' => now()->toDateString(),
            'penyedia_nama' => 'PT. Zandev Putra Andalas',
            'pihak1_jabatan' => 'Pemberi Barang',
            'pihak2_nama' => 'Syahruddin',
            'pihak2_alamat' => 'Jl. Sultan Hasanuddin No. 36',
            'pihak2_jabatan' => 'Staf Sub Bagian Umum',
            'baris' => $baris,
        ], $header));
    }

    public function test_bst_menambah_stok_memberi_nomor_dan_menghitung_nilai(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();

        $respon = $this->terbitkan([['barang_id' => $b->id, 'jumlah' => 57, 'satuan' => 'Set', 'harga_satuan' => 600]]);

        $bst = BarangMasuk::query()->firstOrFail();
        $respon->assertRedirect(route('masuk.show', $bst));
        $this->assertSame(57, $b->fresh()->stok_saat_ini);
        $this->assertSame('BAST/B-1/7309/KA.040/' . now()->format('Y'), $bst->nomor);
        $this->assertSame(34200.0, (float) $bst->rinci()->firstOrFail()->nilai);
    }

    public function test_nomor_bst_berlanjut_dari_nomor_terakhir_yang_diisi(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        DB::table('penomoran')->insert(['jenis' => 'bst', 'tahun' => (int) now()->format('Y'), 'terakhir' => 271]);

        $this->terbitkan([['barang_id' => $b->id, 'jumlah' => 1, 'satuan' => 'Set']]);

        $this->assertSame('BAST/B-272/7309/KA.040/' . now()->format('Y'), BarangMasuk::query()->firstOrFail()->nomor);
    }

    public function test_nomor_manual_dipakai_apa_adanya_dan_tidak_boleh_kembar(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        $baris = [['barang_id' => $b->id, 'jumlah' => 1, 'satuan' => 'Set']];

        $this->terbitkan($baris, ['nomor_manual' => 'BAST/B-271/7309/KA.040/2026']);
        $this->assertSame('BAST/B-271/7309/KA.040/2026', BarangMasuk::query()->firstOrFail()->nomor);

        $this->terbitkan($baris, ['nomor_manual' => 'BAST/B-271/7309/KA.040/2026'])->assertSessionHasErrors('nomor_manual');
        $this->assertSame(1, BarangMasuk::query()->count());
        $this->assertSame(1, $b->fresh()->stok_saat_ini);
    }

    public function test_konversi_satuan_menambah_stok_dalam_satuan_terkecil(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang(['kode' => '1010302001000015', 'nama_baku' => 'Kertas HVS A4', 'satuan' => 'Rim']);
        SatuanBarang::query()->create(['barang_id' => $b->id, 'nama' => 'Box', 'faktor' => 5]);

        $this->terbitkan([['barang_id' => $b->id, 'jumlah' => 10, 'satuan' => 'box']]);

        $this->assertSame(50, $b->fresh()->stok_saat_ini);
        $r = BarangMasuk::query()->firstOrFail()->rinci()->firstOrFail();
        $this->assertSame('Box', $r->satuan);
        $this->assertSame(5, (int) $r->faktor);
        $this->assertSame(50, (int) $r->jumlah_terkecil);
    }

    public function test_satuan_yang_belum_terdaftar_ditolak(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();

        $this->terbitkan([['barang_id' => $b->id, 'jumlah' => 3, 'satuan' => 'Dus']])->assertSessionHasErrors('baris');

        $this->assertSame(0, BarangMasuk::query()->count());
        $this->assertSame(0, $b->fresh()->stok_saat_ini);
    }

    public function test_barang_nonaktif_diaktifkan_lagi_saat_masuk(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang(['aktif' => false]);

        $this->terbitkan([['barang_id' => $b->id, 'jumlah' => 8, 'satuan' => 'Set']]);

        $this->assertTrue($b->fresh()->aktif);
        $this->assertSame(8, $b->fresh()->stok_saat_ini);
    }

    public function test_pembatalan_ditolak_bila_barangnya_sudah_dikeluarkan(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        $this->terbitkan([['barang_id' => $b->id, 'jumlah' => 10, 'satuan' => 'Set']]);
        $bst = BarangMasuk::query()->firstOrFail();
        DB::transaction(fn () => app(StokService::class)->catat($b, 'keluar', -4, now()->toDateString()));

        $this->post(route('masuk.batal', $bst), ['alasan' => 'jumlah salah'])->assertSessionHas('galat');

        $this->assertSame('terbit', $bst->fresh()->status);
        $this->assertSame(6, $b->fresh()->stok_saat_ini);
    }

    public function test_pembatalan_mengurangi_stok_dan_dokumen_tetap_tersimpan(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        $this->terbitkan([['barang_id' => $b->id, 'jumlah' => 10, 'satuan' => 'Set']]);
        $bst = BarangMasuk::query()->firstOrFail();

        $this->post(route('masuk.batal', $bst), ['alasan' => 'jumlah salah'])->assertSessionHasNoErrors();

        $this->assertSame('dibatalkan', $bst->fresh()->status);
        $this->assertSame(0, $b->fresh()->stok_saat_ini);
        $this->assertSame(1, BarangMasuk::query()->count());
    }

    public function test_bst_cetak_dan_pdf_dapat_dibuka(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        $this->terbitkan([['barang_id' => $b->id, 'jumlah' => 2, 'satuan' => 'Set', 'harga_satuan' => 600]]);
        $bst = BarangMasuk::query()->firstOrFail();

        $this->get(route('masuk.bst', $bst))->assertOk()->assertSee('BERITA ACARA SERAH TERIMA');
        $this->get(route('masuk.pdf', $bst))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_operator_sakti_boleh_menandai_tetapi_tidak_boleh_membuat_bst(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        $this->terbitkan([['barang_id' => $b->id, 'jumlah' => 2, 'satuan' => 'Set']]);
        $bst = BarangMasuk::query()->firstOrFail();

        $this->actingAs($this->user(Peran::OPERATOR));
        $this->get(route('masuk.create'))->assertForbidden();
        $this->post(route('masuk.sakti', $bst))->assertSessionHasNoErrors();

        $this->assertNotNull($bst->fresh()->diinput_sakti_pada);
    }
}
