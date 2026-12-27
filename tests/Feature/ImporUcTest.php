<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\ImporBatch;
use App\Models\MutasiStok;
use App\Models\Rekonsiliasi;
use App\Models\User;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\MembuatXlsxUc;
use Tests\TestCase;

/** Impor UC sebagai saldo awal: pratinjau, pengesahan, impor ulang, dan penghapusan draft. */
class ImporUcTest extends TestCase
{
    use MembuatXlsxUc;
    use RefreshDatabase;

    private function user(string $peran = Peran::PENGURUS): User
    {
        return User::query()->create([
            'name' => 'Uji ' . $peran, 'username' => 'uji_' . $peran, 'email' => "uji_{$peran}@simba.local",
            'password' => 'rahasia123', 'role' => $peran, 'aktif' => true,
        ]);
    }

    /** @param array<int, array{0: string, 1: string, 2: string, 3: int}> $baris */
    private function unggah(array $baris, string $nama = 'UC_uji.xlsx')
    {
        return $this->post(route('impor.unggah'), [
            'berkas' => UploadedFile::fake()->createWithContent($nama, $this->isiXlsxUc($baris, '07/12/2026')),
        ]);
    }

    private function sahkan(ImporBatch $batch)
    {
        return $this->post(route('impor.sahkan', $batch), ['tanggal_cutoff' => now()->toDateString(), 'konfirmasi' => '1']);
    }

    private function contoh(): array
    {
        return [
            ['1010301001000001', 'Pensil 2B', 'Buah', 10],
            ['1010301001000002', 'Spidol Permanen', 'Buah', 5],
            ['1010301001000003', 'Barang Nol', 'Buah', 0],
        ];
    }

    public function test_impor_menghasilkan_master_dan_saldo_awal_sesuai_angka_kontrol(): void
    {
        $this->actingAs($this->user());

        $respon = $this->unggah($this->contoh());
        $batch = ImporBatch::query()->firstOrFail();
        $respon->assertRedirect(route('impor.tinjau', $batch));
        $this->assertSame('draft', $batch->status);
        $this->assertSame([3, 3, 0, 2, 15], [$batch->jumlah_baris, $batch->jumlah_siap, $batch->jumlah_galat, $batch->jumlah_bersaldo, (int) $batch->total_saldo]);
        $this->assertSame(0, Barang::query()->count(), 'sebelum disahkan master belum disentuh');
        $this->get(route('impor.tinjau', $batch))->assertOk()->assertSee('Pensil 2B');

        $this->sahkan($batch)->assertSessionHasNoErrors()->assertRedirect(route('barang.index'));

        $this->assertSame(3, Barang::query()->count());
        $this->assertSame(2, Barang::query()->where('aktif', true)->count(), 'bersaldo = aktif');
        $this->assertFalse(Barang::query()->where('kode', '1010301001000003')->firstOrFail()->aktif, 'saldo 0 = nonaktif');
        $this->assertSame(10, Barang::query()->where('kode', '1010301001000001')->firstOrFail()->stok_saat_ini);
        $this->assertSame(2, MutasiStok::query()->where('jenis', 'saldo_awal')->count());
        $this->assertSame(15, (int) MutasiStok::query()->sum('jumlah'));
        $this->assertSame('disahkan', $batch->fresh()->status);
        $this->assertSame(0, app(StokService::class)->periksaIntegritas()->count());
        $this->assertSame(now()->toDateString(), MutasiStok::query()->firstOrFail()->tanggal->toDateString());
    }

    public function test_impor_kedua_kali_melewati_semua_baris_dan_stok_tidak_berubah(): void
    {
        $this->actingAs($this->user());
        $this->unggah($this->contoh());
        $this->sahkan(ImporBatch::query()->firstOrFail());

        $this->unggah($this->contoh(), 'UC_ulang.xlsx');
        $kedua = ImporBatch::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame([0, 3, 0], [$kedua->jumlah_siap, $kedua->jumlah_lewati, $kedua->jumlah_galat]);

        $this->sahkan($kedua)->assertSessionHasNoErrors();
        $this->assertSame(3, Barang::query()->count());
        $this->assertSame(2, MutasiStok::query()->count());
        $this->assertSame(15, (int) MutasiStok::query()->sum('jumlah'));
    }

