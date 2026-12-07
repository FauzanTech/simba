<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use Illuminate\Support\Carbon;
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
        ];

        $terbaru = BarangKeluar::query()->latest('id')->limit(8)->get();

        $kritis = Barang::query()->aktif()
            ->where(function ($q) {
                $q->where('stok_saat_ini', '<=', 0)
                    ->orWhere(function ($q2) {
                        $q2->where('stok_minimum', '>', 0)->whereColumn('stok_saat_ini', '<', 'stok_minimum');
                    });
            })
            ->orderBy('stok_saat_ini')->orderBy('nama_baku')->limit(8)->get();

        return view('dashboard', compact('ringkas', 'terbaru', 'kritis'));
    }
}
