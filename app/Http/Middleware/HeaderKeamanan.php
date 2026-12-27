<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan dasar untuk semua halaman. Tidak menimpa header yang sudah ditetapkan controller (mis. kebijakan
 * ketat pada unduhan lampiran). Tidak memasang CSP penuh karena tampilan memakai skrip dan gaya sebaris; hanya
 * frame-ancestors, yang melarang halaman dibingkai situs lain (clickjacking).
 */
class HeaderKeamanan
{
    public function handle(Request $request, Closure $next): Response
    {
        $respon = $next($request);

        $tetap = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Content-Security-Policy' => "frame-ancestors 'self'",
        ];
        // HSTS hanya bermakna (dan hanya boleh dikirim) lewat HTTPS.
        if ($request->isSecure()) {
            $tetap['Strict-Transport-Security'] = 'max-age=15552000';
        }
        foreach ($tetap as $nama => $nilai) {
            if (! $respon->headers->has($nama)) {
                $respon->headers->set($nama, $nilai);
            }
        }

        return $respon;
    }
}
