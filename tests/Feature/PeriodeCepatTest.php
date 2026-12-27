<?php

namespace Tests\Feature;

use App\Models\BarangKeluar;
use App\Models\Pegawai;
use App\Services\StokService;
use App\Support\Periode;
use App\Support\Tanggal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** FR-44: rekap dan laporan berperiode dengan pilihan hari ini, minggu ini, bulan ini, dan seterusnya. */
class PeriodeCepatTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string}> */
    private function rentang(string $hariIni): array
    {
        return array_map(fn ($p) => [$p['dari'], $p['sampai']], Periode::semua(Carbon::parse($hariIni)));
    }

    public function test_rentang_pada_hari_rabu(): void
    {
        $this->assertSame([
            'hari_ini' => ['2026-12-09', '2026-12-09'],
            'kemarin' => ['2026-12-08', '2026-12-08'],
            'minggu_ini' => ['2026-12-07', '2026-12-09'],
            'minggu_lalu' => ['2026-11-30', '2026-12-06'],
            'bulan_ini' => ['2026-12-01', '2026-12-09'],
            'bulan_lalu' => ['2026-11-01', '2026-11-30'],
        ], $this->rentang('2026-12-09'));
    }

    public function test_minggu_dimulai_senin_termasuk_pada_hari_senin_dan_minggu(): void
    {
        $this->assertSame(['2026-12-07', '2026-12-07'], $this->rentang('2026-12-07')['minggu_ini'], 'Senin: minggu ini baru satu hari');
        $this->assertSame(['2026-11-30', '2026-12-06'], $this->rentang('2026-12-07')['minggu_lalu']);
        $this->assertSame(['2026-12-07', '2026-12-13'], $this->rentang('2026-12-13')['minggu_ini'], 'Minggu masih dalam minggu yang sama');
    }

    public function test_bulan_lalu_aman_di_akhir_bulan_awal_tahun_dan_tahun_kabisat(): void
    {
        $this->assertSame(['2027-02-01', '2027-02-28'], $this->rentang('2027-03-31')['bulan_lalu'], '31 Maret: jangan meluap ke Maret');
        $this->assertSame(['2026-12-01', '2026-12-31'], $this->rentang('2027-01-15')['bulan_lalu'], 'Januari: Desember tahun lalu');
        $this->assertSame(['2028-02-01', '2028-02-29'], $this->rentang('2028-03-30')['bulan_lalu'], 'tahun kabisat');
        $this->assertSame(['2026-12-01', '2026-12-01'], $this->rentang('2026-12-01')['bulan_ini'], 'tanggal 1: bulan ini baru satu hari');
    }

    public function test_kode_tidak_dikenal_ditolak(): void
    {
        $this->assertNull(Periode::cari('', Carbon::today()));
        $this->assertNull(Periode::cari('tahun_depan', Carbon::today()));
        $this->assertNull(Periode::cari(null, Carbon::today()));
    }

    public function test_rekap_pengambilan_memakai_periode_cepat_menggantikan_tanggal_bebas(): void
    {
        $b = $this->barangKertas();
        DB::transaction(fn () => app(StokService::class)->catat($b, 'saldo_awal', 50, now()->subDays(20)->toDateString()));
        $pegawai = Pegawai::query()->create(['nama' => 'Siti Rahma', 'unit_kerja' => 'Statistik Sosial']);
        foreach ([now()->subDay(), now()] as $hari) {
            $this->post(route('keluar.store'), ['tanggal' => $hari->toDateString(), 'pegawai_id' => $pegawai->id, 'baris' => [['barang_id' => $b->id, 'jumlah' => 2]]])->assertSessionHasNoErrors();
        }
        $kemarin = BarangKeluar::query()->where('tanggal', now()->subDay()->toDateString())->firstOrFail()->nomor;
        $hariIni = BarangKeluar::query()->where('tanggal', now()->toDateString())->firstOrFail()->nomor;
        $lebar = ['dari' => now()->subDays(10)->toDateString(), 'sampai' => now()->toDateString(), 'mode' => 'rinci'];

        $r = $this->get(route('laporan.tampil', ['jenis' => 'pengambilan'] + $lebar + ['periode' => 'hari_ini']))->assertOk();
        $r->assertSee($hariIni)->assertDontSee($kemarin)->assertSee('Periode ' . Tanggal::pendek(now()->toDateString()) . ' s.d. ' . Tanggal::pendek(now()->toDateString()));

        $this->get(route('laporan.tampil', ['jenis' => 'pengambilan'] + $lebar + ['periode' => 'kemarin']))->assertOk()
            ->assertSee($kemarin)->assertDontSee($hariIni);

        // Tanpa periode atau dengan kode asing, tanggal bebas yang dipakai.
        foreach ([[], ['periode' => ''], ['periode' => 'tahun_depan']] as $tambahan) {
            $this->get(route('laporan.tampil', ['jenis' => 'pengambilan'] + $lebar + $tambahan))->assertOk()->assertSee($kemarin)->assertSee($hariIni);
        }

        // Tautan Excel/PDF pada halaman laporan membawa periode yang sama.
        $html = $this->get(route('laporan.tampil', ['jenis' => 'pengambilan'] + $lebar + ['periode' => 'hari_ini']))->getContent();
        $this->assertStringContainsString('periode=hari_ini', $html);
        $this->get(route('laporan.excel', ['jenis' => 'pengambilan'] + $lebar + ['periode' => 'hari_ini']))->assertOk();
        $this->get(route('laporan.pdf', ['jenis' => 'pengambilan'] + $lebar + ['periode' => 'hari_ini']))->assertOk();
    }

    public function test_laporan_mutasi_dan_selisih_juga_mengikuti_periode_cepat(): void
    {
        $this->actingAs($this->penggunaDengan());
        $lalu = Periode::cari('bulan_lalu', Carbon::today());
        $teks = 'Periode ' . Tanggal::pendek($lalu['dari']) . ' s.d. ' . Tanggal::pendek($lalu['sampai']);

        foreach (['mutasi', 'selisih'] as $jenis) {
            $this->get(route('laporan.tampil', ['jenis' => $jenis, 'periode' => 'bulan_lalu', 'dari' => '2020-01-01', 'sampai' => '2020-01-02']))
                ->assertOk()->assertSee($teks);
        }
    }

    public function test_halaman_laporan_menawarkan_periode_cepat_dengan_rentang_dari_server(): void
    {
        $this->actingAs($this->penggunaDengan());
        $semua = Periode::semua(Carbon::today());

        $html = $this->get(route('laporan.index'))->assertOk()->assertSee('Periode cepat')->getContent();
        $this->assertSame(4, substr_count($html, 'class="periode-cepat"'), 'mutasi, pengambilan, selisih, dan ketepatan');
        foreach ($semua as $kode => $p) {
            $this->assertStringContainsString('value="' . $kode . '" data-dari="' . $p['dari'] . '" data-sampai="' . $p['sampai'] . '"', $html);
        }
    }
}
