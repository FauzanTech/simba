<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Services\AuditService;
use App\Support\Pesan;
use App\Support\Teks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BarangController extends Controller
{
    private const ATRIBUT = [
        'kode' => 'Kode barang',
        'nama_baku' => 'Nama barang',
        'satuan' => 'Satuan',
        'merek' => 'Merek',
        'tipe' => 'Tipe',
        'stok_minimum' => 'Stok minimum',
    ];

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', 'aktif');
        $stok = (string) $request->query('stok', '');

        $barang = Barang::query()
            ->saring($request->only(['q', 'status', 'kelompok', 'stok']) + ['status' => $status])
            ->orderBy('nama_baku')->paginate(50)->withQueryString();
        $kelompok = Barang::query()->select('kelompok', DB::raw('count(*) as jumlah'))
            ->groupBy('kelompok')->orderBy('kelompok')->get();

        return view('barang.index', compact('barang', 'kelompok', 'status', 'stok'));
    }

    public function baru(): View
    {
        return view('barang.form', ['barang' => new Barang()]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'regex:/^\d{10,20}$/', 'unique:barang,kode'],
            'nama_baku' => ['required', 'string', 'max:255'],
            'satuan' => ['required', 'string', 'max:50'],
            'merek' => ['nullable', 'string', 'max:100'],
            'tipe' => ['nullable', 'string', 'max:150'],
            'stok_minimum' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ], Pesan::validasi(), self::ATRIBUT);

        $nama = Teks::bersih($data['nama_baku']);
        if (Barang::query()->where('nama_kunci', Teks::kunci($nama))->exists()) {
            return back()->withInput()->withErrors(['nama_baku' => 'Sudah ada barang aktif dengan nama yang sama.']);
        }

        $barang = Barang::query()->create([
            'kode' => $data['kode'],
            'nama_baku' => $nama,
            'satuan' => Teks::bersih($data['satuan']),
            'merek' => Teks::bersih($data['merek'] ?? '') ?: null,
            'tipe' => Teks::bersih($data['tipe'] ?? '') ?: null,
            'stok_minimum' => (int) ($data['stok_minimum'] ?? 0),
            'aktif' => true,
        ]);
        AuditService::catat('tambah', 'barang', $barang->id, null, $barang->only(['kode', 'nama_baku', 'satuan']));

        $redirect = redirect()->route('barang.index', ['q' => $barang->kode])->with('sukses', 'Barang ditambahkan. Stok awalnya 0; isi lewat Barang Masuk atau Impor UC.');
        $mirip = $this->namaMirip($barang);
        if ($mirip !== []) {
            $redirect->with('peringatan', 'Ada barang aktif dengan nama mirip: ' . implode('; ', $mirip) . '. Pastikan bukan duplikat.');
        }

        return $redirect;
    }

    public function edit(Barang $barang): View
    {
        return view('barang.form', ['barang' => $barang, 'punyaMutasi' => $barang->mutasi()->exists()]);
    }

    public function perbarui(Request $request, Barang $barang): RedirectResponse
    {
        $data = $request->validate([
            'nama_baku' => ['required', 'string', 'max:255'],
            'satuan' => ['required', 'string', 'max:50'],
            'merek' => ['nullable', 'string', 'max:100'],
            'tipe' => ['nullable', 'string', 'max:150'],
            'stok_minimum' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ], Pesan::validasi(), self::ATRIBUT);

        $nama = Teks::bersih($data['nama_baku']);
        if ($barang->aktif) {
            $bentrok = Barang::query()->where('nama_kunci', Teks::kunci($nama))->where('id', '!=', $barang->id)->exists();
            if ($bentrok) {
                return back()->withInput()->withErrors(['nama_baku' => 'Sudah ada barang aktif lain dengan nama yang sama.']);
            }
        }

        $sebelum = $barang->only(['nama_baku', 'satuan', 'merek', 'tipe', 'stok_minimum']);
        $barang->nama_baku = $nama;
        // Satuan menentukan arti angka stok, jadi dikunci begitu barang punya riwayat mutasi.
        if (! $barang->mutasi()->exists()) {
            $barang->satuan = Teks::bersih($data['satuan']);
        }
        $barang->merek = Teks::bersih($data['merek'] ?? '') ?: null;
        $barang->tipe = Teks::bersih($data['tipe'] ?? '') ?: null;
        $barang->stok_minimum = (int) ($data['stok_minimum'] ?? 0);
        $barang->save();

        AuditService::catat('ubah', 'barang', $barang->id, $sebelum, $barang->only(['nama_baku', 'satuan', 'merek', 'tipe', 'stok_minimum']));

        return redirect()->route('barang.index', ['q' => $barang->kode, 'status' => 'semua'])->with('sukses', 'Data barang diperbarui.');
    }

    public function toggle(Barang $barang): RedirectResponse
    {
        if ($barang->aktif) {
            if ($barang->stok_saat_ini !== 0) {
                return back()->with('galat', 'Barang hanya bisa dinonaktifkan bila stoknya 0 (sekarang ' . $barang->stok_saat_ini . ').');
            }
            $barang->aktif = false;
        } else {
            $bentrok = Barang::query()->where('nama_kunci', Teks::kunci($barang->nama_baku))->where('id', '!=', $barang->id)->first();
            if ($bentrok) {
                return back()->with('galat', 'Tidak bisa diaktifkan: nama sama dengan barang aktif lain (kode ' . $bentrok->kode . ').');
            }
            $barang->aktif = true;
        }
        $barang->save();
        AuditService::catat($barang->aktif ? 'aktifkan' : 'nonaktifkan', 'barang', $barang->id);

        return back()->with('sukses', $barang->aktif ? 'Barang diaktifkan.' : 'Barang dinonaktifkan.');
    }

    /** Pencarian untuk layar Barang Keluar (ketik nama, tampil semua varian beserta sisa stok). */
    public function cari(Request $request): JsonResponse
    {
        $kata = trim((string) $request->query('q', ''));
        if (mb_strlen($kata) < 2) {
            return response()->json([]);
        }

        $hasil = Barang::query()->aktif()->cari($kata)
            ->orderByRaw('(stok_saat_ini > 0) desc')
            ->orderBy('nama_baku')
            ->limit(30)
            ->get(['id', 'kode', 'nama_baku', 'satuan', 'stok_saat_ini']);

        return response()->json($hasil->map(fn (Barang $b) => [
            'id' => $b->id,
            'kode' => $b->kode,
            'nama' => $b->nama_baku,
            'satuan' => $b->satuan,
            'stok' => (int) $b->stok_saat_ini,
        ])->values());
    }

    /** @return string[] */
    private function namaMirip(Barang $barang): array
    {
        $acuan = Teks::longgar($barang->nama_baku);

        return Barang::query()->aktif()->where('id', '!=', $barang->id)->get(['nama_baku'])
            ->filter(fn (Barang $b) => Teks::longgar($b->nama_baku) === $acuan)
            ->pluck('nama_baku')->take(3)->all();
    }
}