    public function test_batch_yang_sudah_disahkan_tidak_bisa_disahkan_atau_dihapus(): void
    {
        $this->actingAs($this->user());
        $this->unggah($this->contoh());
        $batch = ImporBatch::query()->firstOrFail();
        $this->sahkan($batch);

        $this->sahkan($batch)->assertSessionHasErrors('impor');
        $this->delete(route('impor.hapus', $batch))->assertSessionHasErrors('impor');
        $this->assertSame(2, MutasiStok::query()->count(), 'pengesahan ganda tidak menggandakan saldo');
        $this->assertSame(1, ImporBatch::query()->count());
    }

    public function test_draft_boleh_dihapus_tanpa_menyentuh_master(): void
    {
        $this->actingAs($this->user());
        $this->unggah($this->contoh());
        $batch = ImporBatch::query()->firstOrFail();

        $this->delete(route('impor.hapus', $batch))->assertRedirect(route('impor.index'));
        $this->assertSame(0, ImporBatch::query()->count());
        $this->assertSame(0, Barang::query()->count());
    }

    public function test_nama_kembar_dalam_berkas_dan_satuan_beda_ditandai_galat(): void
    {
        $this->actingAs($this->user());
        Barang::query()->create(['kode' => '1010301001000009', 'nama_baku' => 'Penghapus', 'satuan' => 'Buah']);

        $this->unggah([
            ['1010301001000001', 'Pensil 2B', 'Buah', 10],
            ['1010301001000002', 'pensil  2b', 'Buah', 5],          // nama sama dengan baris sebelumnya
            ['1010301001000009', 'Penghapus', 'Lusin', 3],          // satuan master Buah, UC Lusin
            ['1010301001000004', 'Penghapus', 'Buah', 2],           // nama sama dengan barang aktif di master
        ]);

        $batch = ImporBatch::query()->firstOrFail();
        $this->assertSame(1, $batch->jumlah_siap);
        $this->assertSame(3, $batch->jumlah_galat);
        $this->get(route('impor.tinjau', $batch))->assertOk();
    }

    public function test_berkas_bukan_xlsx_ditolak(): void
    {
        $this->actingAs($this->user());

        $this->post(route('impor.unggah'), ['berkas' => UploadedFile::fake()->createWithContent('UC.csv', "a,b\n1,2")])
            ->assertSessionHasErrors('berkas');
        $this->post(route('impor.unggah'), ['berkas' => UploadedFile::fake()->createWithContent('rusak.xlsx', 'bukan zip')])
            ->assertSessionHasErrors('berkas');
        $this->assertSame(0, ImporBatch::query()->count());
    }

    public function test_tanggal_cutoff_di_masa_depan_ditolak_dan_peran_lain_tidak_boleh(): void
    {
        $this->actingAs($this->user());
        $this->unggah($this->contoh());
        $batch = ImporBatch::query()->firstOrFail();

        $this->post(route('impor.sahkan', $batch), ['tanggal_cutoff' => now()->addDay()->toDateString(), 'konfirmasi' => '1'])
            ->assertSessionHasErrors('tanggal_cutoff');
        $this->post(route('impor.sahkan', $batch), ['tanggal_cutoff' => now()->toDateString()])
            ->assertSessionHasErrors('konfirmasi');
        $this->assertSame('draft', $batch->fresh()->status);

        foreach ([Peran::OPERATOR, Peran::BENDAHARA, Peran::PPK, Peran::PIMPINAN] as $peran) {
            $this->actingAs($this->user($peran));
            $this->post(route('impor.sahkan', $batch), ['tanggal_cutoff' => now()->toDateString(), 'konfirmasi' => '1'])->assertForbidden();
        }
        $this->assertSame('draft', $batch->fresh()->status);
    }

    public function test_rekonsiliasi_dapat_dihapus_oleh_yang_berhak(): void
    {
        $this->actingAs($this->user());
        $this->post(route('rekon.unggah'), ['berkas' => UploadedFile::fake()->createWithContent('UC.xlsx', $this->isiXlsxUc($this->contoh(), '07/12/2026'))])
            ->assertSessionHasNoErrors();
        $rekon = Rekonsiliasi::query()->firstOrFail();

        $this->actingAs($this->user(Peran::BENDAHARA))->delete(route('rekon.hapus', $rekon))->assertForbidden();
        $this->assertSame(1, Rekonsiliasi::query()->count());

        $this->actingAs($this->user(Peran::OPERATOR))->delete(route('rekon.hapus', $rekon))->assertSessionHasNoErrors();
        $this->assertSame(0, Rekonsiliasi::query()->count());
    }
}
