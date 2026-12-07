<?php

namespace App\Http\Controllers;

use App\Models\Pengaturan;
use App\Services\AuditService;
use App\Support\Pesan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PengaturanController extends Controller
{
    public function edit(): View
    {
        $tahun = (int) Carbon::today()->format('Y');

        return view('pengaturan.edit', [
            'nilai' => Pengaturan::semua(),
            'tahun' => $tahun,
            'bstTerakhir' => $this->bstTerakhir($tahun),
        ]);
    }

    public function perbarui(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'instansi_baris1' => ['required', 'string', 'max:100'],
            'instansi_baris2' => ['required', 'string', 'max:100'],
            'kota_ttd' => ['required', 'string', 'max:60'],
            'admin_gudang_nama' => ['nullable', 'string', 'max:150'],
            'admin_gudang_nip' => ['nullable', 'string', 'max:30'],
            'permintaan_bawaan' => ['nullable', 'string', 'max:100'],
            'pola_nomor_keluar' => ['required', 'string', 'max:60', 'regex:/\{no\}/'],
            'pola_nomor_bst' => ['required', 'string', 'max:80', 'regex:/\{(no|n)\}/'],
            'bst_pihak1_jabatan' => ['nullable', 'string', 'max:100'],
            'bst_pihak2_nama' => ['nullable', 'string', 'max:150'],
            'bst_pihak2_alamat' => ['nullable', 'string', 'max:255'],
            'bst_pihak2_jabatan' => ['nullable', 'string', 'max:150'],
            'nomor_bst_terakhir' => ['nullable', 'integer', 'min:0', 'max:99999999'],
        ], array_merge(Pesan::validasi(), [
            'pola_nomor_keluar.regex' => 'Pola nomor nota harus memuat {no}.',
            'pola_nomor_bst.regex' => 'Pola nomor BST harus memuat {n} atau {no}.',
        ]), [
            'instansi_baris1' => 'Kop baris 1',
            'instansi_baris2' => 'Kop baris 2',
            'kota_ttd' => 'Kota tanda tangan',
            'admin_gudang_nama' => 'Nama Administrator Gudang',
            'admin_gudang_nip' => 'NIP Administrator Gudang',
            'permintaan_bawaan' => 'Permintaan bawaan',
            'pola_nomor_keluar' => 'Pola nomor nota',
            'pola_nomor_bst' => 'Pola nomor BST',
            'bst_pihak1_jabatan' => 'Jabatan Pihak Pertama',
            'bst_pihak2_nama' => 'Nama Pihak Kedua',
            'bst_pihak2_alamat' => 'Alamat Pihak Kedua',
            'bst_pihak2_jabatan' => 'Jabatan Pihak Kedua',
            'nomor_bst_terakhir' => 'Nomor BST terakhir',
        ]);

        $tahun = (int) Carbon::today()->format('Y');
        $terakhir = $data['nomor_bst_terakhir'] ?? null;
        $dipakai = $this->bstTerakhir($tahun);
        if ($terakhir !== null && (int) $terakhir < $dipakai) {
            return back()->withInput()->withErrors([
                'nomor_bst_terakhir' => "Tidak boleh lebih kecil dari nomor yang sudah dipakai SIMBA ({$dipakai}).",
            ]);
        }

        $sebelum = Pengaturan::semua();
        Pengaturan::simpan(Arr::except($data, ['nomor_bst_terakhir']) + [
            'tampilkan_nomor_nota' => $request->boolean('tampilkan_nomor_nota') ? '1' : '0',
        ]);
        if ($terakhir !== null) {
            DB::table('penomoran')->updateOrInsert(['jenis' => 'bst', 'tahun' => $tahun], ['terakhir' => (int) $terakhir]);
        }
        AuditService::catat('ubah', 'pengaturan', null, $sebelum, Pengaturan::semua(), $terakhir !== null ? "nomor BST terakhir {$tahun} = {$terakhir}" : null);

        return back()->with('sukses', 'Pengaturan disimpan.');
    }

    private function bstTerakhir(int $tahun): int
    {
        return (int) DB::table('penomoran')->where('jenis', 'bst')->where('tahun', $tahun)->value('terakhir');
    }
}
