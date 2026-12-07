<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BarangMasuk extends Model
{
    protected $table = 'barang_masuk';

    protected $guarded = [];

    protected $casts = [
        'tanggal' => 'date',
        'dibatalkan_pada' => 'datetime',
        'diinput_sakti_pada' => 'datetime',
    ];

    public function rinci(): HasMany
    {
        return $this->hasMany(BarangMasukRinci::class, 'barang_masuk_id')->orderBy('urut');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function dibatalkan(): bool
    {
        return $this->status === 'dibatalkan';
    }

    public function sudahDiinputSakti(): bool
    {
        return $this->diinput_sakti_pada !== null;
    }
}
