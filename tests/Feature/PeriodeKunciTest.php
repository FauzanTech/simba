<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Pegawai;
use App\Models\Rekonsiliasi;
use App\Services\PeriodeKunci;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\MembuatBst;
use Tests\Support\MembuatXlsxUc;
use Tests\TestCase;

/** Penguncian periode (opsional): rekonsiliasi lengkap tanpa selisih menutup tanggal sampai tanggal acuannya. */
class PeriodeKunciTest extends TestCase
{
    use MembuatBst;
    use MembuatXlsxUc;
    use RefreshDatabase;

    private Barang $barang;

    private Pegawai $pegawai;

    private function hari(int $mundur): string
    {
        return now()->subDays($mundur)->toDateString();
    }

    private function aturKunci(bool $aktif): void
    {
        $this->actingAs($this->penggunaDengan(Peran::ADMIN));
        $this->put(route('pengaturan.perbarui'), [
            'instansi_baris1' => 'BADAN PUSAT STATISTIK', 'instansi_baris2' => 'KABUPATEN PANGKAJENE DAN KEPULAUAN', 'kota_ttd' => 'Pangkajene',
            'pola_nomor_keluar' => '{no}/NPB/{tahun}', 'pola_nomor_bst' => 'BAST/B-{n}/7309/KA.040/{tahun}',
        ] + ($aktif ? ['kunci_periode' => '1'] : []))->assertSessionHasNoErrors();
        $this->actingAs($this->penggunaDengan());
    }

    /** Barang berstok 40 sejak h-20 dan satu pegawai. */
    private function siapkan(): void
    {
        $this->barang = $this->barangKertas();
        DB::transaction(fn () => app(StokService::class)->catat($this->barang, 'saldo_awal', 40, $this->hari(20)));
        $this->pegawai = Pegawai::query()->create(['nama' => 'Siti Rahma', 'unit_kerja' => 'Statistik Sosial']);
    }

    /** Rekonsiliasi dari UC dengan saldo $saldoUc pada tanggal acuan; $selesai = true langsung diselesaikan. */
    private function rekon(string $acuan, int $saldoUc, bool $selesai = true): Rekonsiliasi
    {
        $uc = $this->isiXlsxUc([['1010301001000001', 'Kertas HVS A4 70 gr', 'Rim', $saldoUc]], now()->format('d/m/Y'));
        $this->post(route('rekon.unggah'), ['berkas' => UploadedFile::fake()->createWithContent('UC.xlsx', $uc), 'tanggal_acuan' => $acuan])->assertSessionHasNoErrors();
        $r = Rekonsiliasi::query()->latest('id')->firstOrFail();
        if ($selesai) {
            $this->post(route('rekon.selesai', $r))->assertSessionHasNoErrors();
        }

        return $r->fresh();
    }

    private function kirimNota(string $tanggal)
    {
        return $this->post(route('keluar.store'), ['tanggal' => $tanggal, 'pegawai_id' => $this->pegawai->id, 'baris' => [['barang_id' => $this->barang->id, 'jumlah' => 1]]]);
    }

    private function kirimBst(string $tanggal)
    {
        return $this->post(route('masuk.store'), $this->dataBst($this->barang, ['jumlah' => 1, 'satuan' => 'Rim'], ['tanggal' => $tanggal]));
    }

    private function kirimPenyesuaian(string $tanggal)
    {
        return $this->post(route('penyesuaian.store'), ['barang_id' => $this->barang->id, 'mode' => 'kurang', 'jumlah' => 1, 'tanggal' => $tanggal, 'alasan' => 'rusak karena hujan']);
    }

    public function test_bawaannya_mati_dan_transaksi_mundur_tetap_boleh(): void
    {
        $this->siapkan();
        $this->rekon($this->hari(10), 40);

        $this->assertFalse(PeriodeKunci::aktif());
        $this->assertNull(PeriodeKunci::tanggal());
        $this->kirimNota($this->hari(12))->assertSessionHasNoErrors();
        $this->kirimBst($this->hari(11))->assertSessionHasNoErrors();
        $this->kirimPenyesuaian($this->hari(10))->assertSessionHasNoErrors();
        $this->assertSame(1, BarangKeluar::query()->count());
    }

