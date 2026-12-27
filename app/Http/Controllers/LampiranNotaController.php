<?php

namespace App\Http\Controllers;

use App\Models\BarangMasuk;
use App\Models\BarangMasukLampiran;
use App\Services\LampiranNotaService;
use App\Support\Pesan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class LampiranNotaController extends Controller
{
    public function __construct(private readonly LampiranNotaService $layanan)
    {
    }

    public function simpan(Request $request, BarangMasuk $masuk): RedirectResponse
    {
        if ($masuk->dibatalkan()) {
            return back()->with('galat', 'BST yang dibatalkan tidak menerima lampiran baru.');
        }
        $request->validate(LampiranNotaService::aturan(true), array_merge(Pesan::validasi(), LampiranNotaService::pesan()), ['lampiran' => 'Lampiran']);

        $files = $request->file('lampiran', []);
        $files = is_array($files) ? $files : [$files];
        $sisa = $this->layanan->sisaKuota($masuk);
        if (count($files) > $sisa) {
            return back()->with('galat', "Kuota lampiran BST ini tinggal {$sisa}. Kurangi berkas yang diunggah atau hapus lampiran lama.");
        }

        $ok = 0;
        $gagal = [];
        foreach ($files as $berkas) {
            try {
                $this->layanan->simpan($masuk, $berkas, (int) $request->user()->id);
                $ok++;
            } catch (RuntimeException $e) {
                $gagal[] = $berkas->getClientOriginalName() . ': ' . $e->getMessage();
            }
        }

        $respon = back();
        if ($ok > 0) {
            $respon = $respon->with('sukses', "{$ok} lampiran ditambahkan.");
        }

        return $gagal === [] ? $respon : $respon->with('galat', implode(' ', $gagal));
    }

    public function unduh(Request $request, BarangMasuk $masuk, BarangMasukLampiran $lampiran): Response
    {
        abort_unless($lampiran->barang_masuk_id === $masuk->id, 404);
        $disk = $this->layanan->disk();
        abort_unless($disk->exists($lampiran->jalur), 404, 'Berkas lampiran tidak ditemukan di penyimpanan.');

        $header = ['Content-Type' => $lampiran->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];
        if ($lampiran->gambar()) {
            $header['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; sandbox";
        }

        return $disk->response($lampiran->jalur, $lampiran->nama_asli, $header, $request->boolean('unduh') ? 'attachment' : 'inline');
    }

    public function hapus(BarangMasuk $masuk, BarangMasukLampiran $lampiran): RedirectResponse
    {
        abort_unless($lampiran->barang_masuk_id === $masuk->id, 404);
        if ($masuk->dibatalkan()) {
            return back()->with('galat', 'Lampiran BST yang dibatalkan tidak dapat dihapus.');
        }
        $this->layanan->hapus($lampiran);

        return back()->with('sukses', 'Lampiran dihapus (tercatat di jejak audit).');
    }
}
