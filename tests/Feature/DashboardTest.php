<?php

namespace Tests\Feature;

use App\Models\Rekonsiliasi;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\MembuatBst;
use Tests\Support\MembuatXlsxUc;
use Tests\TestCase;

/** FR-72: dashboard memuat BST terbaru, selisih penerimaan, dan ringkasan rekonsiliasi terakhir. */
class DashboardTest extends TestCase
{
    use MembuatBst;
    use MembuatXlsxUc;
    use RefreshDatabase;

    public function test_keadaan_kosong_menjelaskan_langkah_berikutnya(): void
    {
        $this->actingAs($this->penggunaDengan());

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Belum ada BST.')->assertSee('Belum pernah merekonsiliasi')
            ->assertSee('Baris penerimaan berselisih (30 hari)');
    }

    public function test_bst_terbaru_tampil_dengan_status_sakti_selisih_dan_pembatalan(): void
    {
        $b = $this->barangKertas();
        $this->terbitkanBst($b, ['jumlah' => 5, 'satuan' => 'Rim'], ['penyedia_nama' => 'CV Alfa']);
        $beta = $this->terbitkanBst($b, ['jumlah_nota' => 4, 'jumlah' => 3, 'satuan' => 'Rim', 'keterangan' => 'kurang kirim'], ['penyedia_nama' => 'CV Beta']);
        $gamma = $this->terbitkanBst($b, ['jumlah_nota' => 2, 'jumlah' => 1, 'satuan' => 'Rim', 'keterangan' => 'salah hitung'], ['penyedia_nama' => 'CV Gamma']);
        $this->post(route('masuk.sakti', $beta))->assertSessionHasNoErrors();
        $this->post(route('masuk.batal', $gamma), ['alasan' => 'salah input'])->assertSessionHasNoErrors();

        $html = $this->get(route('dashboard'))->assertOk()->assertSee('BST terbaru')->assertSee('CV Alfa')->assertSee('CV Beta')->assertSee('CV Gamma')
            ->assertSee('Dibatalkan')->assertSee('Sudah di SAKTI')->assertSee('Belum di SAKTI')->getContent();
        $this->assertStringContainsString(route('masuk.show', $beta), $html, 'nomor BST menaut ke rinciannya');
        $this->assertSame(1, substr_count($html, 'selisih 1'), 'hanya BST Beta yang berlabel selisih; Gamma dibatalkan');
    }

    public function test_hitungan_selisih_30_hari_mengabaikan_bst_batal_dan_yang_lama(): void
    {
        $b = $this->barangKertas();
        $this->terbitkanBst($b, ['jumlah_nota' => 4, 'jumlah' => 3, 'satuan' => 'Rim', 'keterangan' => 'kurang'], ['tanggal' => now()->subDays(5)->toDateString()]);
        $this->terbitkanBst($b, ['jumlah_nota' => 4, 'jumlah' => 3, 'satuan' => 'Rim', 'keterangan' => 'kurang'], ['tanggal' => now()->subDays(45)->toDateString()]);
        $batal = $this->terbitkanBst($b, ['jumlah_nota' => 4, 'jumlah' => 3, 'satuan' => 'Rim', 'keterangan' => 'kurang'], ['tanggal' => now()->subDays(2)->toDateString()]);
        $this->post(route('masuk.batal', $batal), ['alasan' => 'salah input']);

        $html = $this->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<div class="angka"><a href="[^"]*laporan/selisih[^"]*">1</a></div><div class="label">Baris penerimaan berselisih#', $html);
    }

    public function test_grafik_arus_barang_menghitung_dokumen_terbit_per_minggu(): void
    {
        $this->travelTo(now()->startOfWeek()->addDays(3)->setTime(10, 0));
        $b = $this->barangKertas();
        $this->terbitkanBst($b);
        $this->terbitkanBst($b, [], ['tanggal' => now()->startOfWeek()->toDateString()]);
        $this->terbitkanBst($b, [], ['tanggal' => now()->startOfWeek()->subDay()->toDateString()]);
        $this->terbitkanBst($b, [], ['tanggal' => now()->subWeeks(13)->toDateString()]);
        $batal = $this->terbitkanBst($b);
        $this->post(route('masuk.batal', $batal), ['alasan' => 'salah input'])->assertSessionHasNoErrors();

        $arus = $this->get(route('dashboard'))->assertOk()->viewData('arus');

        $this->assertCount(12, $arus['minggu']);
        $this->assertSame(2, $arus['minggu'][11]['masuk'], 'Senin ikut minggu berjalan; BST batal tidak dihitung');
        $this->assertSame(1, $arus['minggu'][10]['masuk'], 'hari Minggu masuk minggu sebelumnya');
        $this->assertSame(3, $arus['total'], 'dokumen lebih dari 12 minggu tidak dihitung');
        $this->assertSame(2, $arus['maks']);
    }

    public function test_ringkasan_rekonsiliasi_terakhir_hanya_untuk_peran_yang_berhak(): void
    {
        $this->actingAs($this->penggunaDengan());
        $uc = $this->isiXlsxUc([['1010301001000001', 'Pensil 2B', 'Buah', 10], ['1010301001000002', 'Spidol', 'Buah', 5]], now()->format('d/m/Y'));
        $this->post(route('rekon.unggah'), ['berkas' => UploadedFile::fake()->createWithContent('UC.xlsx', $uc)])->assertSessionHasNoErrors();
        $rekon = Rekonsiliasi::query()->firstOrFail();

        $html = $this->get(route('dashboard'))->assertOk()->assertSee('Rekonsiliasi terakhir dengan SAKTI')->getContent();
        $this->assertStringContainsString(route('rekon.show', $rekon), $html);
        $this->assertStringContainsString('hanya di SAKTI', $html);
        $this->assertStringContainsString('baris perlu ditindaklanjuti', $html, 'barang UC yang belum ada di SIMBA harus memicu peringatan');

        foreach ([Peran::OPERATOR, Peran::PIMPINAN, Peran::ADMIN] as $peran) {
            $this->actingAs($this->penggunaDengan($peran));
            $this->get(route('dashboard'))->assertOk()->assertSee('Rekonsiliasi terakhir dengan SAKTI');
        }
        foreach ([Peran::BENDAHARA, Peran::PPK] as $peran) {
            $this->actingAs($this->penggunaDengan($peran));
            $this->get(route('dashboard'))->assertOk()->assertDontSee('Rekonsiliasi terakhir dengan SAKTI');
        }
    }
}
