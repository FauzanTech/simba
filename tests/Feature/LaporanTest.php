<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\Pegawai;
use App\Models\User;
use App\Services\Laporan\LaporanBuilder;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LaporanTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = Peran::PENGURUS): User
    {
        return User::query()->create([
            'name' => 'Uji ' . $role, 'username' => 'uji_' . $role, 'email' => "uji_{$role}@simba.local",
            'password' => 'rahasia123', 'role' => $role, 'aktif' => true,
        ]);
    }

    private function barang(): Barang
    {
        return Barang::query()->create(['kode' => '1010301001000002', 'nama_baku' => 'Spidol Permanen', 'satuan' => 'Buah']);
    }

    public function test_mutasi_periode_menghitung_saldo_awal_masuk_keluar_dan_saldo_akhir(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        DB::transaction(function () use ($b) {
            $s = app(StokService::class);
            $s->catat($b, 'saldo_awal', 10, '2026-11-01');   // sebelum periode
            $s->catat($b, 'masuk', 5, '2026-12-02');
            $s->catat($b, 'keluar', -3, '2026-12-03');
            $s->catat($b, 'penyesuaian', -1, '2026-12-04');
        });

        $l = app(LaporanBuilder::class)->mutasiPeriode('2026-12-01', '2026-12-31');

        $this->assertCount(1, $l['baris']);
        $r = $l['baris'][0];
        $this->assertSame([10, 5, 3, -1, 11], [$r['saldo_awal'], $r['masuk'], $r['keluar'], $r['penyesuaian'], $r['saldo_akhir']]);
        $this->assertSame($b->fresh()->stok_saat_ini, $r['saldo_akhir'], 'saldo akhir laporan harus sama dengan stok sekarang');
    }

    public function test_rekap_pengambilan_tidak_menghitung_nota_dibatalkan(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        $pegawai = Pegawai::query()->create(['nama' => 'Siti Rahma', 'unit_kerja' => 'Statistik Sosial']);
        DB::transaction(fn () => app(StokService::class)->catat($b, 'saldo_awal', 20, '2026-12-01'));

        foreach ([4, 6] as $jumlah) {
            $this->post(route('keluar.store'), [
                'tanggal' => now()->toDateString(), 'pegawai_id' => $pegawai->id,
                'baris' => [['barang_id' => $b->id, 'jumlah' => $jumlah]],
            ])->assertSessionHasNoErrors();
        }
        $kedua = BarangKeluar::query()->orderByDesc('id')->firstOrFail();
        $this->post(route('keluar.batal', $kedua), ['alasan' => 'salah input'])->assertSessionHasNoErrors();

        $hari = now()->toDateString();
        $l = app(LaporanBuilder::class)->rekapPengambilan($hari, $hari, 'barang');

        $this->assertCount(1, $l['baris']);
        $this->assertSame(4, $l['baris'][0]['total'], 'hanya nota terbit yang dihitung');
        $this->assertCount(1, app(LaporanBuilder::class)->rekapPengambilan($hari, $hari, 'rinci')['baris']);
    }

    public function test_laporan_stok_tampil_excel_dan_pdf(): void
    {
        $this->actingAs($this->user());
        $b = $this->barang();
        DB::transaction(fn () => app(StokService::class)->catat($b, 'saldo_awal', 9, '2026-12-01'));

        $this->get(route('laporan.tampil', 'stok'))->assertOk()->assertSee('Spidol Permanen');

        $excel = $this->get(route('laporan.excel', 'stok'));
        $excel->assertOk();
        $this->assertSame('PK', substr($excel->getContent(), 0, 2));

        $this->get(route('laporan.pdf', 'stok'))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_semua_peran_boleh_membuka_laporan_tetapi_rentang_terbalik_ditolak(): void
    {
        $this->actingAs($this->user(Peran::BENDAHARA));

        $this->get(route('laporan.index'))->assertOk();
        $this->get(route('laporan.tampil', ['jenis' => 'mutasi', 'dari' => '2026-12-31', 'sampai' => '2026-12-01']))->assertStatus(422);
    }
}
