<?php

namespace Database\Seeders;

use App\Models\Pengaturan;
use App\Models\User;
use App\Support\Peran;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Pengaturan::BAWAAN as $kunci => $nilai) {
            DB::table('pengaturan')->insertOrIgnore(['kunci' => $kunci, 'nilai' => $nilai]);
        }

        $akun = [
            ['username' => 'admin', 'name' => 'Admin SIMBA', 'role' => Peran::ADMIN],
            ['username' => 'pengurus', 'name' => 'Pengurus Barang', 'role' => Peran::PENGURUS],
        ];
        foreach ($akun as $a) {
            if (User::query()->where('username', $a['username'])->exists()) {
                continue;
            }
            $sandi = Str::random(10);
            User::query()->create([
                'name' => $a['name'],
                'username' => $a['username'],
                'email' => $a['username'] . '@simba.local',
                'role' => $a['role'],
                'password' => $sandi,
                'aktif' => true,
            ]);
            $this->command?->info("Akun {$a['username']} dibuat. Kata sandi sementara: {$sandi}  (segera ganti lewat menu Ganti kata sandi)");
        }
    }
}
