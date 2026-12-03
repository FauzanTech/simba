<?php

namespace App\Services;

use App\Models\JejakAudit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/** Jejak audit (FR-03): siapa, kapan, apa yang berubah. Tabelnya hanya-tambah. */
class AuditService
{
    public static function catat(
        string $aksi,
        string $objekTipe,
        ?int $objekId = null,
        mixed $sebelum = null,
        mixed $sesudah = null,
        ?string $keterangan = null,
    ): void {
        $user = Auth::user();

        JejakAudit::query()->create([
            'user_id' => $user?->id,
            'user_nama' => $user?->name,
            'objek_tipe' => $objekTipe,
            'objek_id' => $objekId,
            'aksi' => $aksi,
            'sebelum' => $sebelum,
            'sesudah' => $sesudah,
            'keterangan' => $keterangan,
            'ip' => request()->ip(),
            'waktu' => Carbon::now(),
        ]);
    }
}
