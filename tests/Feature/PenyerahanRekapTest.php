<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\JejakAudit;
use App\Models\Pegawai;
use App\Models\RekapDiserahkan;
use App\Services\PenyerahanRekapService;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** BR-07 (opsional): rentang rekap pengambilan yang sudah diserahkan ke Operator SAKTI, dan nota susulan sesudahnya. */
class PenyerahanRekapTest extends TestCase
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

    /** @return string nomor nota */
    private function nota(int $mundur): string
    {
        $this->post(route('keluar.store'), [
            'tanggal' => $this->hari($mundur), 'pegawai_id' => $this->pegawai->id, 'baris' => [['barang_id' => $this->barang->id, 'jumlah' => 1]],
        ])->assertSessionHasNoErrors();

        return (string) DB::table('barang_keluar')->orderByDesc('id')->value('nomor');
    }

    private function serah(int $dari, int $sampai, string $catatan = '')
    {
        return $this->post(route('rekap.serah'), ['dari' => $this->hari($dari), 'sampai' => $this->hari($sampai), 'catatan' => $catatan]);
    }

    private function belum(int $dari, int $sampai): array
    {
        return app(PenyerahanRekapService::class)->belumDiserahkan($this->hari($dari), $this->hari($sampai))->pluck('nomor')->all();
    }

    private function susulan(int $dari = 30, int $sampai = 0): array
    {
        return app(PenyerahanRekapService::class)->susulan($this->hari($dari), $this->hari($sampai))->pluck('nomor')->all();
    }

    public function test_menandai_rentang_mencatat_pelaku_waktu_dan_audit(): void
    {
        $this->siapkan();
        $a = $this->nota(1);
        $b = $this->nota(0);
        $this->assertEqualsCanonicalizing([$a, $b], $this->belum(5, 0));

        $this->serah(1, 0, 'lewat flashdisk')->assertSessionHasNoErrors()->assertRedirect()->assertSessionHas('sukses');

        $s = RekapDiserahkan::query()->firstOrFail();
        $this->assertSame([$this->hari(1), $this->hari(0), 'lewat flashdisk'], [$s->dari->toDateString(), $s->sampai->toDateString(), $s->catatan]);
        $this->assertSame($this->penggunaDengan()->id, $s->diserahkan_oleh);
        $this->assertSame([], $this->belum(5, 0));
        $audit = JejakAudit::query()->where('aksi', 'tandai_serah')->firstOrFail();
        $this->assertEquals(2, $audit->sesudah['nota_ikut_diserahkan']);
    }

    public function test_nota_susulan_terdeteksi_dan_diserahkan_dengan_menandai_ulang(): void
    {
        $this->siapkan();
        $a = $this->nota(0);
        $this->serah(2, 0)->assertSessionHasNoErrors();
        $this->assertSame([], $this->susulan());

        $this->travel(5)->seconds();
        $susulan = $this->nota(1); // bertanggal kemarin, diinput sesudah rentang diserahkan
        $this->assertSame([$susulan], $this->susulan());
        $this->assertSame([$susulan], $this->belum(5, 0), 'nota A sudah diserahkan; susulan belum');
        $this->assertNotContains($a, $this->susulan());

        $this->get(route('laporan.tampil', ['jenis' => 'pengambilan', 'dari' => $this->hari(2), 'sampai' => $this->hari(0)]))->assertOk()
            ->assertSee('nota susulan')->assertSee($susulan)->assertSee('Tandai rentang ini lagi');

        $this->travel(5)->seconds();
        $this->serah(2, 0)->assertSessionHasNoErrors();
        $this->assertSame([], $this->susulan(), 'penandaan ulang menyerahkan susulannya');
        $this->assertSame([], $this->belum(5, 0));
        $this->assertEquals(1, JejakAudit::query()->where('aksi', 'tandai_serah')->orderByDesc('id')->first()->sesudah['nota_ikut_diserahkan']);
    }

    public function test_rentang_boleh_tumpang_tindih_dan_nota_di_luar_rentang_tidak_ikut(): void
    {
        $this->siapkan();
        $a = $this->nota(3);
        $b = $this->nota(2);
        $c = $this->nota(0);
        $this->serah(3, 3)->assertSessionHasNoErrors();
        $this->assertSame([$a], array_values(array_diff([$a, $b, $c], $this->belum(5, 0))), 'hanya A diserahkan');

        $this->serah(3, 2)->assertSessionHasNoErrors();
        $this->assertEquals(1, JejakAudit::query()->where('aksi', 'tandai_serah')->orderByDesc('id')->first()->sesudah['nota_ikut_diserahkan'], 'hanya B yang baru ikut');
        $this->assertSame([$c], $this->belum(5, 0));
    }

    public function test_nota_dibatalkan_tidak_dihitung(): void
    {
        $this->siapkan();
        $this->nota(0);
        $kedua = $this->nota(0);
        $id = (int) DB::table('barang_keluar')->where('nomor', $kedua)->value('id');
        $this->post(route('keluar.batal', $id), ['alasan' => 'salah input'])->assertSessionHasNoErrors();

        $this->assertCount(1, $this->belum(5, 0));
    }

    public function test_membatalkan_penandaan_mengembalikan_nota_ke_belum_diserahkan(): void
    {
        $this->siapkan();
        $a = $this->nota(0);
        $this->serah(1, 0);
        $s = RekapDiserahkan::query()->firstOrFail();
        $this->assertSame([], $this->belum(5, 0));

        $this->post(route('rekap.serah.batal', $s), ['alasan' => 'x'])->assertSessionHasErrors('alasan');
        $this->post(route('rekap.serah.batal', $s), ['alasan' => 'salah tanggal'])->assertSessionHasNoErrors()->assertSessionHas('sukses');
        $this->assertSame([$a], $this->belum(5, 0));
        $this->assertTrue($s->fresh()->dibatalkan());
        $this->assertSame('salah tanggal', $s->fresh()->alasan_batal);
        $this->assertSame('salah tanggal', JejakAudit::query()->where('aksi', 'batal_serah')->firstOrFail()->keterangan);

        $this->post(route('rekap.serah.batal', $s), ['alasan' => 'sekali lagi'])->assertSessionHas('galat');
        $this->assertSame(1, RekapDiserahkan::query()->count(), 'baris tidak dihapus');
    }

    public function test_validasi_masukan(): void
    {
        $this->siapkan();

        $this->post(route('rekap.serah'), ['sampai' => $this->hari(0)])->assertSessionHasErrors('dari');
        $this->post(route('rekap.serah'), ['dari' => 'kemarin', 'sampai' => $this->hari(0)])->assertSessionHasErrors('dari');
        $this->post(route('rekap.serah'), ['dari' => $this->hari(0), 'sampai' => $this->hari(2)])->assertSessionHasErrors('sampai');
        $this->post(route('rekap.serah'), ['dari' => $this->hari(1), 'sampai' => now()->addDay()->toDateString()])->assertSessionHasErrors('sampai');
        $this->post(route('rekap.serah'), ['dari' => $this->hari(1), 'sampai' => $this->hari(0), 'catatan' => str_repeat('x', 256)])->assertSessionHasErrors('catatan');
        $this->assertSame(0, RekapDiserahkan::query()->count());
    }

    public function test_hanya_admin_pengurus_dan_operator_boleh_menandai(): void
    {
        $this->siapkan();
        $this->nota(0);

        foreach ([Peran::BENDAHARA, Peran::PPK, Peran::PIMPINAN] as $peran) {
            $this->actingAs($this->penggunaDengan($peran));
            $this->serah(1, 0)->assertForbidden();
            $this->get(route('laporan.tampil', ['jenis' => 'pengambilan']))->assertOk()->assertSee('Riwayat penyerahan')->assertDontSee('Tandai sudah diserahkan ke Operator SAKTI');
        }
        $this->assertSame(0, RekapDiserahkan::query()->count());

        foreach ([Peran::OPERATOR, Peran::ADMIN, Peran::PENGURUS] as $peran) {
            $this->actingAs($this->penggunaDengan($peran));
            $this->get(route('laporan.tampil', ['jenis' => 'pengambilan']))->assertOk()->assertSee('Tandai sudah diserahkan ke Operator SAKTI');
            $this->serah(1, 0)->assertSessionHasNoErrors();
        }
        $this->assertSame(3, RekapDiserahkan::query()->count());
    }

    public function test_bagian_penyerahan_hanya_pada_rekap_pengambilan_dan_ekspor_tidak_terpengaruh(): void
    {
        $this->siapkan();
        $this->nota(0);
        $q = ['dari' => $this->hari(1), 'sampai' => $this->hari(0)];

        $this->get(route('laporan.tampil', ['jenis' => 'mutasi'] + $q))->assertOk()->assertDontSee('Penyerahan rekap ke Operator SAKTI');
        $this->get(route('laporan.tampil', ['jenis' => 'pengambilan'] + $q))->assertOk()->assertSee('Penyerahan rekap ke Operator SAKTI');
        $this->get(route('laporan.excel', ['jenis' => 'pengambilan'] + $q))->assertOk();
        $this->get(route('laporan.pdf', ['jenis' => 'pengambilan'] + $q))->assertOk();
    }

    public function test_kartu_dashboard_untuk_susulan_hanya_bagi_yang_berhak(): void
    {
        $this->siapkan();
        $this->nota(0);
        $this->serah(2, 0);
        $this->travel(5)->seconds();
        $this->nota(1);

        $this->get(route('dashboard'))->assertOk()->assertSee('Nota susulan belum diserahkan ke Operator SAKTI');
        $this->actingAs($this->penggunaDengan(Peran::BENDAHARA));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Nota susulan belum diserahkan');
    }

    public function test_riwayat_menampilkan_yang_berlaku_dan_yang_dibatalkan(): void
    {
        $this->siapkan();
        $this->nota(0);
        $this->serah(1, 0, 'pertama');
        $this->serah(1, 0, 'kedua');
        $this->post(route('rekap.serah.batal', RekapDiserahkan::query()->orderBy('id')->firstOrFail()), ['alasan' => 'dobel']);

        $html = $this->get(route('laporan.tampil', ['jenis' => 'pengambilan', 'dari' => $this->hari(1), 'sampai' => $this->hari(0)]))->assertOk()
            ->assertSee('pertama')->assertSee('kedua')->assertSee('Dibatalkan')->assertSee('dobel')->getContent();
        $this->assertSame(1, preg_match_all('#>\s*Berlaku\s*<#', $html), 'satu penandaan masih berlaku, satu dibatalkan');
    }
}
