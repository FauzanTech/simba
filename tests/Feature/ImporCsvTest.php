<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\ImporBatch;
use App\Models\Rekonsiliasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\MembuatBst;
use Tests\Support\MembuatXlsxUc;
use Tests\TestCase;

/** FR-14 dan FR-61: UC boleh berupa CSV (judul Kode Barang, Nama Barang, Satuan, Saldo) selain XLSX. */
class ImporCsvTest extends TestCase
{
    use MembuatBst;
    use MembuatXlsxUc;
    use RefreshDatabase;

    private function csv(array $baris, string $pemisah = ';'): string
    {
        $isi = [implode($pemisah, ['Kode Barang', 'Nama Barang', 'Satuan', 'Saldo'])];
        foreach ($baris as $b) {
            $isi[] = implode($pemisah, $b);
        }

        return implode("\r\n", $isi);
    }

    private function unggah(string $isi, string $nama = 'UC.csv', string $rute = 'impor.unggah')
    {
        return $this->post(route($rute), ['berkas' => UploadedFile::fake()->createWithContent($nama, $isi)]);
    }

    public function test_impor_csv_menghasilkan_batch_yang_sama_dengan_xlsx(): void
    {
        $this->actingAs($this->penggunaDengan());
        $baris = [['1010301001000001', 'Pensil 2B', 'Buah', 10], ['1010301001000002', 'Spidol Permanen', 'Buah', 5], ['1010301001000003', 'Barang Nol', 'Buah', 0]];

        $this->unggah($this->csv($baris), 'UC.csv')->assertSessionHasNoErrors();
        $this->unggah($this->isiXlsxUc($baris, '07/12/2026'), 'UC.xlsx')->assertSessionHasNoErrors();

        [$csv, $xlsx] = ImporBatch::query()->orderBy('id')->get()->all();
        foreach (['jumlah_baris', 'jumlah_siap', 'jumlah_galat', 'jumlah_bersaldo', 'total_saldo'] as $kolom) {
            $this->assertEquals($xlsx->{$kolom}, $csv->{$kolom}, $kolom);
        }
        $this->assertSame(3, $csv->jumlah_baris);

        $this->post(route('impor.sahkan', $csv), ['tanggal_cutoff' => now()->toDateString(), 'konfirmasi' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(10, Barang::query()->where('kode', '1010301001000001')->firstOrFail()->stok_saat_ini);
        $this->assertSame(3, Barang::query()->count());
    }

    public function test_csv_titik_koma_koma_dan_tab_semuanya_diterima(): void
    {
        $this->actingAs($this->penggunaDengan());
        $baris = [['1010301001000001', 'Pensil 2B', 'Buah', 10]];

        foreach ([';', ',', "\t"] as $i => $pemisah) {
            $this->unggah($this->csv($baris, $pemisah), "UC{$i}.csv")->assertSessionHasNoErrors();
        }
        $this->assertSame([1, 1, 1], ImporBatch::query()->orderBy('id')->pluck('jumlah_baris')->map(fn ($n) => (int) $n)->all());
    }

    public function test_kode_rusak_notasi_ilmiah_ditandai_galat_bukan_dilewati_diam_diam(): void
    {
        $this->actingAs($this->penggunaDengan());

        $this->unggah($this->csv([['1010301001000001', 'Pensil 2B', 'Buah', 10], ['1,01031E+15', 'Spidol Rusak', 'Buah', 4]]))->assertSessionHasNoErrors();
        $batch = ImporBatch::query()->firstOrFail();

        $this->assertSame([2, 1, 1], [$batch->jumlah_baris, $batch->jumlah_siap, $batch->jumlah_galat]);
        $this->get(route('impor.tinjau', $batch))->assertOk()->assertSee('kolom kode tersimpan sebagai Angka');
        $this->post(route('impor.sahkan', $batch), ['tanggal_cutoff' => now()->toDateString(), 'konfirmasi' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, Barang::query()->count(), 'baris galat tidak ikut diimpor');
    }

    public function test_rekonsiliasi_menerima_csv(): void
    {
        $this->actingAs($this->penggunaDengan());
        Barang::query()->create(['kode' => '1010301001000001', 'nama_baku' => 'Pensil 2B', 'satuan' => 'Buah']);

        $this->unggah($this->csv([['1010301001000001', 'Pensil 2B', 'Buah', 0], ['1010301001000009', 'Barang Baru', 'Buah', 7]]), 'UC.csv', 'rekon.unggah')->assertSessionHasNoErrors();

        $rekon = Rekonsiliasi::query()->firstOrFail();
        $this->assertSame([0, 1], [$rekon->jumlah_selisih, $rekon->jumlah_hanya_sakti]);
        $this->assertSame('UC.csv', $rekon->nama_file);
    }

    public function test_ekstensi_lain_dan_isi_tidak_sepadan_ditolak_dengan_pesan_jelas(): void
    {
        $this->actingAs($this->penggunaDengan());
        $baris = [['1010301001000001', 'Pensil 2B', 'Buah', 10]];

        $this->unggah($this->csv($baris), 'UC.txt')->assertSessionHasErrors('berkas');
        $this->unggah($this->csv($baris), 'UC.xls')->assertSessionHasErrors('berkas');
        $this->unggah('ini bukan zip', 'rusak.xlsx')->assertSessionHasErrors('berkas');
        $this->assertStringContainsString('bukan .xlsx yang sebenarnya', session('errors')->first('berkas'));
        $this->unggah($this->isiXlsxUc($baris), 'menyamar.csv')->assertSessionHasErrors('berkas');
        $this->assertStringContainsString('isinya berkas Excel', session('errors')->first('berkas'));
        $this->unggah("Kolom A;Kolom B\n1;2", 'salah.csv')->assertSessionHasErrors('berkas');
        $this->assertStringContainsString('baris judul', session('errors')->first('berkas'));
        $this->assertSame(0, ImporBatch::query()->count());
    }

    public function test_formulir_menawarkan_csv(): void
    {
        $this->actingAs($this->penggunaDengan());

        $this->get(route('impor.index'))->assertOk()->assertSee('accept=".xlsx,.csv"', false)->assertSee('Berkas UC (.xlsx atau .csv)');
        $this->get(route('rekon.index'))->assertOk()->assertSee('accept=".xlsx,.csv"', false);
    }
}
