<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\Pegawai;
use App\Services\Laporan\LaporanBuilder;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** PRD: metrik "tercatat pada hari kejadian" (target 95%) memakai tanggal kejadian dan waktu input yang disimpan terpisah. */
class KetepatanPencatatanTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private Barang $barang;

    private Pegawai $pegawai;

    private function hari(int $mundur): string
    {
        return now()->subDays($mundur)->toDateString();
    }

    private function siapkan(): void
    {
        $this->barang = $this->barangKertas();
        DB::transaction(fn () => app(StokService::class)->catat($this->barang, 'saldo_awal', 100, $this->hari(30)));
        $this->pegawai = Pegawai::query()->create(['nama' => 'Siti Rahma', 'unit_kerja' => 'Statistik Sosial']);
    }

    private function nota(int $mundur): void
    {
        $this->post(route('keluar.store'), [
            'tanggal' => $this->hari($mundur), 'pegawai_id' => $this->pegawai->id, 'baris' => [['barang_id' => $this->barang->id, 'jumlah' => 1]],
        ])->assertSessionHasNoErrors();
    }

    private function bst(int $mundur): \App\Models\BarangMasuk
    {
        return $this->terbitkanBst($this->barang, ['jumlah' => 1, 'satuan' => 'Rim'], ['tanggal' => $this->hari($mundur)]);
    }

    /** Tiga nota tepat, satu nota telat 1 hari, satu telat 5 hari, satu BST tepat, satu BST telat 2 hari, satu BST dibatalkan. */
    private function dataCampuran(): void
    {
        $this->siapkan();
        foreach ([0, 0, 0, 1, 5] as $m) {
            $this->nota($m);
        }
        $this->bst(0);
        $this->bst(2);
        $batal = $this->bst(4);
        $this->post(route('masuk.batal', $batal), ['alasan' => 'salah input'])->assertSessionHasNoErrors();
    }

    private function periode(): array
    {
        return [$this->hari(10), $this->hari(0)];
    }

    public function test_ringkasan_per_jenis_dan_status_target(): void
    {
        $this->dataCampuran();
        [$dari, $sampai] = $this->periode();

        $l = app(LaporanBuilder::class)->ketepatanPencatatan($dari, $sampai);

        $this->assertSame(['Barang Keluar (nota)', 'Barang Masuk (BST)', 'Semua dokumen'], array_column($l['baris'], 'jenis'));
        $this->assertSame([5, 2, 7], array_column($l['baris'], 'jumlah'), 'BST dibatalkan tidak dihitung');
        $this->assertSame([3, 1, 4], array_column($l['baris'], 'tepat'));
        $this->assertSame([1, 1, 2], array_column($l['baris'], 'telat12'));
        $this->assertSame([1, 0, 1], array_column($l['baris'], 'telat3'));
        $this->assertSame(['60,0%', '50,0%', '57,1%'], array_column($l['baris'], 'persen'));
        $this->assertSame(['Belum tercapai', 'Belum tercapai', 'Belum tercapai'], array_column($l['baris'], 'status'));
        $this->assertStringContainsString('minimal 95%', $l['catatan']);
    }

    public function test_target_tercapai_dan_periode_kosong(): void
    {
        $this->siapkan();
        foreach (range(1, 20) as $i) {
            $this->nota(0);
        }
        $this->nota(1); // 20 dari 21 = 95,2%
        [$dari, $sampai] = $this->periode();

        $l = app(LaporanBuilder::class)->ketepatanPencatatan($dari, $sampai);
        $this->assertSame(['95,2%', '-', '95,2%'], array_column($l['baris'], 'persen'));
        $this->assertSame(['Tercapai', '-', 'Tercapai'], array_column($l['baris'], 'status'));

        $kosong = app(LaporanBuilder::class)->ketepatanPencatatan($this->hari(300), $this->hari(200));
        $this->assertSame(['-', '-', '-'], array_column($kosong['baris'], 'persen'));
        $this->assertSame([0, 0, 0], array_column($kosong['baris'], 'jumlah'));
    }

    public function test_mode_terlambat_mengurutkan_dari_yang_paling_lama(): void
    {
        $this->dataCampuran();
        [$dari, $sampai] = $this->periode();

        $l = app(LaporanBuilder::class)->ketepatanPencatatan($dari, $sampai, 'terlambat');

        $this->assertSame([5, 2, 1], array_column($l['baris'], 'telat'));
        $this->assertSame(['Barang Keluar (nota)', 'Barang Masuk (BST)', 'Barang Keluar (nota)'], array_column($l['baris'], 'jenis'));
        $this->assertSame([1, 2, 3], array_column($l['baris'], 'no'));
        $this->assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $l['baris'][0]['diinput']);
        $this->assertSame('Uji pengurus_barang', $l['baris'][0]['oleh']);
        $this->assertStringContainsString('3 dokumen dicatat setelah hari kejadian', $l['catatan']);

        $sempit = app(LaporanBuilder::class)->ketepatanPencatatan($this->hari(2), $this->hari(0), 'terlambat');
        $this->assertSame([2, 1], array_column($sempit['baris'], 'telat'), 'hanya BST (2 hari) dan nota (1 hari) yang tanggalnya dalam rentang ini');
    }

    public function test_periode_mengikuti_tanggal_kejadian_bukan_waktu_input(): void
    {
        $this->siapkan();
        $this->nota(8);   // diinput hari ini, kejadian 8 hari lalu

        $dalam = app(LaporanBuilder::class)->ketepatanPencatatan($this->hari(9), $this->hari(7));
        $luar = app(LaporanBuilder::class)->ketepatanPencatatan($this->hari(3), $this->hari(0));
        $this->assertSame(1, $dalam['baris'][2]['jumlah']);
        $this->assertSame(0, $luar['baris'][2]['jumlah'], 'diinput hari ini tetapi kejadiannya di luar rentang');
        $this->assertSame(1, $dalam['baris'][0]['telat3']);
    }

    public function test_layar_excel_pdf_dan_kartu_dashboard(): void
    {
        $this->dataCampuran();
        [$dari, $sampai] = $this->periode();
        $q = ['jenis' => 'ketepatan', 'dari' => $dari, 'sampai' => $sampai];

        $this->get(route('laporan.index'))->assertOk()->assertSee('Ketepatan pencatatan');
        $this->get(route('laporan.tampil', $q))->assertOk()->assertSee('Ketepatan Pencatatan')->assertSee('57,1%')->assertSee('Belum tercapai');
        $this->get(route('laporan.tampil', $q + ['mode' => 'terlambat']))->assertOk()->assertSee('Dokumen yang Dicatat Setelah Hari Kejadian');
        foreach (['ringkas', 'terlambat'] as $mode) {
            $this->get(route('laporan.excel', $q + ['mode' => $mode]))->assertOk();
            $this->get(route('laporan.pdf', $q + ['mode' => $mode]))->assertOk();
        }

        $this->get(route('dashboard'))->assertOk()->assertSee('Tercatat pada hari kejadian (30 hari, target 95%)')->assertSee('57,1%');
    }

    public function test_dashboard_tanpa_dokumen_menampilkan_strip(): void
    {
        $this->actingAs($this->penggunaDengan());

        $this->get(route('dashboard'))->assertOk()->assertSee('Tercatat pada hari kejadian')->assertSee('>-</a>', false);
    }

    public function test_formulir_bertanggal_membawa_hari_ini_server_dan_skrip_peringatan(): void
    {
        $barang = $this->barangKertas();
        $hariIni = now()->toDateString();

        foreach ([route('keluar.create'), route('masuk.create'), route('penyesuaian.index', ['barang' => $barang->id])] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('data-hari-ini="' . $hariIni . '"', $html, $url);
            $this->assertStringContainsString('js/tanggal-mundur.js', $html, $url);
        }
    }
}
