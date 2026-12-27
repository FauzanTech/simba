<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/**
 * Penyesuaian tampilan BST dengan foto BST kantor (IMG_3812, nomor B-271). Berkas Word aslinya belum ada,
 * jadi ukuran hanya perkiraan; yang dijaga di sini adalah isi dan pemenggalan baris yang terbaca dari foto.
 */
class BstSesuaiFotoTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    public function test_qty_di_dokumen_bst_polos_tanpa_pemisah_ribuan_seperti_di_foto(): void
    {
        $b = $this->barangKertas();
        $masuk = $this->terbitkanBst($b, ['jumlah' => 1050, 'satuan' => 'Rim']);

        $html = $this->get(route('masuk.bst', $masuk))->assertOk()->getContent();

        $this->assertStringContainsString('<td class="c">1050</td>', $html);
        $this->assertStringNotContainsString('<td class="c">1.050</td>', $html);
    }

    public function test_kolom_tabel_dan_urutannya_sesuai_foto(): void
    {
        $b = $this->barangKertas();
        $masuk = $this->terbitkanBst($b);

        $html = $this->get(route('masuk.bst', $masuk))->assertOk()->getContent();

        preg_match_all('#<th[^>]*>([^<]+)</th>#', $html, $m);
        $this->assertSame(['NO', 'Description', 'Qty', 'Satuan', 'Jumlah', 'Keterangan'], $m[1]);
        $this->assertStringContainsString('BERITA ACARA SERAH TERIMA', $html);
        $this->assertStringContainsString('Demikian Berita Acara Serah Terima Barang ini dibuat dan ditandatangani oleh kedua', $html);
        $this->assertStringContainsString('Pihak Kedua', $html);
        $this->assertStringContainsString('Penerima Barang', $html);
    }

    public function test_angka_jumlah_tidak_dibungkus_ke_baris_kedua(): void
    {
        $b = $this->barangKertas();
        $masuk = $this->terbitkanBst($b);

        $html = $this->get(route('masuk.bst', $masuk))->assertOk()->getContent();

        $this->assertStringContainsString('table.barang td.c { text-align: center; white-space: nowrap; }', $html);
        $this->get(route('masuk.pdf', $masuk))->assertOk();
    }
}
