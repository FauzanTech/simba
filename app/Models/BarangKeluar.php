<?php

namespace App\Models;

use App\Casts\TanggalSaja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BarangKeluar extends Model
{
    protected $table = 'barang_keluar';

    protected $guarded = [];

    protected $casts = [
        'tanggal' => TanggalSaja::class,
        'dibatalkan_pada' => 'datetime',
    ];

    public function rinci(): HasMany
    {
        return $this->hasMany(BarangKeluarRinci::class, 'barang_keluar_id')->orderBy('urut');
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function dibatalkan(): bool
    {
        return $this->status === 'dibatalkan';
    }
}
