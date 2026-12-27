<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\BarangMasuk;
use App\Models\Pegawai;
use App\Services\Laporan\LaporanBuilder;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** FR-70: kartu persediaan dan daftar BST dapat dilihat, dicetak (PDF), dan diekspor ke Excel. */
class KartuDanDaftarBstTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private function hari(int $mundur): string
    {
        return now()->subDays($mundur)->toDateString();
    }

    /** Saldo awal 20 (h-10), BST +10 Rim (h-6), Nota -7 (h-3), penyesuaian -1 (h-1) = 22. */
    private function barangBergerak(): Barang
    {
        $b = $this->barangKertas();
        DB::transaction(fn () => app(StokService::class)->catat($b, 'saldo_awal', 20, $this->hari(10)));
        $this->terbitkanBst($b, ['jumlah' => 2, 'satuan' => 'Box'], ['tanggal' => $this->hari(6)]);
        $pegawai = Pegawai::query()->create(['nama' => 'Siti Rahma', 'unit_kerja' => 'Statistik Sosial']);
        $this->post(route('keluar.store'), [
            'tanggal' => $this->hari(3), 'pegawai_id' => $pegawai->id, 'baris' => [['barang_id' => $b->id, 'jumlah' => 7]],
        ])->assertSessionHasNoErrors();
        DB::transaction(fn () => app(StokService::class)->catat($b->fresh(), 'penyesuaian', -1, $this->hari(1), null, null, 'hitung fisik'));

        return $b->fresh();
    }

    public function test_kartu_memuat_saldo_berjalan_nomor_dokumen_dan_berakhir_di_stok_saat_ini(): void
    {
        $b = $this->barangBergerak();
        $this->assertSame(22, $b->stok_saat_ini);

        $l = app(LaporanBuilder::class)->kartuPersediaan($b, null, null);
        $this->assertSame(['Saldo awal', 'Barang masuk', 'Barang keluar', 'Penyesuaian'], array_column($l['baris'], 'jenis'));
        $this->assertSame([20, 30, 23, 22], array_column($l['baris'], 'saldo'));
        $this->assertSame([20, 10, '', ''], array_column($l['baris'], 'masuk'));
        $this->assertSame(['', '', 7, 1], array_column($l['baris'], 'keluar'));
        $this->assertSame($b->stok_saat_ini, end($l['baris'])['saldo'], 'saldo terakhir = stok saat ini');
        $this->assertStringStartsWith('BST ', $l['baris'][1]['dokumen']);
        $this->assertStringStartsWith('Nota ', $l['baris'][2]['dokumen']);
        $this->assertStringContainsString('/NPB/', $l['baris'][2]['dokumen']);
        $this->assertSame('hitung fisik', $l['baris'][3]['keterangan']);
        $this->assertSame(['', ''], [$l['baris'][1]['keterangan'], $l['baris'][2]['keterangan']], 'catatan yang hanya mengulang nomor dokumen dikosongkan');

        $this->get(route('laporan.tampil', ['jenis' => 'kartu', 'barang' => $b->id]))->assertOk()
            ->assertSee('Kartu Persediaan')->assertSee('Kertas HVS A4 70 gr')->assertSee('Seluruh riwayat')->assertSee('hitung fisik');
    }

    public function test_kartu_dengan_periode_memuat_saldo_sebelumnya(): void
    {
        $b = $this->barangBergerak();
        $builder = app(LaporanBuilder::class);

        $dari = $builder->kartuPersediaan($b, $this->hari(5), null);
        $this->assertSame(['Saldo sebelum ' . \App\Support\Tanggal::pendek($this->hari(5)), 'Barang keluar', 'Penyesuaian'], array_column($dari['baris'], 'jenis'));
        $this->assertSame([30, 23, 22], array_column($dari['baris'], 'saldo'), 'saldo sebelum periode = saldo awal + BST');

        $sampai = $builder->kartuPersediaan($b, null, $this->hari(4));
        $this->assertSame([20, 30], array_column($sampai['baris'], 'saldo'));

        $antara = $builder->kartuPersediaan($b, $this->hari(4), $this->hari(2));
        $this->assertSame([30, 23], array_column($antara['baris'], 'saldo'));
        $this->assertStringContainsString('Periode', $antara['subjudul']);
    }

    public function test_kartu_excel_pdf_dan_masukan_tidak_sah(): void
    {
        $b = $this->barangBergerak();
        $q = ['jenis' => 'kartu', 'barang' => $b->id];

        $this->get(route('laporan.excel', $q))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get(route('laporan.pdf', $q))->assertOk();
        $this->get(route('laporan.pdf', $q + ['dari' => $this->hari(5), 'sampai' => $this->hari(1)]))->assertOk();

        $this->get(route('laporan.tampil', ['jenis' => 'kartu']))->assertNotFound();
        $this->get(route('laporan.tampil', ['jenis' => 'kartu', 'barang' => 999999]))->assertNotFound();
        $this->get(route('laporan.tampil', $q + ['dari' => $this->hari(1), 'sampai' => $this->hari(5)]))->assertStatus(422);
    }

    public function test_halaman_kartu_punya_tombol_excel_dan_pdf_yang_membawa_periode(): void
    {
        $b = $this->barangBergerak();
        $dari = $this->hari(5);

        $html = $this->get(route('stok.kartu', ['barang' => $b->id, 'dari' => $dari]))->assertOk()->getContent();
        $this->assertStringContainsString('/laporan/kartu/excel?barang=' . $b->id . '&amp;dari=' . $dari, $html);
        $this->assertStringContainsString('/laporan/kartu/pdf?barang=' . $b->id . '&amp;dari=' . $dari, $html);
    }

    /** @return array<string, BarangMasuk> */
    private function tigaBst(): array
    {
        $b = $this->barangKertas();
        $alfa = $this->terbitkanBst($b, ['jumlah' => 5, 'satuan' => 'Rim', 'harga_satuan' => 1000], ['tanggal' => $this->hari(6), 'penyedia_nama' => 'CV Alfa', 'no_nota' => 'A-1']);
        $beta = $this->terbitkanBst($b, ['jumlah_nota' => 4, 'jumlah' => 3, 'satuan' => 'Rim', 'harga_satuan' => 2000, 'keterangan' => 'kurang kirim'], ['tanggal' => $this->hari(4), 'penyedia_nama' => 'CV Beta', 'no_nota' => 'B-1']);
        $gamma = $this->terbitkanBst($b, ['jumlah' => 1, 'satuan' => 'Rim', 'harga_satuan' => 50000], ['tanggal' => $this->hari(2), 'penyedia_nama' => 'CV Gamma', 'no_nota' => 'G-1']);
        $this->post(route('masuk.sakti', $beta))->assertSessionHasNoErrors();
        $this->post(route('masuk.batal', $gamma), ['alasan' => 'salah input'])->assertSessionHasNoErrors();

        return compact('alfa', 'beta', 'gamma');
    }

    public function test_daftar_bst_laporan_isi_dan_ringkasan(): void
    {
        $this->tigaBst();

        $l = app(LaporanBuilder::class)->daftarBst([]);
        $this->assertSame(['CV Alfa', 'CV Beta', 'CV Gamma'], array_column($l['baris'], 'penyedia'), 'urut dari yang paling lama');
        $this->assertSame([5000.0, 6000.0, 50000.0], array_column($l['baris'], 'nilai'));
        $this->assertSame(['Belum', 'Sudah', '-'], array_column($l['baris'], 'sakti'));
        $this->assertSame(['Terbit', 'Terbit', 'Dibatalkan'], array_column($l['baris'], 'status'));
        $this->assertSame([0, 1, 0], array_column($l['baris'], 'selisih'), 'baris selisih hanya pada BST yang jumlah terimanya beda dari nota');
        $this->assertStringContainsString('3 BST (2 terbit, 1 dibatalkan)', $l['catatan']);
        $this->assertStringContainsString('Rp 11.000', $l['catatan'], 'BST dibatalkan tidak masuk total nilai');
        $this->assertSame('Semua BST', $l['subjudul']);
    }

    public function test_daftar_bst_laporan_mengikuti_penyaring_yang_sama_dengan_layar(): void
    {
        $this->tigaBst();
        $builder = app(LaporanBuilder::class);
        $nama = fn (array $f) => array_column($builder->daftarBst($f)['baris'], 'penyedia');

        $this->assertSame(['CV Alfa', 'CV Beta'], $nama(['status' => 'terbit']));
        $this->assertSame(['CV Gamma'], $nama(['status' => 'dibatalkan']));
        $this->assertSame(['CV Alfa'], $nama(['sakti' => 'belum']), 'belum diinput hanya BST terbit');
        $this->assertSame(['CV Beta'], $nama(['sakti' => 'sudah']));
        $this->assertSame(['CV Beta'], $nama(['q' => 'beta']));
        $this->assertSame(['CV Alfa'], $nama(['q' => 'A-1']), 'cari juga lewat nomor nota');
        $this->assertSame(['CV Beta', 'CV Gamma'], $nama(['dari' => $this->hari(4)]));
        $this->assertSame(['CV Alfa', 'CV Beta'], $nama(['sampai' => $this->hari(4)]));
        $this->assertSame([], $nama(['q' => '%%']), 'tanda % bukan pola LIKE');

        // Layar daftar dan laporan menampilkan himpunan yang sama untuk penyaring yang sama.
        foreach ([['status' => 'terbit'], ['sakti' => 'belum'], ['q' => 'Beta']] as $f) {
            $layar = $this->get(route('masuk.index', $f))->assertOk()->getContent();
            foreach (['CV Alfa', 'CV Beta', 'CV Gamma'] as $penyedia) {
                $this->assertSame(in_array($penyedia, $nama($f), true), str_contains($layar, $penyedia), "{$penyedia} dengan " . json_encode($f));
            }
        }
    }

    public function test_daftar_bst_excel_pdf_dan_tombol_membawa_penyaring(): void
    {
        $this->tigaBst();
        $f = ['jenis' => 'daftar-bst', 'status' => 'terbit', 'q' => 'Alfa'];

        $this->get(route('laporan.tampil', $f))->assertOk()->assertSee('Daftar Berita Acara Serah Terima')->assertSee('CV Alfa')->assertDontSee('CV Beta')
            ->assertSee('Status terbit');
        $this->get(route('laporan.excel', $f))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get(route('laporan.pdf', $f))->assertOk();

        $html = $this->get(route('masuk.index', ['status' => 'terbit', 'q' => 'Alfa', 'page' => 1]))->assertOk()->getContent();
        $this->assertStringContainsString('/laporan/daftar-bst/excel?', $html);
        $this->assertStringContainsString('status=terbit', $html);
        $this->assertStringContainsString('/laporan/daftar-bst/pdf?', $html);
        $this->assertStringNotContainsString('page=1', substr($html, (int) strpos($html, '/laporan/daftar-bst/excel'), 160), 'nomor halaman tidak ikut ke ekspor');
    }
}
