<?php

namespace App\Http\Controllers;

use App\Models\JejakAudit;
use App\Services\AuditService;
use App\Services\Pencadangan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Halaman admin untuk cadangan database: buat sekarang, uji pemulihan, unduh. */
class CadanganController extends Controller
{
    public function index(): View
    {
        try {
            $layanan = Pencadangan::dariKonfigurasi();
            $daftar = $layanan->daftar();
            $folder = $layanan->folder();
            $galatKonfigurasi = null;
        } catch (RuntimeException $e) {
            $daftar = [];
            $folder = '';
            $galatKonfigurasi = $e->getMessage();
        }

        $terbaru = $daftar[0]['waktu'] ?? null;
        $basi = $terbaru === null || $terbaru->getTimestamp() < Carbon::now()->subHours(36)->getTimestamp();
        $riwayat = JejakAudit::query()->where('objek_tipe', 'sistem')
            ->whereIn('aksi', ['cadangan', 'cadangan_gagal', 'uji_pemulihan', 'unduh_cadangan'])
            ->orderByDesc('id')->limit(12)->get();

        return view('cadangan.index', [
            'daftar' => $daftar,
            'folder' => $folder,
            'salinan' => (string) config('simba.cadangan.salinan', ''),
            'basi' => $basi,
            'riwayat' => $riwayat,
            'galatKonfigurasi' => $galatKonfigurasi,
        ]);
    }

    public function buat(): RedirectResponse
    {
        @set_time_limit(300);
        try {
            $r = Pencadangan::dariKonfigurasi()->buat();
        } catch (Throwable $e) {
            AuditService::catat('cadangan_gagal', 'sistem', null, null, ['galat' => mb_substr($e->getMessage(), 0, 300)]);

            return back()->with('galat', 'Pencadangan gagal: ' . $e->getMessage());
        }
        AuditService::catat('cadangan', 'sistem', null, null, ['berkas' => basename($r['berkas']), 'ukuran' => $r['ukuran'], 'salinan' => $r['salinan'] !== null]);

        return back()->with('sukses', 'Cadangan dibuat: ' . basename($r['berkas']) . ' (' . number_format($r['ukuran'] / 1024, 1, ',', '.') . ' KB)'
            . ($r['salinan'] !== null ? ' dan disalin ke perangkat kedua.' : '. Folder salinan belum diatur, jadi cadangan hanya ada di satu perangkat.'));
    }

    public function uji(): RedirectResponse
    {
        @set_time_limit(600);
        try {
            $layanan = Pencadangan::dariKonfigurasi();
            $daftar = $layanan->daftar();
            if ($daftar === []) {
                return back()->with('galat', 'Belum ada cadangan untuk diuji.');
            }
            $h = $layanan->ujiPemulihan($layanan->folder() . DIRECTORY_SEPARATOR . $daftar[0]['nama']);
        } catch (Throwable $e) {
            AuditService::catat('uji_pemulihan', 'sistem', null, null, ['lulus' => false, 'galat' => mb_substr($e->getMessage(), 0, 300)]);

            return back()->with('galat', 'Uji pemulihan gagal: ' . $e->getMessage());
        }
        AuditService::catat('uji_pemulihan', 'sistem', null, null, ['lulus' => $h['lulus'], 'berkas' => $h['berkas'], 'barang' => $h['tabel']['barang'], 'mutasi' => $h['tabel']['mutasi_stok']]);

        if (! $h['lulus']) {
            return back()->with('galat', "Uji pemulihan {$h['berkas']} TIDAK LULUS: {$h['tidak_cocok']} barang stoknya tidak cocok dengan buku mutasi.");
        }

        return back()->with('sukses', "Uji pemulihan {$h['berkas']} LULUS: {$h['tabel']['barang']} barang dan {$h['tabel']['mutasi_stok']} mutasi terpulihkan, stok semua barang cocok dengan buku mutasi. Database sementara sudah dihapus.");
    }

    public function unduh(string $nama): Response
    {
        abort_unless(preg_match(Pencadangan::POLA_BERKAS, $nama) === 1, 404);
        try {
            $folder = Pencadangan::dariKonfigurasi()->folder();
        } catch (RuntimeException) {
            abort(404); // koneksi bukan MySQL/MariaDB: tidak ada cadangan yang bisa diunduh
        }
        $jalur = $folder . DIRECTORY_SEPARATOR . $nama;
        abort_unless(is_file($jalur), 404);
        AuditService::catat('unduh_cadangan', 'sistem', null, null, ['berkas' => $nama]);

        return response()->download($jalur, $nama);
    }
}
