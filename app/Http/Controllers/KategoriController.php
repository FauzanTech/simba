<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\Kategori;
use App\Services\AuditService;
use App\Support\Pesan;
use App\Support\Teks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Kategori bernama (FR-10): pengelompokan internal barang. Tidak mengubah nama barang maupun stok. */
class KategoriController extends Controller
{
    private const ATRIBUT = ['nama' => 'Nama kategori'];

    public function index(): View
    {
        $kategori = Kategori::query()->withCount('barang')->orderBy('nama')->get();
        $tanpa = Barang::query()->whereNull('kategori_id')->count();

        return view('kategori.index', compact('kategori', 'tanpa'));
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $request->validate(['nama' => ['required', 'string', 'max:100']], Pesan::validasi(), self::ATRIBUT);
        $nama = $this->rapikan($data['nama']);
        if (Kategori::query()->where('nama_kunci', Teks::kunci($nama))->exists()) {
            return back()->withInput()->withErrors(['nama' => 'Sudah ada kategori dengan nama itu.']);
        }

        $k = Kategori::query()->create(['nama' => $nama]);
        AuditService::catat('tambah', 'kategori', $k->id, null, ['nama' => $k->nama]);

        return back()->with('sukses', "Kategori \"{$k->nama}\" ditambahkan.");
    }

    public function perbarui(Request $request, Kategori $kategori): RedirectResponse
    {
        $data = $request->validate(['nama' => ['required', 'string', 'max:100']], Pesan::validasi(), self::ATRIBUT);
        $nama = $this->rapikan($data['nama']);
        $bentrok = Kategori::query()->where('nama_kunci', Teks::kunci($nama))->where('id', '!=', $kategori->id)->exists();
        if ($bentrok) {
            return back()->withInput()->withErrors(['nama' => 'Sudah ada kategori lain dengan nama itu.']);
        }

        $sebelum = ['nama' => $kategori->nama];
        $kategori->nama = $nama;
        $kategori->save();
        AuditService::catat('ubah', 'kategori', $kategori->id, $sebelum, ['nama' => $kategori->nama]);

        return back()->with('sukses', 'Nama kategori diperbarui.');
    }

    public function hapus(Kategori $kategori): RedirectResponse
    {
        $jumlah = $kategori->barang()->count();
        if ($jumlah > 0) {
            return back()->with('galat', "Kategori \"{$kategori->nama}\" masih dipakai {$jumlah} barang. Pindahkan barangnya ke kategori lain lebih dulu.");
        }
        AuditService::catat('hapus', 'kategori', $kategori->id, ['nama' => $kategori->nama]);
        $kategori->delete();

        return back()->with('sukses', 'Kategori dihapus.');
    }

    /** Nama kategori bersifat internal (bukan nama SAKTI), jadi spasi berulang dirapatkan. */
    private function rapikan(string $nama): string
    {
        return preg_replace('/\s+/u', ' ', Teks::bersih($nama)) ?? Teks::bersih($nama);
    }
}
