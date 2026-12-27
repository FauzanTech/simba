<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Services\Laporan\Ekspor;
use App\Services\Laporan\LaporanBuilder;
use App\Services\PenyerahanRekapService;
use App\Support\Periode;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class LaporanController extends Controller
{
    public function __construct(private readonly LaporanBuilder $builder)
    {
    }

    public function index(): View
    {
        return view('laporan.index', [
            'dari' => Carbon::today()->startOfMonth()->toDateString(),
            'sampai' => Carbon::today()->toDateString(),
            'periode' => Periode::semua(Carbon::today()),
        ]);
    }

    public function tampil(Request $request, string $jenis): View
    {
        $data = ['l' => $this->susun($request, $jenis), 'jenis' => $jenis, 'query' => $request->query()];
        if ($jenis === 'pengambilan') {
            [$dari, $sampai] = $this->rentang($request);
            $data['penyerahan'] = app(PenyerahanRekapService::class)->ringkasan($dari, $sampai)
                + ['dari' => $dari, 'sampai' => $sampai, 'mode' => (string) $request->query('mode', 'barang')];
        }

        return view('laporan.tampil', $data);
    }

    /**
     * Rentang tanggal laporan berperiode. Periode cepat (hari ini, minggu ini, bulan lalu, ...) menggantikan tanggal
     * bebas bila dipilih.
     *
     * @return array{0: string, 1: string}
     */
    private function rentang(Request $request): array
    {
        $cepat = Periode::cari((string) $request->query('periode', ''), Carbon::today());

        return [
            $cepat['dari'] ?? $this->tanggal($request->query('dari')) ?? Carbon::today()->startOfMonth()->toDateString(),
            $cepat['sampai'] ?? $this->tanggal($request->query('sampai')) ?? Carbon::today()->toDateString(),
        ];
    }

    public function excel(Request $request, string $jenis): Response
    {
        $l = $this->susun($request, $jenis);

        return Ekspor::excel($l, $l['judul']);
    }

    public function pdf(Request $request, string $jenis): Response
    {
        $l = $this->susun($request, $jenis);

        return Ekspor::pdf($l, $l['judul'], $request->boolean('unduh'));
    }

    /** @return array<string, mixed> */
    private function susun(Request $request, string $jenis): array
    {
        // Kartu persediaan dan daftar BST memakai tanggal yang boleh kosong (= tanpa batas), bukan bawaan awal bulan.
        if ($jenis === 'kartu') {
            $barang = Barang::query()->find((int) $request->query('barang'));
            abort_if($barang === null, 404, 'Barang tidak ditemukan.');
            $dari = $this->tanggal($request->query('dari'));
            $sampai = $this->tanggal($request->query('sampai'));
            if ($dari !== null && $sampai !== null && $sampai < $dari) {
                abort(422, 'Tanggal “sampai” tidak boleh lebih awal dari tanggal “dari”.');
            }

            return $this->builder->kartuPersediaan($barang, $dari, $sampai);
        }
        if ($jenis === 'daftar-bst') {
            return $this->builder->daftarBst([
                'q' => $request->query('q', ''),
                'dari' => $this->tanggal($request->query('dari')),
                'sampai' => $this->tanggal($request->query('sampai')),
                'status' => $request->query('status'),
                'sakti' => $request->query('sakti'),
            ]);
        }

        [$dari, $sampai] = $this->rentang($request);
        if ($sampai < $dari) {
            abort(422, 'Tanggal “sampai” tidak boleh lebih awal dari tanggal “dari”.');
        }

        return match ($jenis) {
            'stok' => $this->builder->stokSaatIni($request->boolean('kosong')),
            'mutasi' => $this->builder->mutasiPeriode($dari, $sampai),
            'pengambilan' => $this->builder->rekapPengambilan($dari, $sampai, (string) $request->query('mode', 'barang')),
            'selisih' => $this->builder->selisihPenerimaan($dari, $sampai),
            'ketepatan' => $this->builder->ketepatanPencatatan($dari, $sampai, (string) $request->query('mode', 'ringkas')),
            default => abort(404),
        };
    }

    private function tanggal(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) ? $nilai : null;
    }
}
