<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckRole;
use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\BarangMasukLampiran;
use App\Models\ImporBatch;
use App\Models\Pegawai;
use App\Models\Rekonsiliasi;
use App\Models\User;
use App\Services\StokService;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RuteLaravel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MembuatXlsxUc;
use Tests\TestCase;

/**
 * Uji asap: setiap rute GET dibuka oleh setiap peran. Yang berhak harus mendapat 200, yang tidak berhak 403,
 * dan tidak boleh ada galat 500. Daftar peran yang berhak dibaca dari middleware CheckRole pada rute itu
 * sendiri, sehingga tes ini ikut menjaga matriks hak akses saat rute bertambah.
 */
class HalamanTest extends TestCase
{
    use MembuatXlsxUc;
    use RefreshDatabase;

    /** @var array<string, int> */
    private array $id = [];

    private function pengguna(string $peran): User
    {
        return User::query()->create([
            'name' => 'Uji ' . $peran, 'username' => 'uji_' . $peran, 'email' => "uji_{$peran}@simba.local",
            'password' => 'rahasia123', 'role' => $peran, 'aktif' => true,
        ]);
    }

    /** Menyiapkan satu contoh dari setiap jenis data lewat alur aplikasi sendiri. */
    private function siapkanData(): void
    {
        $this->actingAs($this->pengguna(Peran::ADMIN));

        $barang = Barang::query()->create(['kode' => '1010301001000001', 'nama_baku' => 'Pensil 2B', 'satuan' => 'Buah']);
        $pegawai = Pegawai::query()->create(['nama' => 'Siti Rahma', 'nip' => '199001012015012001', 'unit_kerja' => 'Statistik Sosial']);
        DB::transaction(fn () => app(StokService::class)->catat($barang, 'saldo_awal', 20, '2026-12-01'));

        $this->post(route('masuk.store'), [
            'tanggal' => now()->toDateString(), 'penyedia_nama' => 'CV Uji', 'pihak1_jabatan' => 'Pemberi Barang',
            'pihak2_nama' => 'Syahruddin', 'pihak2_alamat' => 'Jl. Uji', 'pihak2_jabatan' => 'Staf Umum',
            'baris' => [['barang_id' => $barang->id, 'jumlah' => 5, 'satuan' => 'Buah', 'harga_satuan' => 1000]],
        ])->assertSessionHasNoErrors();

        $this->post(route('masuk.lampiran.simpan', BarangMasuk::query()->firstOrFail()), [
            'lampiran' => [UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")],
        ])->assertSessionHasNoErrors();

        $this->post(route('keluar.store'), [
            'tanggal' => now()->toDateString(), 'pegawai_id' => $pegawai->id,
            'baris' => [['barang_id' => $barang->id, 'jumlah' => 3]],
        ])->assertSessionHasNoErrors();

        $uc = $this->isiXlsxUc([
            ['1010301001000001', 'Pensil 2B', 'Buah', 22],
            ['1010301001000077', 'Penggaris 30 cm', 'Buah', 4],
        ], '07/12/2026');
        $this->post(route('impor.unggah'), ['berkas' => UploadedFile::fake()->createWithContent('UC_a.xlsx', $uc)])->assertSessionHasNoErrors();
        $this->post(route('rekon.unggah'), ['berkas' => UploadedFile::fake()->createWithContent('UC_b.xlsx', $uc)])->assertSessionHasNoErrors();

        $this->id = [
            'barang' => $barang->id,
            'pegawai' => $pegawai->id,
            'masuk' => BarangMasuk::query()->firstOrFail()->id,
            'lampiran' => BarangMasukLampiran::query()->firstOrFail()->id,
            'keluar' => BarangKeluar::query()->firstOrFail()->id,
            'batch' => ImporBatch::query()->firstOrFail()->id,
            'rekon' => Rekonsiliasi::query()->firstOrFail()->id,
            'pengguna' => User::query()->firstOrFail()->id,
        ];
    }

    /** @return string[]|null daftar peran yang berhak; null = semua peran yang sudah masuk */
    private function peranBerhak(RuteLaravel $rute): ?array
    {
        foreach ($rute->gatherMiddleware() as $mw) {
            if (is_string($mw) && str_starts_with($mw, CheckRole::class . ':')) {
                return explode(',', substr($mw, strlen(CheckRole::class) + 1));
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function parameter(RuteLaravel $rute): array
    {
        $p = [];
        foreach ($rute->parameterNames() as $nama) {
            $p[$nama] = match ($nama) {
                'jenis' => 'stok',
                'nama' => 'simba-20260101-000000.sql.gz',
                default => $this->id[$nama] ?? 1,
            };
        }

        return $p;
    }

    public function test_setiap_halaman_get_terbuka_tanpa_galat_sesuai_peran(): void
    {
        Storage::fake('local');
        $this->siapkanData();

        $diperiksa = 0;
        foreach (Route::getRoutes()->getRoutes() as $rute) {
            if (! in_array('GET', $rute->methods(), true) || ! $rute->getName() || in_array($rute->getName(), ['login', 'storage.local'], true)) {
                continue;
            }
            $url = route($rute->getName(), $this->parameter($rute), true) . ($rute->getName() === 'api.barang.cari' || $rute->getName() === 'api.barang.cari_masuk' ? '?q=pen' : '');
            $berhak = $this->peranBerhak($rute);

            foreach (Peran::semua() as $peran) {
                $this->actingAs(User::query()->where('username', 'uji_' . $peran)->first() ?? $this->pengguna($peran));
                $respon = $this->get($url);
                $diperiksa++;
                $pesan = "{$peran} membuka {$rute->getName()} ({$url}) mendapat {$respon->getStatusCode()}";

                $this->assertLessThan(500, $respon->getStatusCode(), 'GALAT SERVER: ' . $pesan . ' ' . substr(strip_tags((string) $respon->getContent()), 0, 400));

                if ($berhak !== null && ! in_array($peran, $berhak, true)) {
                    $this->assertSame(403, $respon->getStatusCode(), $pesan . ' (seharusnya ditolak)');
                } elseif ($rute->getName() === 'cadangan.unduh') {
                    $this->assertSame(404, $respon->getStatusCode(), $pesan . ' (berkas tidak ada)');
                } else {
                    $this->assertSame(200, $respon->getStatusCode(), $pesan . ' (seharusnya terbuka)');
                }
            }
        }

        $this->assertGreaterThan(200, $diperiksa, 'jumlah pemeriksaan terlalu sedikit; rute tidak terbaca?');
    }
}
