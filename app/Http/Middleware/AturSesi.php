<?php

namespace App\Http\Middleware;

use App\Models\Pengaturan;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Waktu habis sesi yang diatur Admin di Pengaturan (menit tidak aktif). Harus berjalan SEBELUM StartSession karena
 * sesi membaca config('session.lifetime') saat dimulai. Kosong atau tidak valid: memakai SESSION_LIFETIME di .env.
 */
class AturSesi
{
    public const MIN = 5;

    public const MAKS = 1440;

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $menit = (int) Pengaturan::ambil('sesi_menit', '');
            if ($menit >= self::MIN && $menit <= self::MAKS) {
                config(['session.lifetime' => $menit]);
            }
        } catch (Throwable) {
            // Tabel pengaturan belum ada (sebelum migrasi) atau database tidak tersedia: pakai nilai .env.
        }

        return $next($request);
    }
}
