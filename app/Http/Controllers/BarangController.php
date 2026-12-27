<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\Kategori;
use App\Models\Pengaturan;
use App\Models\SatuanBarang;
use App\Services\AuditService;
use App\Support\NamaMirip;
use App\Support\Pesan;
use App\Support\Teks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
        'kategori_id' => 'Kategori',
        'satuan_nama' => 'Nama satuan',
        'faktor' => 'Faktor konversi',
    ];

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', 'aktif');
        $stok = (string) $request->query('stok', '');

        $barang = Barang::query()
            ->saring($request->only(['q', 'status', 'kelompok', 'kategori', 'stok']) + ['status' => $status])
            ->with('kategori')->orderBy('nama_baku')->paginate(50)->withQueryString();
        $kelompok = Barang::query()->select('kelompok', DB::raw('count(*) as jumlah'))->whereNotNull('kelompok')
            ->groupBy('kelompok')->orderBy('kelompok')->get();

        $kategori = Kategori::query()->orderBy('nama')->get();

        return view('barang.index', compact('barang', 'kelompok', 'kategori', 'status', 'stok'));
    }

    public function baru(): View
    {
        return view('barang.form', [
            'barang' => new Barang(['stok_minimum' => Pengaturan::stokMinimumBawaan()]),
            'kategori' => Kategori::query()->orderBy('nama')->get(),
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['nullable', 'regex:/^\d{10,20}$/', 'unique:barang,kode'],
            'nama_baku' => ['required', 'string', 'max:255'],
            'satuan' => ['required', 'string', 'max:50'],
            'merek' => ['nullable', 'string', 'max:100'],
            'tipe' => ['nullable', 'string', 'max:150'],
            'stok_minimum' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'kategori_id' => ['nullable', 'integer', 'exists:kategori,id'],
        ], Pesan::validasi(), self::ATRIBUT);

        $nama = Teks::bersih($data['nama_baku']);
        if (Barang::query()->where('nama_kunci', Teks::kunci($nama))->exists()) {
            return back()->withInput()->withErrors(['nama_baku' => 'Sudah ada barang aktif dengan nama yang sama.']);
        }

        // Barang baru belum tentu sudah punya kode SAKTI saat BST dibuat: beri kode sementara, ganti lewat Ubah.
        $kode = Teks::bersih($data['kode'] ?? '') ?: $this->kodeSementara();
        $barang = Barang::query()->create([
            'kode' => $kode,
            'nama_baku' => $nama,
            'satuan' => Teks::bersih($data['satuan']),
            'merek' => Teks::bersih($data['merek'] ?? '') ?: null,
            'tipe' => Teks::bersih($data['tipe'] ?? '') ?: null,
            'stok_minimum' => (int) ($data['stok_minimum'] ?? Pengaturan::stokMinimumBawaan()),
            'kategori_id' => ! empty($data['kategori_id']) ? (int) $data['kategori_id'] : null,
            'aktif' => true,
        ]);
        AuditService::catat('tambah', 'barang', $barang->id, null, $barang->only(['kode', 'nama_baku', 'satuan', 'kategori_id']));

        $pesan = 'Barang ditambahkan. Stok awalnya 0; isi lewat Barang Masuk.';
        if ($barang->kodeSementara()) {
            $pesan .= ' Kodenya masih sementara ('.$barang->kode.'): ganti dengan kode SAKTI lewat Ubah setelah barangnya diinput di SAKTI.';
        }
        $redirect = redirect()->route('barang.index', ['q' => $barang->kode])->with('sukses', $pesan);
        $mirip = $this->peringatanMirip($barang);
        if ($mirip !== null) {
            $redirect->with('peringatan', $mirip);
        }
        $varian = $this->infoVarian($barang);
        if ($varian !== null) {
            $redirect->with('info', $varian);
        }

        return $redirect;
    }

    public function edit(Barang $barang): View
    {
        $barang->load('satuanTambahan');

        return view('barang.form', [
            'barang' => $barang,
            'kategori' => Kategori::query()->orderBy('nama')->get(),
            'punyaMutasi' => $barang->mutasi()->exists(),
            'maksSatuan' => Pengaturan::maksSatuanTambahan(),
        ]);
    }

    public function perbarui(Request $request, Barang $barang): RedirectResponse
    {
        // Satuan menentukan arti angka stok, jadi dikunci begitu barang punya riwayat mutasi (kolomnya tidak ikut terkirim).
        $satuanTerkunci = $barang->mutasi()->exists();
        $aturan = [
            'nama_baku' => ['required', 'string', 'max:255'],
            'satuan' => [$satuanTerkunci ? 'nullable' : 'required', 'string', 'max:50'],
            'merek' => ['nullable', 'string', 'max:100'],
            'tipe' => ['nullable', 'string', 'max:150'],
            'stok_minimum' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'kategori_id' => ['nullable', 'integer', 'exists:kategori,id'],
        ];
        $sementara = $barang->kodeSementara();
        if ($sementara) {
            $aturan['kode'] = ['nullable', 'regex:/^\d{10,20}$/', Rule::unique('barang', 'kode')->ignore($barang->id)];
        }
        $data = $request->validate($aturan, Pesan::validasi(), self::ATRIBUT);

        $nama = Teks::bersih($data['nama_baku']);
        if ($barang->aktif) {
            $bentrok = Barang::query()->where('nama_kunci', Teks::kunci($nama))->where('id', '!=', $barang->id)->exists();
            if ($bentrok) {
                return back()->withInput()->withErrors(['nama_baku' => 'Sudah ada barang aktif lain dengan nama yang sama.']);
            }
        }

        $sebelum = $barang->only(['kode', 'nama_baku', 'satuan', 'merek', 'tipe', 'stok_minimum', 'kategori_id']);
        $namaBerubah = Teks::kunci($nama) !== Teks::kunci((string) $barang->nama_baku);
        $barang->nama_baku = $nama;
        if (! $satuanTerkunci) {
            $barang->satuan = Teks::bersih($data['satuan']);
        }
        if ($sementara && ! empty($data['kode'])) {
            $barang->kode = $data['kode'];
            $barang->kelompok = null; // diisi ulang dari kode baru saat disimpan
        }
        $barang->merek = Teks::bersih($data['merek'] ?? '') ?: null;
        $barang->tipe = Teks::bersih($data['tipe'] ?? '') ?: null;
        $barang->stok_minimum = (int) ($data['stok_minimum'] ?? 0);
        $barang->kategori_id = ! empty($data['kategori_id']) ? (int) $data['kategori_id'] : null;
        $barang->save();

        AuditService::catat('ubah', 'barang', $barang->id, $sebelum, $barang->only(['kode', 'nama_baku', 'satuan', 'merek', 'tipe', 'stok_minimum', 'kategori_id']));

        $respon = redirect()->route('barang.index', ['q' => $barang->kode, 'status' => 'semua'])->with('sukses', 'Data barang diperbarui.');
        $mirip = $namaBerubah ? $this->peringatanMirip($barang) : null;
        $varian = $namaBerubah ? $this->infoVarian($barang) : null;
        if ($mirip !== null) {
            $respon->with('peringatan', $mirip);
        }
        if ($varian !== null) {
            $respon->with('info', $varian);
        }

        return $respon;
    }

    public function toggle(Barang $barang): RedirectResponse
    {
        if ($barang->aktif) {
            if ($barang->stok_saat_ini !== 0) {
                return back()->with('galat', 'Barang hanya bisa dinonaktifkan bila stoknya 0 (sekarang '.$barang->stok_saat_ini.').');
            }
            $barang->aktif = false;
        } else {
            $bentrok = Barang::query()->where('nama_kunci', Teks::kunci($barang->nama_baku))->where('id', '!=', $barang->id)->first();
            if ($bentrok) {
                return back()->with('galat', 'Tidak bisa diaktifkan: nama sama dengan barang aktif lain (kode '.$bentrok->kode.').');
            }
            $barang->aktif = true;
        }
        $barang->save();
        AuditService::catat($barang->aktif ? 'aktifkan' : 'nonaktifkan', 'barang', $barang->id);

        return back()->with('sukses', $barang->aktif ? 'Barang diaktifkan.' : 'Barang dinonaktifkan.');
    }

    /** Tambah satuan pembelian (mis. Lusin = 12 Buah). Maksimal sesuai Pengaturan (bawaan config simba.maks_satuan_tambahan). */
    public function tambahSatuan(Request $request, Barang $barang): RedirectResponse
    {
        $maks = Pengaturan::maksSatuanTambahan();
        $data = $request->validate([
            'satuan_nama' => ['required', 'string', 'max:50'],
            'faktor' => ['required', 'integer', 'min:2', 'max:1000'],
        ], array_merge(Pesan::validasi(), ['faktor.min' => 'Faktor konversi minimal :min (1 satuan = beberapa satuan terkecil).']), self::ATRIBUT);

        $nama = Teks::bersih($data['satuan_nama']);
        if (mb_strtolower($nama) === mb_strtolower((string) $barang->satuan)) {
            return back()->withErrors(['satuan_nama' => 'Itu sama dengan satuan terkecil barang ini.']);
        }
        if ($barang->satuanTambahan()->count() >= $maks) {
            return back()->withErrors(['satuan_nama' => "Maksimal {$maks} satuan pembelian tambahan per barang."]);
        }
        if ($barang->satuanTambahan()->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])->exists()) {
            return back()->withErrors(['satuan_nama' => 'Satuan itu sudah terdaftar untuk barang ini.']);
        }

        $satuan = $barang->satuanTambahan()->create(['nama' => $nama, 'faktor' => (int) $data['faktor']]);
        AuditService::catat('tambah_satuan', 'barang', $barang->id, null, ['nama' => $nama, 'faktor' => $satuan->faktor]);

        return back()->with('sukses', "Satuan {$nama} ditambahkan: 1 {$nama} = {$satuan->faktor} {$barang->satuan}.");
    }

    public function hapusSatuan(Barang $barang, SatuanBarang $satuan): RedirectResponse
    {
        abort_unless((int) $satuan->barang_id === (int) $barang->id, 404);
        AuditService::catat('hapus_satuan', 'barang', $barang->id, ['nama' => $satuan->nama, 'faktor' => $satuan->faktor]);
        $satuan->delete();

        return back()->with('sukses', 'Satuan dihapus. BST lama tetap menyimpan satuan yang dipakai saat itu.');
    }

    /** Pencarian untuk layar Barang Keluar (hanya barang aktif, beserta sisa stok). */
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

    /** Pencarian untuk layar Barang Masuk: barang nonaktif ikut tampil (akan diaktifkan lagi saat BST terbit). */
    public function cariMasuk(Request $request): JsonResponse
    {
        $kata = trim((string) $request->query('q', ''));
        if (mb_strlen($kata) < 2) {
            return response()->json([]);
        }

        $hasil = Barang::query()->cari($kata)->with('satuanTambahan')
            ->orderByDesc('aktif')->orderBy('nama_baku')->limit(30)->get();

        return response()->json($hasil->map(function (Barang $b) {
            $opsi = [['nama' => $b->satuan, 'faktor' => 1]];
            foreach ($b->satuanTambahan as $s) {
                $opsi[] = ['nama' => $s->nama, 'faktor' => (int) $s->faktor];
            }

            return [
                'id' => $b->id,
                'kode' => $b->kode,
                'nama' => $b->nama_baku,
                'satuan' => $b->satuan,
                'stok' => (int) $b->stok_saat_ini,
                'aktif' => (bool) $b->aktif,
                'opsi' => $opsi,
            ];
        })->values());
    }

    private function kodeSementara(): string
    {
        do {
            $kode = 'TMP-'.strtoupper(Str::random(8));
        } while (Barang::query()->where('kode', $kode)->exists());

        return $kode;
    }

    /** Peringatan nama mirip (FR-12) terhadap semua barang lain, aktif maupun nonaktif; null bila tidak ada. */
    private function peringatanMirip(Barang $barang): ?string
    {
        return NamaMirip::kalimat(NamaMirip::cari($barang->nama_baku, $this->kandidatLain($barang), $barang->id));
    }

    /** Info varian baru (FR-15): angka beda dari barang lain yang bagian hurufnya sama; null bila tidak ada. */
    private function infoVarian(Barang $barang): ?string
    {
        return NamaMirip::kalimatVarian($barang->nama_baku, NamaMirip::varian($barang->nama_baku, $this->kandidatLain($barang), $barang->id));
    }

    /** @return Collection<int, array{id: int, nama: string, kode: string, aktif: bool}> */
    private function kandidatLain(Barang $barang)
    {
        return Barang::query()->where('id', '!=', $barang->id)->get(['id', 'kode', 'nama_baku', 'aktif'])
            ->map(static fn (Barang $b) => ['id' => $b->id, 'nama' => $b->nama_baku, 'kode' => $b->kode, 'aktif' => (bool) $b->aktif]);
    }
}