    public function test_aktif_dan_bersih_menolak_transaksi_mundur_ke_periode_terkunci(): void
    {
        $this->siapkan();
        $this->rekon($this->hari(10), 40);
        $this->aturKunci(true);
        $kunci = $this->hari(10);
        $this->assertSame($kunci, PeriodeKunci::tanggal());
        $stokSebelum = $this->barang->fresh()->stok_saat_ini;
        $nomorSebelum = (int) DB::table('penomoran')->sum('terakhir');

        foreach ([$this->hari(10), $this->hari(15)] as $terlarang) {
            $this->kirimNota($terlarang)->assertSessionHasErrors('tanggal');
            $this->assertStringContainsString('dikunci', $this->pesan('tanggal'));
            $this->kirimBst($terlarang)->assertSessionHasErrors('tanggal');
            $this->kirimPenyesuaian($terlarang)->assertSessionHasErrors('tanggal');
        }

        $this->assertSame(0, BarangKeluar::query()->count(), 'tidak ada nota');
        $this->assertSame(0, BarangMasuk::query()->count(), 'tidak ada BST');
        $this->assertSame($stokSebelum, $this->barang->fresh()->stok_saat_ini, 'stok tidak berubah');
        $this->assertSame(0, app(StokService::class)->periksaIntegritas()->count());
        $this->assertSame($nomorSebelum, (int) DB::table('penomoran')->sum('terakhir'), 'nomor dokumen tidak terpakai oleh transaksi yang ditolak');
        $this->assertSame(1, DB::table('mutasi_stok')->count(), 'hanya saldo awal; tidak ada mutasi setengah jadi');
    }

    public function test_tanggal_setelah_batas_diterima(): void
    {
        $this->siapkan();
        $this->rekon($this->hari(10), 40);
        $this->aturKunci(true);

        $this->kirimNota($this->hari(9))->assertSessionHasNoErrors();
        $this->kirimBst($this->hari(5))->assertSessionHasNoErrors();
        $this->kirimPenyesuaian($this->hari(0))->assertSessionHasNoErrors();
        $this->assertSame(1, BarangKeluar::query()->count());
    }

    public function test_hanya_rekonsiliasi_yang_selesai_lengkap_dan_bersih_yang_mengunci(): void
    {
        $this->siapkan();
        $this->aturKunci(true);
        $this->assertNull(PeriodeKunci::tanggal(), 'belum ada rekonsiliasi');

        $this->rekon($this->hari(10), 40, false);
        $this->assertNull(PeriodeKunci::tanggal(), 'draft belum mengunci');

        $this->rekon($this->hari(8), 35);
        $this->assertNull(PeriodeKunci::tanggal(), 'ada selisih (35 melawan 40): tidak mengunci');

        $this->post(route('rekon.manual'), ['tanggal_acuan' => $this->hari(6), 'daftar' => 'Kertas HVS A4 70 gr ; 40 ; Rim'])->assertSessionHasNoErrors();
        $manual = Rekonsiliasi::query()->latest('id')->firstOrFail();
        $this->post(route('rekon.selesai', $manual));
        $this->assertSame(1, $manual->fresh()->jumlah_cocok);
        $this->assertFalse($manual->fresh()->lengkap);
        $this->assertNull(PeriodeKunci::tanggal(), 'daftar sebagian tidak boleh mengunci seluruh periode');

        $this->rekon($this->hari(4), 40);
        $this->assertSame($this->hari(4), PeriodeKunci::tanggal());
    }

    public function test_batas_adalah_acuan_bersih_terakhir_dan_mematikan_kunci_membukanya(): void
    {
        $this->siapkan();
        $this->aturKunci(true);
        $this->rekon($this->hari(10), 40);
        $this->rekon($this->hari(5), 40);
        $this->assertSame($this->hari(5), PeriodeKunci::tanggal());

        $this->kirimNota($this->hari(7))->assertSessionHasErrors('tanggal');
        $this->aturKunci(false);
        $this->assertNull(PeriodeKunci::tanggal());
        $this->kirimNota($this->hari(7))->assertSessionHasNoErrors();
    }

