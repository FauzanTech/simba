<?php

namespace Tests\Feature;

use App\Models\BarangMasuk;
use App\Models\BarangMasukLampiran;
use App\Models\JejakAudit;
use App\Support\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MembuatBst;
use Tests\TestCase;

/** FR-37: lampiran nota (PDF/JPG/PNG) pada BST, disimpan di luar folder web. */
class LampiranNotaTest extends TestCase
{
    use MembuatBst;
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj<< /Type /Catalog >>endobj\ntrailer<< /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** Berkas sungguhan (jenisnya ditebak dari ISI, seperti peramban sungguhan), bukan UploadedFile::fake(). */
    private function berkas(string $nama, string $isi): UploadedFile
    {
        $jalur = (string) tempnam(sys_get_temp_dir(), 'lamp');
        file_put_contents($jalur, $isi);

        return new UploadedFile($jalur, $nama, null, null, true);
    }

    private function pdf(string $nama = 'nota.pdf'): UploadedFile
    {
        return $this->berkas($nama, self::PDF);
    }

    private function gambar(string $nama, string $jenis = 'jpeg'): UploadedFile
    {
        $im = imagecreatetruecolor(40, 20);
        $jalur = (string) tempnam(sys_get_temp_dir(), 'img');
        match ($jenis) {
            'png' => imagepng($im, $jalur),
            'gif' => imagegif($im, $jalur),
            default => imagejpeg($im, $jalur),
        };

        return new UploadedFile($jalur, $nama, null, null, true);
    }

    private function bst(): BarangMasuk
    {
        return $this->terbitkanBst($this->barangKertas());
    }

    public function test_lampiran_ikut_tersimpan_saat_bst_terbit(): void
    {
        $b = $this->barangKertas();
        $isiPdf = self::PDF;

        $this->post(route('masuk.store'), $this->dataBst($b) + ['lampiran' => [$this->gambar('foto nota.jpg'), $this->pdf('faktur.pdf')]])
            ->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $masuk = BarangMasuk::query()->firstOrFail();
        $daftar = $masuk->lampiran;
        $this->assertCount(2, $daftar);
        $pdf = $daftar->firstWhere('nama_asli', 'faktur.pdf');
        $this->assertSame('application/pdf', $pdf->mime);
        $this->assertSame(strlen($isiPdf), $pdf->ukuran);
        $this->assertSame(hash('sha256', $isiPdf), $pdf->sha256);
        $this->assertSame($this->penggunaDengan()->id, $pdf->diunggah_oleh);
        $this->assertMatchesRegularExpression('#^lampiran-nota/\d{4}/[0-9a-z]{26}\.pdf$#', $pdf->jalur, 'nama berkas dibuat sistem');
        Storage::disk('local')->assertExists($pdf->jalur);
        $this->assertSame('image/jpeg', $daftar->firstWhere('nama_asli', 'foto nota.jpg')->mime);

        $this->assertSame(2, JejakAudit::query()->where('aksi', 'unggah_lampiran')->where('objek_id', $masuk->id)->count());
        $this->assertSame(hash('sha256', $isiPdf), JejakAudit::query()->where('aksi', 'unggah_lampiran')->get()->map(fn ($a) => $a->sesudah['sha256'])->first(fn ($h) => $h === hash('sha256', $isiPdf)));
    }

