<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kolom tanggal murni (tanpa jam). Cast bawaan "date" menyimpan 'Y-m-d 00:00:00': MySQL memotongnya
 * menjadi tanggal saja, tetapi SQLite menyimpannya apa adanya sehingga pembandingan teks
 * (BETWEEN '2026-12-07' AND '2026-12-07') gagal. Cast ini selalu menyimpan 'Y-m-d' agar perilaku sama
 * di semua driver.
 *
 * @implements CastsAttributes<Carbon|null, mixed>
 */
class TanggalSaja implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->startOfDay();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->toDateString();
    }
}