    public function test_pembatalan_bertanggal_hari_ini_hanya_terkunci_bila_acuan_hari_ini(): void
    {
        $this->siapkan();
        $bst = $this->terbitkanBst($this->barang, ['jumlah' => 1, 'satuan' => 'Rim'], ['tanggal' => $this->hari(15)]);
        $nota = $this->kirimNota($this->hari(14));
        $nota->assertSessionHasNoErrors();
        $this->rekon($this->hari(10), 40);
        $this->aturKunci(true);

        // Dokumen lama di periode terkunci boleh dibatalkan: mutasi lawannya bertanggal hari ini, di luar periode terkunci.
        $this->post(route('masuk.batal', $bst), ['alasan' => 'salah input'])->assertSessionHasNoErrors();
        $this->assertSame('dibatalkan', $bst->fresh()->status);

        // Bila acuan hari ini, hari ini ikut terkunci sehingga pembatalan hari ini ditolak dengan pesan jelas.
        $hariIni = $this->terbitkanBst($this->barang, ['jumlah' => 1, 'satuan' => 'Rim']);
        $this->rekon($this->hari(0), $this->barang->fresh()->stok_saat_ini);
        $this->post(route('masuk.batal', $hariIni), ['alasan' => 'salah input']);
        $this->assertStringContainsString('dikunci', (string) session('galat'));
        $this->assertSame('terbit', $hariIni->fresh()->status);
    }

    public function test_saldo_awal_dikecualikan_dari_kunci(): void
    {
        $this->siapkan();
        $this->rekon($this->hari(10), 40);
        $this->aturKunci(true);

        $baru = Barang::query()->create(['kode' => '1010301001000009', 'nama_baku' => 'Barang Baru', 'satuan' => 'Buah']);
        DB::transaction(fn () => app(StokService::class)->catat($baru, 'saldo_awal', 5, $this->hari(15)));
        $this->assertSame(5, $baru->fresh()->stok_saat_ini);
    }

    public function test_layanan_langsung_menolak_di_pintu_stok(): void
    {
        $this->siapkan();
        $this->rekon($this->hari(10), 40);
        $this->aturKunci(true);

        $this->expectException(\App\Exceptions\PeriodeTerkunci::class);
        DB::transaction(fn () => app(StokService::class)->catat($this->barang->fresh(), 'masuk', 1, $this->hari(10)));
    }

    public function test_pengaturan_menampilkan_keadaan_kunci_dan_hanya_admin_boleh_mengubahnya(): void
    {
        $this->siapkan();
        $this->aturKunci(true);
        $this->actingAs($this->penggunaDengan(Peran::ADMIN));
        $this->get(route('pengaturan.edit'))->assertOk()->assertSee('Kunci periode')->assertSee('Belum ada rekonsiliasi yang memenuhi syarat');

        $this->actingAs($this->penggunaDengan());
        $this->rekon($this->hari(10), 40);
        $this->actingAs($this->penggunaDengan(Peran::ADMIN));
        $this->get(route('pengaturan.edit'))->assertOk()->assertSee('Sekarang terkunci sampai');

        $this->actingAs($this->penggunaDengan());
        $this->get(route('pengaturan.edit'))->assertForbidden();
        $this->put(route('pengaturan.perbarui'), ['kunci_periode' => '0'])->assertForbidden();
        $this->assertTrue(PeriodeKunci::aktif());
    }

    public function test_formulir_membatasi_tanggal_dan_menjelaskan_kunci(): void
    {
        $this->siapkan();
        $this->rekon($this->hari(10), 40);
        $this->aturKunci(true);
        $kunci = $this->hari(10);
        $minimal = now()->subDays(9)->toDateString();

        foreach ([route('keluar.create'), route('masuk.create'), route('penyesuaian.index', ['barang' => $this->barang->id])] as $url) {
            $this->get($url)->assertOk()->assertSee('min="' . $minimal . '"', false)->assertSee('dikunci (sudah direkonsiliasi tanpa selisih)');
        }
        $this->aturKunci(false);
        $this->get(route('keluar.create'))->assertOk()->assertDontSee('min="' . $minimal . '"', false)->assertDontSee('dikunci (sudah direkonsiliasi');
        $this->assertNotNull($kunci);
    }

    public function test_menyelesaikan_rekonsiliasi_bersih_memberi_tahu_periode_yang_terkunci(): void
    {
        $this->siapkan();
        $this->aturKunci(true);
        $r = $this->rekon($this->hari(10), 40, false);

        $this->post(route('rekon.selesai', $r));
        $this->assertStringContainsString('kini ditolak', (string) session('sukses'));
    }

    /** Galat sesi bisa berbentuk objek atau larik tergantung kapan dibaca. */
    private function pesan(string $kolom): string
    {
        $e = session('errors');

        return (string) (is_array($e) ? ($e['default']['messages'][$kolom][0] ?? '') : $e?->first($kolom));
    }
}
