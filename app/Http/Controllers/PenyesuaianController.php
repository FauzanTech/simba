<?php

namespace App\Http\Controllers;

use App\Exceptions\PeriodeTerkunci;
use App\Models\Barang;
use App\Models\MutasiStok;
use App\Services\AuditService;
use App\Services\StokService;
use App\Support\Pesan;
use App\Support\Teks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/** Penyesuaian stok (koreksi tanpa menghapus riwayat): selalu beralasan, selalu tercatat sebagai mutasi. */
class PenyesuaianController extends Controller
{
    public function __construct(private readonly StokService $stok)
    {
    }

    public function index(Request $request): View
    {
        $kata = trim((string) $request->query('q', ''));
        $hasil = collect();
        if (mb_strlen($kata) >= 2) {
            $hasil = Barang::query()->cari($kata)->orderByDesc('aktif')->orderBy('nama_baku')->limit(20)->get();
        }

        $barang = $request->filled('barang') ? Barang::query()->find((int) $request->query('barang')) : null;
        $target = $request->query('target');
        $target = is_numeric($target) ? (int) $target : null;

        $riwayat = MutasiStok::query()->with(['barang', 'pembuat'])
            ->where('jenis', 'penyesuaian')->whereNull('membatalkan_id')
            ->orderByDesc('id')->limit(30)->get();

        return view('penyesuaian.index', [
            'kata' => $kata,
            'hasil' => $hasil,
            'barang' => $barang,
            'target' => $target,
            'riwayat' => $riwayat,
            'hariIni' => Carbon::today()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'barang_id' => ['required', 'integer', 'exists:barang,id'],
            'mode' => ['required', Rule::in(['tambah', 'kurang', 'set'])],
            'jumlah' => ['required', 'integer', 'min:0', 'max:2000000000'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'alasan' => ['required', 'string', 'min:5', 'max:200'],
        ], array_merge(Pesan::validasi(), [
            'alasan.min' => 'Alasan penyesuaian minimal :min karakter.',
            'tanggal.before_or_equal' => 'Tanggal penyesuaian tidak boleh di masa depan.',
        ]), [
            'barang_id' => 'Barang',
            'mode' => 'Jenis penyesuaian',
            'jumlah' => 'Jumlah',
            'tanggal' => 'Tanggal',
            'alasan' => 'Alasan',
        ]);

        if ($data['mode'] !== 'set' && (int) $data['jumlah'] < 1) {
            return back()->withInput()->withErrors(['jumlah' => 'Jumlah minimal 1.']);
        }

        try {
            $hasil = DB::transaction(function () use ($data) {
                $barang = $this->stok->kunci([(int) $data['barang_id']])->first();
                $n = (int) $data['jumlah'];
                $sebelum = (int) $barang->stok_saat_ini;
                $delta = match ($data['mode']) {
                    'tambah' => $n,
                    'kurang' => -$n,
                    default => $n - $sebelum,
                };
                if ($delta === 0) {
                    throw new RuntimeException('Tidak ada perubahan: stok sudah sama dengan angka yang dimasukkan.');
                }

                // Barang nonaktif yang stoknya jadi positif harus aktif lagi (nonaktif hanya untuk stok 0).
                if (! $barang->aktif && $sebelum + $delta > 0) {
                    $bentrok = Barang::query()->where('nama_kunci', Teks::kunci($barang->nama_baku))->where('id', '!=', $barang->id)->exists();
                    if ($bentrok) {
                        throw ValidationException::withMessages(['barang_id' => 'Barang ini nonaktif dan namanya kembar dengan barang aktif lain, jadi tidak bisa diberi stok. Pilih barang aktif tersebut.']);
                    }
                    $barang->aktif = true;
                    $barang->save();
                }

                $alasan = Teks::bersih($data['alasan']);
                $this->stok->catat($barang, 'penyesuaian', $delta, $data['tanggal'], 'penyesuaian', null, 'Penyesuaian: ' . $alasan);
                AuditService::catat('penyesuaian', 'barang', $barang->id, ['stok' => $sebelum], ['stok' => $sebelum + $delta, 'selisih' => $delta, 'alasan' => $alasan]);

                return ['barang' => $barang, 'sebelum' => $sebelum, 'delta' => $delta];
            });
        } catch (PeriodeTerkunci $e) {
            return back()->withInput()->withErrors(['tanggal' => $e->getMessage()]);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['jumlah' => $e->getMessage()]);
        }

        $b = $hasil['barang'];
        $tanda = $hasil['delta'] > 0 ? '+' : '';

        return redirect()->route('penyesuaian.index', ['barang' => $b->id])->with(
            'sukses',
            "Stok {$b->nama_baku} disesuaikan: {$hasil['sebelum']} menjadi {$b->stok_saat_ini} {$b->satuan} ({$tanda}{$hasil['delta']})."
        );
    }
}
