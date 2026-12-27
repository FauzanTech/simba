<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Support\Pesan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    /** Percobaan gagal yang dibolehkan per kombinasi username dan alamat IP sebelum dikunci sementara. */
    public const MAKS_GAGAL = 5;

    /** Lama penguncian (detik); hitungan gagal juga kedaluwarsa setelah selama itu. */
    public const REDAM_DETIK = 900;

    public function formMasuk(): View
    {
        return view('auth.login');
    }

    public function proses(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ], Pesan::validasi(), ['username' => 'Username', 'password' => 'Kata sandi']);

        // Dikunci per (username, IP) dan hanya menghitung percobaan GAGAL: penyerang tidak bisa menebak sandi sebuah akun,
        // dan kantor yang berbagi satu IP tidak saling mengunci karena akun orang lain.
        $kunci = 'login:' . Str::lower($data['username']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($kunci, self::MAKS_GAGAL)) {
            $menit = max(1, (int) ceil(RateLimiter::availableIn($kunci) / 60));

            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => "Terlalu banyak percobaan masuk yang gagal. Coba lagi dalam {$menit} menit, atau minta Admin mengatur ulang kata sandi."]);
        }

        $kredensial = ['username' => $data['username'], 'password' => $data['password'], 'aktif' => true];
        // Tanpa "ingat saya": PRD mensyaratkan sesi habis saat tidak aktif. Cookie ingat-saya akan masuk kembali
        // otomatis berbulan-bulan dan membuat batas sesi tidak berarti di komputer kantor yang dipakai bergantian.
        if (! Auth::attempt($kredensial)) {
            RateLimiter::hit($kunci, self::REDAM_DETIK);
            if (RateLimiter::attempts($kunci) === self::MAKS_GAGAL) {
                AuditService::catat('login_dikunci', 'pengguna', null, null, ['username' => mb_substr($data['username'], 0, 60), 'ip' => $request->ip()]);
            }

            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Username atau kata sandi salah, atau akun sudah dinonaktifkan.']);
        }

        RateLimiter::clear($kunci);
        $request->session()->regenerate();
        AuditService::catat('masuk', 'pengguna', Auth::id());

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        AuditService::catat('keluar', 'pengguna', Auth::id());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
