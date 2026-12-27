<?php

namespace Tests\Feature;

use App\Models\BarangMasuk;
use App\Models\JejakAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** FR-30: referensi kontrak dan PPK pada BST. Disimpan sebagai salinan di BST; tidak menyentuh stok. */
class ReferensiKontrakBstTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    public function test_bst_menyimpan_nomor_tanggal_kontrak_dan_ppk_serta_mencatatnya_di_audit(): void
    {
        $b = $this->barangKertas();

        $masuk = $this->terbitkanBst($b, [], [
            'kontrak_nomor' => '  027/KTR/PPK/2026 ', 'kontrak_tanggal' => '2026-11-02', 'kontrak_ppk' => 'Andi Mappa',
        ]);

        $masuk->refresh();
        $this->assertSame('027/KTR/PPK/2026', $masuk->kontrak_nomor);
        $this->assertSame('2026-11-02', $masuk->kontrak_tanggal->toDateString());
        $this->assertSame('Andi Mappa', $masuk->kontrak_ppk);
        $this->assertSame(5, $b->fresh()->stok_saat_ini, 'kontrak tidak mengubah cara stok dihitung');

        $audit = JejakAudit::query()->where('aksi', 'terbit')->where('objek_tipe', 'barang_masuk')->firstOrFail();
        $sesudah = is_array($audit->sesudah) ? $audit->sesudah : json_decode((string) $audit->sesudah, true);
        $this->assertSame('027/KTR/PPK/2026', $sesudah['kontrak_nomor']);
    }

    public function test_kontrak_opsional_bst_tanpa_kontrak_tetap_terbit(): void
    {
        $b = $this->barangKertas();

        $masuk = $this->terbitkanBst($b);

        $this->assertNull($masuk->kontrak_nomor);
        $this->assertNull($masuk->kontrak_tanggal);
        $this->assertNull($masuk->kontrak_ppk);
        $audit = JejakAudit::query()->where('aksi', 'terbit')->where('objek_tipe', 'barang_masuk')->firstOrFail();
        $sesudah = is_array($audit->sesudah) ? $audit->sesudah : json_decode((string) $audit->sesudah, true);
        $this->assertArrayNotHasKey('kontrak_nomor', $sesudah);
    }

    public function test_tanggal_atau_ppk_tanpa_nomor_kontrak_ditolak_dan_bst_tidak_terbit(): void
    {
        $b = $this->barangKertas();
        $this->actingAs($this->penggunaDengan());

        $this->post(route('masuk.store'), $this->dataBst($b, [], ['kontrak_tanggal' => '2026-11-02']))->assertSessionHasErrors('kontrak_nomor');
        $this->post(route('masuk.store'), $this->dataBst($b, [], ['kontrak_ppk' => 'Andi Mappa']))->assertSessionHasErrors('kontrak_nomor');
        $this->post(route('masuk.store'), $this->dataBst($b, [], ['kontrak_nomor' => 'K-1', 'kontrak_tanggal' => 'bukan-tanggal']))->assertSessionHasErrors('kontrak_tanggal');

        $this->assertSame(0, BarangMasuk::query()->count());
        $this->assertSame(0, $b->fresh()->stok_saat_ini);
    }

    public function test_kontrak_tampil_di_detail_dan_bisa_dicari_di_daftar_bst(): void
    {
        $b = $this->barangKertas();
        $masuk = $this->terbitkanBst($b, [], ['kontrak_nomor' => '027/KTR/PPK/2026', 'kontrak_tanggal' => '2026-11-02', 'kontrak_ppk' => 'Andi Mappa']);
        $lain = $this->terbitkanBst($b, [], ['no_nota' => 'FK-9']);

        $this->get(route('masuk.show', $masuk))->assertOk()->assertSee('027/KTR/PPK/2026')->assertSee('02/11/2026')->assertSee('Andi Mappa');
        $this->get(route('masuk.show', $lain))->assertOk()->assertDontSee('Kontrak');

        $this->get(route('masuk.index', ['q' => 'KTR/PPK']))->assertOk()->assertSee($masuk->nomor)->assertDontSee($lain->nomor);
    }

    public function test_salin_bst_untuk_koreksi_membawa_referensi_kontrak(): void
    {
        $b = $this->barangKertas();
        $asli = $this->terbitkanBst($b, [], ['kontrak_nomor' => '027/KTR/PPK/2026', 'kontrak_tanggal' => '2026-11-02', 'kontrak_ppk' => 'Andi Mappa']);

        $this->get(route('masuk.create', ['salin' => $asli->id]))->assertOk()
            ->assertSee('value="027/KTR/PPK/2026"', false)
            ->assertSee('value="2026-11-02"', false)
            ->assertSee('value="Andi Mappa"', false);
    }

    public function test_dokumen_bst_resmi_tetap_tercetak_tanpa_menambah_baris_kontrak(): void
    {
        $b = $this->barangKertas();
        $masuk = $this->terbitkanBst($b, [], ['kontrak_nomor' => '027/KTR/PPK/2026', 'kontrak_tanggal' => '2026-11-02', 'kontrak_ppk' => 'Andi Mappa']);

        // Tata letak BST kantor tidak diubah (kolom selisih nota juga tidak menambah kolom); referensi kontrak ada di halaman detail.
        $this->get(route('masuk.bst', $masuk))->assertOk()->assertDontSee('027/KTR/PPK/2026');
        $this->get(route('masuk.pdf', $masuk))->assertOk();
    }
}
