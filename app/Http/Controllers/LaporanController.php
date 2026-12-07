<?php

namespace App\Http\Controllers;

use App\Services\Laporan\Ekspor;
use App\Services\Laporan\LaporanBuilder;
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
        ]);
    }

    public function tampil(Request $request, string $jenis): View
    {
        return view('laporan.tampil', ['l' => $this->susun($request, $jenis), 'jenis' => $jenis, 'query' => $request->query()]);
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
        $dari = $this->tanggal($request->query('dari')) ?? Carbon::today()->startOfMonth()->toDateString();
        $sampai = $this->tanggal($request->query('sampai')) ?? Carbon::today()->toDateString();
        if ($sampai < $dari) {
            abort(422, 'Tanggal “sampai” tidak boleh lebih awal dari tanggal “dari”.');
        }

        return match ($jenis) {
            'stok' => $this->builder->stokSaatIni($request->boolean('kosong')),
            'mutasi' => $this->builder->mutasiPeriode($dari, $sampai),
            'pengambilan' => $this->builder->rekapPengambilan($dari, $sampai, (string) $request->query('mode', 'barang')),
            default => abort(404),
        };
    }

    private function tanggal(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) ? $nilai : null;
    }
}
