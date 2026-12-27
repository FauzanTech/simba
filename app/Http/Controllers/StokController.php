<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\Kategori;
use App\Models\MutasiStok;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StokController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', 'aktif');
        $stok = (string) $request->query('stok', '');

        $barang = Barang::query()
            ->saring($request->only(['q', 'status', 'kelompok', 'kategori', 'stok']) + ['status' => $status])
            ->orderBy('nama_baku')->paginate(50)->withQueryString();
        $kelompok = Barang::query()->select('kelompok', DB::raw('count(*) as jumlah'))->whereNotNull('kelompok')
            ->groupBy('kelompok')->orderBy('kelompok')->get();

        $kategori = Kategori::query()->orderBy('nama')->get();

        return view('stok.index', compact('barang', 'kelompok', 'kategori', 'status', 'stok'));
    }

    /** Kartu persediaan: riwayat mutasi satu barang dengan saldo berjalan (FR-51). */
    public function kartu(Request $request, Barang $barang): View
    {
        $dari = $this->tanggalAman($request->query('dari'));
        $sampai = $this->tanggalAman($request->query('sampai'));

        $semua = MutasiStok::query()->with('pembuat')->where('barang_id', $barang->id)->orderBy('tanggal')->orderBy('id')->get();

        $saldo = 0;
        $saldoAwal = 0;
        $baris = [];
        foreach ($semua as $m) {
            $tgl = $m->tanggal->toDateString();
            $saldo += $m->jumlah;
            if ($dari !== null && $tgl < $dari) {
                $saldoAwal = $saldo;

                continue;
            }
            if ($sampai !== null && $tgl > $sampai) {
                continue;
            }
            $baris[] = ['mutasi' => $m, 'saldo' => $saldo];
        }

        return view('stok.kartu', compact('barang', 'baris', 'saldoAwal', 'dari', 'sampai'));
    }

    private function tanggalAman(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) ? $nilai : null;
    }
}
