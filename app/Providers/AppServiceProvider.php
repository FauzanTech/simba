<?php

namespace App\Providers;

use Illuminate\Support\Carbon;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        // Kantor di WITA. Tanpa ini tanggal bawaan Laravel (UTC) mundur sehari untuk transaksi sebelum pukul 08.00.
        $zona = (string) config('simba.zona_waktu', 'Asia/Makassar');
        config(['app.timezone' => $zona]);
        date_default_timezone_set($zona);
        Carbon::setLocale('id');
    }
}
