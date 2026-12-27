<?php

namespace App\Models;

use App\Casts\TanggalSaja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MutasiStok extends Model
{
    protected $table = 'mutasi_stok';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'tanggal' => TanggalSaja::class,
        'jumlah' => 'integer',
        'created_at' => 'datetime',
    ];

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function labelJenis(): string
    {
        if ($this->membatalkan_id !== null) {
            return 'Pembatalan';
        }

        return match ($this->jenis) {
            'saldo_awal' => 'Saldo awal',
            'masuk' => 'Barang masuk',
            'keluar' => 'Barang keluar',
            'penyesuaian' => 'Penyesuaian',
            default => (string) $this->jenis,
        };
    }
}
