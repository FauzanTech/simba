<?php

namespace App\Http\Controllers;

use App\Models\Pengaturan;
use App\Services\AuditService;
use App\Support\Pesan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PengaturanController extends Controller
{
    public function edit(): View
    {
        return view('pengaturan.edit', ['nilai' => Pengaturan::semua()]);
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
        ], array_merge(Pesan::validasi(), ['pola_nomor_keluar.regex' => 'Pola nomor harus memuat {no}.']), [
            'instansi_baris1' => 'Kop baris 1',
            'instansi_baris2' => 'Kop baris 2',
            'kota_ttd' => 'Kota tanda tangan',
            'admin_gudang_nama' => 'Nama Administrator Gudang',
            'admin_gudang_nip' => 'NIP Administrator Gudang',
            'permintaan_bawaan' => 'Permintaan bawaan',
            'pola_nomor_keluar' => 'Pola nomor nota',
        ]);

        $sebelum = Pengaturan::semua();
        Pengaturan::simpan($data + ['tampilkan_nomor_nota' => $request->boolean('tampilkan_nomor_nota') ? '1' : '0']);
        AuditService::catat('ubah', 'pengaturan', null, $sebelum, Pengaturan::semua());

        return back()->with('sukses', 'Pengaturan disimpan.');
    }
}
