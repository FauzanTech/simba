<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Support\Pesan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AkunController extends Controller
{
    public function form(): View
    {
        return view('akun.sandi');
    }

    public function ubah(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sandi_lama' => ['required', 'string', 'current_password'],
            'sandi_baru' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
        ], array_merge(Pesan::validasi(), ['sandi_baru.min' => 'Kata sandi baru minimal :min karakter.']), [
            'sandi_lama' => 'Kata sandi saat ini',
            'sandi_baru' => 'Kata sandi baru',
        ]);

        $user = $request->user();
        $user->password = Hash::make($data['sandi_baru']);
        $user->save();
        AuditService::catat('ganti_sandi', 'pengguna', $user->id);

        return back()->with('sukses', 'Kata sandi berhasil diganti.');
    }
}
