<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Rekonsiliasi;
use App\Services\Laporan\LaporanBuilder;
use App\Services\PenyerahanRekapService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $hariIni = Carbon::today();

        $ringkas = [
            'barang_aktif' => Barang::query()->aktif()->count(),
            'stok_kosong' => Barang::query()->aktif()->where('stok_saat_ini', '<=', 0)->count(),
            'menipis' => Barang::query()->aktif()
                ->where('stok_minimum', '>', 0)
                ->where('stok_saat_ini', '>', 0)
                ->whereColumn('stok_saat_ini', '<', 'stok_minimum')
                ->count(),
            'nota_hari_ini' => BarangKeluar::query()->where('status', 'terbit')->whereDate('tanggal', $hariIni->toDateString())->count(),
            'bst_belum_sakti' => BarangMasuk::query()->where('status', 'terbit')->whereNull('diinput_sakti_pada')->count(),
            'nota_bulan_ini' => BarangKeluar::query()->where('status', 'terbit')
                ->whereYear('tanggal', $hariIni->year)->whereMonth('tanggal', $hariIni->month)->count(),
            // Baris penerimaan yang jumlah terimanya berbeda dari nota (FR-32), 30 hari terakhir, BST yang masih berlaku.
            'tepat_30_hari' => app(LaporanBuilder::class)->ketepatanRingkas($hariIni->copy()->subDays(30)->toDateString(), $hariIni->toDateString()),
            'selisih_30_hari' => DB::table('barang_masuk_rinci as r')
                ->join('barang_masuk as m', 'm.id', '=', 'r.barang_masuk_id')
                ->where('m.status', 'terbit')->where('r.selisih', '<>', 0)
                ->where('m.tanggal', '>=', $hariIni->copy()->subDays(30)->toDateString())->count(),
        ];

        $susulan = app(PenyerahanRekapService::class)->susulan();
        $ringkas['susulan_serah'] = $susulan->count();
        $ringkas['susulan_serah_dari'] = $susulan->min('tanggal');

        $terbaru = BarangKeluar::query()->latest('id')->limit(8)->get();
        $bstTerbaru = BarangMasuk::query()
            ->withCount(['rinci as selisih_count' => fn ($q) => $q->where('selisih', '<>', 0)])
            ->latest('id')->limit(8)->get();
        $rekon = Rekonsiliasi::query()->latest('id')->first();
        $rekonPerluTindak = $rekon === null ? 0
            : (int) $rekon->jumlah_selisih + (int) $rekon->jumlah_satuan_beda + (int) $rekon->jumlah_hanya_sakti + (int) $rekon->jumlah_hanya_simba;

        $kritis = Barang::query()->aktif()
            ->where(function ($q) {
                $q->where('stok_saat_ini', '<=', 0)
                    ->orWhere(function ($q2) {
                        $q2->where('stok_minimum', '>', 0)->whereColumn('stok_saat_ini', '<', 'stok_minimum');
                    });
            })
            ->orderBy('stok_saat_ini')->orderBy('nama_baku')->limit(8)->get();

        return view('dashboard', compact('ringkas', 'terbaru', 'bstTerbaru', 'rekon', 'rekonPerluTindak', 'kritis') + ['arus' => $this->arusMingguan($hariIni)]);
    }

    /**
     * Jumlah BST dan nota terbit per minggu (Senin sampai Minggu) selama 12 minggu, termasuk minggu berjalan.
     *
     * @return array{minggu: list<array{label: string, pendek: string, masuk: int, keluar: int}>, maks: int, total: int}
     */
    private function arusMingguan(Carbon $hariIni): array
    {
        $awal = $hariIni->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(11);
        $perMinggu = fn (string $tabel): array => DB::table($tabel)
            ->where('status', 'terbit')
            ->where('tanggal', '>=', $awal->toDateString())
            ->pluck('tanggal')
            ->countBy(fn ($tanggal): string => Carbon::parse($tanggal)->startOfWeek(Carbon::MONDAY)->toDateString())
            ->all();
        $masuk = $perMinggu('barang_masuk');
        $keluar = $perMinggu('barang_keluar');

        $minggu = [];
        for ($i = 0; $i < 12; $i++) {
            $senin = $awal->copy()->addWeeks($i);
            $kunci = $senin->toDateString();
            $minggu[] = [
                'label' => $senin->format('d/m/Y').' s.d. '.$senin->copy()->addDays(6)->format('d/m/Y'),
                'pendek' => $senin->format('d/m'),
                'masuk' => $masuk[$kunci] ?? 0,
                'keluar' => $keluar[$kunci] ?? 0,
            ];
        }
        $jumlah = [...array_column($minggu, 'masuk'), ...array_column($minggu, 'keluar')];

        return ['minggu' => $minggu, 'maks' => max(1, ...$jumlah), 'total' => array_sum($jumlah)];
    }
}
