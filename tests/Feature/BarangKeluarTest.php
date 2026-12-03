<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\Pegawai;
use App\Models\User;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BarangKeluarTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = Peran::PENGURUS): User
    {
        return User::query()->create([
            'name' => 'Uji ' . $role,
            'username' => 'uji_' . $role,
            'email' => "uji_{$role}@simba.local",
            'password' => 'rahasia123',
            'role' => $role,
            'aktif' => true,
        ]);
    }

    /** @return array{0: Barang, 1: Pegawai} */
    private function siapkan(int $stok): array
    {
        $this->actingAs($this->user());
        $barang = Barang::query()->create(['kode' => '1010301001000002', 'nama_baku' => 'Pensil 2B', 'satuan' => 'Buah']);
        $pegawai = Pegawai::query()->create(['nama' => 'Andi', 'nip' => '1995', 'unit_kerja' => 'Statistik Sosial']);
        DB::transaction(fn () => app(StokService::class)->catat($barang, 'saldo_awal', $stok, '2026-12-01'));

        return [$barang, $pegawai];
    }

    private function terbitkan(Barang $barang, Pegawai $pegawai, int $jumlah)
    {
        return $this->post(route('keluar.store'), [
            'tanggal' => now()->toDateString(),
            'pegawai_id' => $pegawai->id,
            'permintaan' => 'ATK',
            'baris' => [['barang_id' => $barang->id, 'jumlah' => $jumlah, 'keterangan' => 'uji']],
        ]);
    }

    public function test_menerbitkan_nota_mengurangi_stok_dan_memberi_nomor(): void
    {
        [$barang, $pegawai] = $this->siapkan(10);

        $respon = $this->terbitkan($barang, $pegawai, 4);

        $keluar = BarangKeluar::query()->firstOrFail();
        $respon->assertRedirect(route('keluar.show', $keluar));
        $this->assertSame(6, $barang->fresh()->stok_saat_ini);
        $this->assertSame(now()->format('Y'), substr($keluar->nomor, -4));
        $this->assertSame('Statistik Sosial', $keluar->unit_kerja);
        $this->assertSame(1, $keluar->rinci()->count());
    }

    public function test_stok_tidak_cukup_ditolak_dan_nota_tidak_terbit(): void
    {
        [$barang, $pegawai] = $this->siapkan(3);

        $this->from(route('keluar.create'))->post(route('keluar.store'), [
            'tanggal' => now()->toDateString(),
            'pegawai_id' => $pegawai->id,
            'baris' => [['barang_id' => $barang->id, 'jumlah' => 5]],
        ])->assertSessionHasErrors('stok');

        $this->assertSame(3, $barang->fresh()->stok_saat_ini);
        $this->assertSame(0, BarangKeluar::query()->count());
    }

    public function test_batal_mengembalikan_stok_dan_nota_tetap_tersimpan(): void
    {
        [$barang, $pegawai] = $this->siapkan(10);
        $this->terbitkan($barang, $pegawai, 4);
        $keluar = BarangKeluar::query()->firstOrFail();

        $this->post(route('keluar.batal', $keluar), ['alasan' => 'salah input'])->assertSessionHasNoErrors();

        $this->assertSame(10, $barang->fresh()->stok_saat_ini);
        $this->assertSame('dibatalkan', $keluar->fresh()->status);
        $this->assertSame(1, BarangKeluar::query()->count());
    }

    public function test_pdf_nota_dapat_dibuat(): void
    {
        [$barang, $pegawai] = $this->siapkan(10);
        $this->terbitkan($barang, $pegawai, 2);
        $keluar = BarangKeluar::query()->firstOrFail();

        $this->get(route('keluar.pdf', $keluar))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('keluar.nota', $keluar))->assertOk()->assertSee('NOTA PENGAMBILAN BARANG');
    }

    public function test_bendahara_tidak_boleh_membuat_nota_tetapi_boleh_melihat_stok(): void
    {
        $this->actingAs($this->user(Peran::BENDAHARA));

        $this->get(route('keluar.create'))->assertForbidden();
        $this->get(route('stok.index'))->assertOk();
    }
}
