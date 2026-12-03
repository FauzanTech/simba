<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Support\Pesan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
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

        $kredensial = ['username' => $data['username'], 'password' => $data['password'], 'aktif' => true];
        if (! Auth::attempt($kredensial, $request->boolean('ingat'))) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Username atau kata sandi salah, atau akun sudah dinonaktifkan.']);
        }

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
