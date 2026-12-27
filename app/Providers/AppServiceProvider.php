<?php

namespace App\Providers;

use App\Http\Middleware\AturSesi;
use App\Http\Middleware\HeaderKeamanan;
use App\Services\PeriodeKunci;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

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

        // Waktu habis sesi dari Pengaturan: harus mendahului StartSession pada grup web. Lewat kernel HTTP, bukan router:
        // di Laravel 11 ke atas router disinkronkan dari kernel setelah penyedia layanan di-boot, sehingga perubahan
        // langsung pada router akan terhapus.
        $kernel = $this->app->make(HttpKernel::class);
        if (method_exists($kernel, 'prependMiddlewareToGroup')) {
            try {
                // Di awal grup (bukan di akhir): Laravel mengurutkan ulang middleware berdasarkan prioritas sehingga
                // `auth` berjalan di luar middleware yang dipasang di akhir, dan alihan ke halaman masuk tidak membawa header.
                $kernel->prependMiddlewareToGroup('web', HeaderKeamanan::class);
                $kernel->prependMiddlewareToGroup('web', AturSesi::class);
            } catch (InvalidArgumentException) {
                // grup web tidak ada pada pemasangan yang tidak lazim: sesi memakai nilai .env
            }
        }

        // Formulir bertanggal tahu batas kunci periode (bila aktif) agar tanggal terlarang tidak bisa dipilih.
        View::composer(['masuk.create', 'keluar.create', 'penyesuaian.index'], function ($view) {
            $view->with('kunciPeriode', PeriodeKunci::tanggal());
        });
    }
}
