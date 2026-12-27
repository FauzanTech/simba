<?php

namespace Tests\Feature;

use App\Models\BarangMasuk;
use App\Models\BarangMasukRinci;
use App\Models\JejakAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** FR-32: selisih nota vs fisik pada BST, di dokumen BST dan di laporan. */
class SelisihNotaTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    public function test_nota_10_box_fisik_9_box_stok_sesuai_fisik_dan_selisih_tercatat(): void
    {
        $b = $this->barangKertas();

        $masuk = $this->terbitkanBst($b, ['jumlah_nota' => 10, 'jumlah' => 9, 'satuan' => 'Box', 'keterangan' => '1 box basah kena hujan'], ['no_nota' => 'FK-001']);

        $r = BarangMasukRinci::query()->where('barang_masuk_id', $masuk->id)->firstOrFail();
        $this->assertSame([10, 9, -1, 45], [$r->jumlah_nota, $r->jumlah, $r->selisih, $r->jumlah_terkecil]);
        $this->assertSame(45, $b->fresh()->stok_saat_ini, 'stok mengikuti fisik: 9 box x 5 = 45 rim');

        $audit = JejakAudit::query()->where('aksi', 'terbit')->where('objek_tipe', 'barang_masuk')->firstOrFail();
        $sesudah = is_array($audit->sesudah) ? $audit->sesudah : json_decode((string) $audit->sesudah, true);
        // assertEquals: kolom JSON asli MySQL 8 menyusun ulang urutan kunci, isinya sama.
        $this->assertEquals([['barang' => 'Kertas HVS A4 70 gr', 'nota' => 10, 'terima' => 9, 'satuan' => 'Box']], $sesudah['selisih_nota']);

        // BST resmi: tata letak kolom tidak berubah, selisih tercetak di kolom Keterangan.
        $this->get(route('masuk.bst', $masuk))->assertOk()
            ->assertSee('= 45 Rim', false)
            ->assertSee('Nota 10 Box, diterima 9 Box (kurang 1 Box)', false)
            ->assertSee('1 box basah kena hujan', false);
        $this->get(route('masuk.pdf', $masuk))->assertOk();

        $this->get(route('masuk.show', $masuk))->assertOk()->assertSee('Menurut nota')->assertSee('−1', false);
        $this->get(route('masuk.index'))->assertOk()->assertSee('selisih 1');
    }

    public function test_laporan_selisih_tampil_excel_dan_pdf(): void
    {
        $b = $this->barangKertas();
        $this->terbitkanBst($b, ['jumlah_nota' => 10, 'jumlah' => 9, 'satuan' => 'Box', 'keterangan' => 'rusak 1 box'], ['no_nota' => 'FK-001']);
        $q = ['dari' => now()->startOfMonth()->toDateString(), 'sampai' => now()->toDateString()];

        $this->get(route('laporan.index'))->assertOk()->assertSee('Selisih penerimaan');
        $this->get(route('laporan.tampil', ['jenis' => 'selisih'] + $q))->assertOk()
            ->assertSee('Selisih Penerimaan')->assertSee('Kertas HVS A4 70 gr')->assertSee('FK-001')->assertSee('CV Sumber Jaya')
            ->assertSee('rusak 1 box')->assertSee('-1')->assertSee('1 baris selisih pada 1 BST: 1 kurang kirim, 0 lebih kirim');
        $this->get(route('laporan.excel', ['jenis' => 'selisih'] + $q))->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get(route('laporan.pdf', ['jenis' => 'selisih'] + $q))->assertOk();
    }

    public function test_keterangan_wajib_bila_terima_beda_dari_nota(): void
    {
        $b = $this->barangKertas();
        $this->actingAs($this->penggunaDengan());

        $this->post(route('masuk.store'), $this->dataBst($b, ['jumlah_nota' => 10, 'jumlah' => 9, 'satuan' => 'Box']))
            ->assertSessionHasErrors('baris.0.keterangan');
        $this->post(route('masuk.store'), $this->dataBst($b, ['jumlah_nota' => 10, 'jumlah' => 9, 'satuan' => 'Box', 'keterangan' => '   ']))
            ->assertSessionHasErrors('baris.0.keterangan');

        $this->assertSame(0, BarangMasuk::query()->count(), 'BST tidak terbit');
        $this->assertSame(0, $b->fresh()->stok_saat_ini, 'stok tidak berubah');
        $this->assertSame(0, (int) DB::table('penomoran')->where('jenis', 'bst')->sum('terakhir'), 'nomor BST tidak terpakai');
        $this->assertSame(0, DB::table('mutasi_stok')->count());
    }

    public function test_terima_sama_dengan_nota_tidak_butuh_keterangan_dan_tidak_masuk_laporan(): void
    {
        $b = $this->barangKertas();
        $masuk = $this->terbitkanBst($b, ['jumlah_nota' => 10, 'jumlah' => 10, 'satuan' => 'Box']);

        $r = BarangMasukRinci::query()->firstOrFail();
        $this->assertSame([10, 10, 0], [$r->jumlah_nota, $r->jumlah, $r->selisih]);
        $this->get(route('masuk.bst', $masuk))->assertOk()->assertDontSee('Nota 10', false);
        $q = ['dari' => now()->startOfMonth()->toDateString(), 'sampai' => now()->toDateString()];
        $this->get(route('laporan.tampil', ['jenis' => 'selisih'] + $q))->assertOk()->assertSee('Tidak ada selisih penerimaan pada periode ini.');
        $this->get(route('masuk.index'))->assertOk()->assertDontSee('selisih 1');
    }

    public function test_nota_dikosongkan_berarti_tidak_dicatat_seperti_sebelumnya(): void
    {
        $b = $this->barangKertas();
        $masuk = $this->terbitkanBst($b, ['jumlah' => 4, 'satuan' => 'Rim']);

        $r = BarangMasukRinci::query()->firstOrFail();
        $this->assertNull($r->jumlah_nota);
        $this->assertSame(0, $r->selisih);
        $this->assertSame(4, $b->fresh()->stok_saat_ini);
        $this->get(route('masuk.show', $masuk))->assertOk()->assertSee('–', false);
    }

    public function test_lebih_kirim_dicatat_positif(): void
    {
        $b = $this->barangKertas();
        $masuk = $this->terbitkanBst($b, ['jumlah_nota' => 10, 'jumlah' => 12, 'satuan' => 'Box', 'keterangan' => 'bonus dari penyedia']);

        $this->assertSame(2, BarangMasukRinci::query()->firstOrFail()->selisih);
        $this->assertSame(60, $b->fresh()->stok_saat_ini);
        $this->get(route('masuk.bst', $masuk))->assertSee('Nota 10 Box, diterima 12 Box (lebih 2 Box)', false);
    }

    public function test_laporan_mengabaikan_bst_dibatalkan_dan_di_luar_periode(): void
    {
        $b = $this->barangKertas();
        $lama = $this->terbitkanBst($b, ['jumlah_nota' => 10, 'jumlah' => 9, 'satuan' => 'Box', 'keterangan' => 'rusak'], ['tanggal' => now()->subDays(40)->toDateString(), 'penyedia_nama' => 'CV Lama']);
        $this->terbitkanBst($b, ['jumlah_nota' => 4, 'jumlah' => 3, 'satuan' => 'Box', 'keterangan' => 'kurang kirim'], ['penyedia_nama' => 'CV Baru']);
        $batal = $this->terbitkanBst($b, ['jumlah_nota' => 2, 'jumlah' => 1, 'satuan' => 'Box', 'keterangan' => 'salah hitung'], ['penyedia_nama' => 'CV Batal']);
        $this->post(route('masuk.batal', $batal), ['alasan' => 'salah input'])->assertSessionHasNoErrors();

        $periode = ['dari' => now()->subDays(10)->toDateString(), 'sampai' => now()->toDateString()];
        $this->get(route('laporan.tampil', ['jenis' => 'selisih'] + $periode))->assertOk()
            ->assertSee('CV Baru')->assertDontSee('CV Lama')->assertDontSee('CV Batal');
        $semua = ['dari' => now()->subDays(60)->toDateString(), 'sampai' => now()->toDateString()];
        $this->get(route('laporan.tampil', ['jenis' => 'selisih'] + $semua))->assertOk()
            ->assertSee('CV Baru')->assertSee('CV Lama')->assertDontSee('CV Batal')->assertSee('2 baris selisih pada 2 BST');
        $this->assertNotNull($lama->id);
    }

    public function test_jumlah_nota_tidak_valid_ditolak(): void
    {
        $b = $this->barangKertas();
        $this->actingAs($this->penggunaDengan());

        foreach ([0, -3, 'abc', 2000000] as $salah) {
            $this->post(route('masuk.store'), $this->dataBst($b, ['jumlah_nota' => $salah, 'jumlah' => 2]))->assertSessionHasErrors('baris.0.jumlah_nota');
        }
        $this->assertSame(0, BarangMasuk::query()->count());
    }

    public function test_salin_bst_membawa_jumlah_nota(): void
    {
        $b = $this->barangKertas();
        $masuk = $this->terbitkanBst($b, ['jumlah_nota' => 10, 'jumlah' => 9, 'satuan' => 'Box', 'keterangan' => 'rusak']);

        $respon = $this->get(route('masuk.create', ['salin' => $masuk->id]))->assertOk();
        $respon->assertSee('"jumlah_nota":10', false)->assertSee('"jumlah":9', false);
    }
}