    public function test_berkas_tidak_sah_ditolak_sebelum_bst_terbit(): void
    {
        $b = $this->barangKertas();
        $this->actingAs($this->penggunaDengan());

        $kasus = [
            'skrip PHP menyamar jadi PDF' => $this->berkas('nota.pdf', "<?php echo 'halo'; ?>"),
            'program .exe' => $this->berkas('nota.exe', "MZ\x90\x00\x03\x00\x00\x00"),
            'gambar GIF' => $this->gambar('nota.gif', 'gif'),
            'HTML menyamar jadi JPG' => $this->berkas('nota.jpg', '<html><script>alert(1)</script></html>'),
            'PDF melebihi batas ukuran' => $this->berkas('besar.pdf', "%PDF-1.4\n" . str_repeat('0', 9 * 1024 * 1024)),
        ];
        foreach ($kasus as $nama => $berkas) {
            $this->post(route('masuk.store'), $this->dataBst($b) + ['lampiran' => [$berkas]])->assertSessionHasErrors('lampiran.0');
            $this->assertSame(0, BarangMasuk::query()->count(), "$nama: BST tidak boleh terbit");
        }
        $this->assertSame(0, BarangMasukLampiran::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_maksimal_lima_berkas_sekali_unggah(): void
    {
        $b = $this->barangKertas();
        $enam = array_map(fn ($i) => $this->pdf("n$i.pdf"), range(1, 6));

        $this->post(route('masuk.store'), $this->dataBst($b) + ['lampiran' => $enam])->assertSessionHasErrors('lampiran');
        $this->assertSame(0, BarangMasuk::query()->count());
    }

    public function test_unggah_dari_halaman_bst_dan_kuota_total_sepuluh(): void
    {
        $masuk = $this->bst();
        $this->actingAs($this->penggunaDengan());

        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('a.pdf'), $this->pdf('b.pdf'), $this->pdf('c.pdf'), $this->pdf('d.pdf'), $this->pdf('e.pdf')]])
            ->assertSessionHas('sukses', '5 lampiran ditambahkan.');
        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('f.pdf'), $this->pdf('g.pdf'), $this->pdf('h.pdf')]])->assertSessionHas('sukses');
        $this->assertSame(8, $masuk->lampiran()->count());

        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('i.pdf'), $this->pdf('j.pdf'), $this->pdf('k.pdf')]])
            ->assertSessionHas('galat');
        $this->assertSame(8, $masuk->lampiran()->count(), 'melebihi sisa kuota: tidak ada yang disimpan');

        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('i.pdf'), $this->pdf('j.pdf')]])->assertSessionHas('sukses');
        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('l.pdf')]])->assertSessionHas('galat');
        $this->assertSame(10, $masuk->lampiran()->count());

        $this->post(route('masuk.lampiran.simpan', $masuk), [])->assertSessionHasErrors('lampiran');
    }

    public function test_unduh_butuh_login_dan_hanya_untuk_bst_pemiliknya(): void
    {
        $masuk = $this->bst();
        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('nota.pdf'), $this->gambar('foto.png', 'png')]])->assertSessionHasNoErrors();
        $pdf = $masuk->lampiran()->where('nama_asli', 'nota.pdf')->firstOrFail();
        $png = $masuk->lampiran()->where('nama_asli', 'foto.png')->firstOrFail();
        $lain = $this->terbitkanBst(\App\Models\Barang::query()->firstOrFail(), [], ['penyedia_nama' => 'CV Lain']);

        $this->app['auth']->forgetGuards();
        $this->get(route('masuk.lampiran.unduh', [$masuk, $pdf]))->assertRedirect(route('login'));

        foreach (Peran::semua() as $peran) {
            $this->actingAs($this->penggunaDengan($peran));
            $r = $this->get(route('masuk.lampiran.unduh', [$masuk, $pdf]))->assertOk();
            $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
            $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
            $this->assertStringContainsString('inline', (string) $r->headers->get('Content-Disposition'));
            $this->assertSame(self::PDF, $r->streamedContent(), 'isi yang diunduh sama dengan yang diunggah');
        }

        $this->get(route('masuk.lampiran.unduh', ['masuk' => $masuk, 'lampiran' => $pdf, 'unduh' => 1]))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=nota.pdf');
        $this->get(route('masuk.lampiran.unduh', [$masuk, $png]))->assertOk()->assertHeader('Content-Security-Policy');
        $this->get(route('masuk.lampiran.unduh', [$lain, $pdf]))->assertNotFound();

        Storage::disk('local')->delete($pdf->jalur);
        $this->get(route('masuk.lampiran.unduh', [$masuk, $pdf]))->assertNotFound();
    }

    public function test_hanya_pengurus_dan_admin_boleh_menambah_atau_menghapus(): void
    {
        $masuk = $this->bst();
        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf()]])->assertSessionHasNoErrors();
        $lampiran = $masuk->lampiran()->firstOrFail();

        foreach ([Peran::OPERATOR, Peran::BENDAHARA, Peran::PPK, Peran::PIMPINAN] as $peran) {
            $this->actingAs($this->penggunaDengan($peran));
            $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('x.pdf')]])->assertForbidden();
            $this->delete(route('masuk.lampiran.hapus', [$masuk, $lampiran]))->assertForbidden();
            $this->get(route('masuk.show', $masuk))->assertOk()->assertDontSee('Tambah lampiran');
        }
        $this->assertSame(1, $masuk->lampiran()->count());

        $this->actingAs($this->penggunaDengan(Peran::ADMIN));
        $this->get(route('masuk.show', $masuk))->assertOk()->assertSee('Tambah lampiran')->assertSee('nota.pdf');
        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('admin.pdf')]])->assertSessionHas('sukses');
    }

    public function test_hapus_lampiran_menghapus_berkas_dan_tercatat_di_audit(): void
    {
        $masuk = $this->bst();
        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('nota.pdf')]]);
        $lampiran = $masuk->lampiran()->firstOrFail();
        Storage::disk('local')->assertExists($lampiran->jalur);

        $this->delete(route('masuk.lampiran.hapus', [$masuk, $lampiran]))->assertSessionHas('sukses');

        $this->assertSame(0, BarangMasukLampiran::query()->count());
        Storage::disk('local')->assertMissing($lampiran->jalur);
        $audit = JejakAudit::query()->where('aksi', 'hapus_lampiran')->firstOrFail();
        $this->assertSame($masuk->id, $audit->objek_id);
        // assertEquals: kolom JSON asli MySQL 8 menyusun ulang urutan kunci, isinya sama.
        $this->assertEquals(['berkas' => 'nota.pdf', 'ukuran' => strlen(self::PDF), 'jenis' => 'application/pdf', 'sha256' => hash('sha256', self::PDF)], $audit->sebelum);

        $lain = $this->terbitkanBst(\App\Models\Barang::query()->firstOrFail(), [], ['penyedia_nama' => 'CV Lain']);
        $this->post(route('masuk.lampiran.simpan', $lain), ['lampiran' => [$this->pdf('lain.pdf')]]);
        $milikLain = $lain->lampiran()->firstOrFail();
        $this->delete(route('masuk.lampiran.hapus', [$masuk, $milikLain]))->assertNotFound();
        $this->assertSame(1, $lain->lampiran()->count(), 'tidak bisa menghapus lampiran BST lain lewat URL BST ini');
    }

    public function test_bst_dibatalkan_membeku_tidak_menerima_dan_tidak_melepas_lampiran(): void
    {
        $masuk = $this->bst();
        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('nota.pdf')]]);
        $lampiran = $masuk->lampiran()->firstOrFail();
        $this->post(route('masuk.batal', $masuk), ['alasan' => 'salah input'])->assertSessionHasNoErrors();

        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('baru.pdf')]])->assertSessionHas('galat');
        $this->delete(route('masuk.lampiran.hapus', [$masuk, $lampiran]))->assertSessionHas('galat');
        $this->assertSame(1, $masuk->lampiran()->count());
        Storage::disk('local')->assertExists($lampiran->jalur);
        $this->get(route('masuk.lampiran.unduh', [$masuk, $lampiran]))->assertOk();
        $this->get(route('masuk.show', $masuk))->assertOk()->assertDontSee('Tambah lampiran');
    }

    public function test_nama_berkas_dibersihkan_dan_lokasi_dibuat_sistem(): void
    {
        $masuk = $this->bst();

        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('../../etc/passwd.pdf'), $this->pdf('..\\..\\windows\\evil.pdf')]])->assertSessionHasNoErrors();

        $nama = $masuk->lampiran()->pluck('nama_asli')->all();
        $this->assertSame(['passwd.pdf', 'evil.pdf'], $nama);
        foreach ($masuk->lampiran as $l) {
            $this->assertStringStartsWith('lampiran-nota/', $l->jalur);
            $this->assertStringNotContainsString('..', $l->jalur);
            $this->assertStringNotContainsString('passwd', $l->jalur);
            $this->assertStringNotContainsString('evil', $l->jalur);
        }
    }

    public function test_berkas_tidak_bisa_dibuka_lewat_url_publik(): void
    {
        $masuk = $this->bst();
        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf()]]);
        $l = $masuk->lampiran()->firstOrFail();

        // Disk lampiran berada di storage/app/private, bukan di folder yang dilayani web server.
        $this->assertStringStartsNotWith(public_path(), (string) config('filesystems.disks.local.root'));
        $this->assertStringEndsWith('private', (string) config('filesystems.disks.local.root'));
        $this->assertNotSame('public', config('simba.lampiran.disk'));
        // Laravel menyediakan rute /storage/{path} untuk disk lokal, tetapi hanya untuk tautan bertanda tangan.
        foreach ([$this->penggunaDengan(), null] as $pengguna) {
            $pengguna ? $this->actingAs($pengguna) : $this->app['auth']->forgetGuards();
            $this->assertContains($this->get('/storage/' . $l->jalur)->getStatusCode(), [403, 404], 'URL /storage tanpa tanda tangan harus ditolak');
        }
    }

    public function test_halaman_bst_menampilkan_tautan_lampiran(): void
    {
        $masuk = $this->bst();
        $this->post(route('masuk.lampiran.simpan', $masuk), ['lampiran' => [$this->pdf('nota-cv-sumber.pdf')]]);
        $l = $masuk->lampiran()->firstOrFail();

        $this->get(route('masuk.show', $masuk))->assertOk()
            ->assertSee('Lampiran nota')->assertSee('nota-cv-sumber.pdf')
            ->assertSee(route('masuk.lampiran.unduh', [$masuk, $l]), false)->assertSee('PDF');
    }
}
