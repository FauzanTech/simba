<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarangMasukLampiran extends Model
{
    protected $table = 'barang_masuk_lampiran';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'ukuran' => 'integer',
        'created_at' => 'datetime',
    ];

    public function barangMasuk(): BelongsTo
    {
        return $this->belongsTo(BarangMasuk::class, 'barang_masuk_id');
    }

    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diunggah_oleh');
    }

    public function gambar(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
