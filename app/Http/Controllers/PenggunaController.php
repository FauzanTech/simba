<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use App\Support\Peran;
use App\Support\Pesan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PenggunaController extends Controller
{
    private const ATRIBUT = [
        'name' => 'Nama',
        'username' => 'Username',
        'role' => 'Peran',
        'password' => 'Kata sandi',
    ];

    public function index(): View
    {
        $pengguna = User::query()->orderBy('name')->get();

        return view('pengguna.index', compact('pengguna'));
    }

    public function baru(): View
    {
        return view('pengguna.form', ['pengguna' => new User(), 'peran' => Peran::LABEL]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'alpha_dash', 'max:50', 'unique:users,username'],
            'role' => ['required', Rule::in(Peran::semua())],
            'password' => ['required', 'string', 'min:8', 'max:100'],
        ], array_merge(Pesan::validasi(), ['password.min' => 'Kata sandi minimal :min karakter.']), self::ATRIBUT);

        $username = strtolower($data['username']);
        $user = User::query()->create([
            'name' => $data['name'],
            'username' => $username,
            'email' => $username . '@simba.local',
            'role' => $data['role'],
            'password' => $data['password'],
            'aktif' => true,
        ]);
        AuditService::catat('tambah', 'pengguna', $user->id, null, ['username' => $username, 'role' => $data['role']]);

        return redirect()->route('pengguna.index')->with('sukses', 'Pengguna ditambahkan.');
    }

    public function edit(User $pengguna): View
    {
        return view('pengguna.form', ['pengguna' => $pengguna, 'peran' => Peran::LABEL]);
    }

    public function perbarui(Request $request, User $pengguna): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'role' => ['required', Rule::in(Peran::semua())],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
        ], array_merge(Pesan::validasi(), ['password.min' => 'Kata sandi minimal :min karakter.']), self::ATRIBUT);
        $aktif = $request->boolean('aktif');

        // Jangan sampai sistem tidak punya admin aktif sama sekali.
        if ($pengguna->role === Peran::ADMIN && (! $aktif || $data['role'] !== Peran::ADMIN)) {
            $adminLain = User::query()->where('role', Peran::ADMIN)->where('aktif', true)->where('id', '!=', $pengguna->id)->count();
            if ($adminLain === 0) {
                return back()->withInput()->with('galat', 'Tidak bisa: ini satu-satunya admin aktif. Buat admin lain dulu.');
            }
        }

        $sebelum = $pengguna->only(['name', 'role', 'aktif']);
        $pengguna->name = $data['name'];
        $pengguna->role = $data['role'];
        $pengguna->aktif = $aktif;
        if (! empty($data['password'])) {
            $pengguna->password = $data['password'];
        }
        $pengguna->save();

        AuditService::catat(
            'ubah',
            'pengguna',
            $pengguna->id,
            $sebelum,
            $pengguna->only(['name', 'role', 'aktif']),
            ! empty($data['password']) ? 'kata sandi direset' : null,
        );

        return redirect()->route('pengguna.index')->with('sukses', 'Pengguna diperbarui.');
    }
}
