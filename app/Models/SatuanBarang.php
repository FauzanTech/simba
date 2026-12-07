<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SatuanBarang extends Model
{
    protected $table = 'satuan_barang';

    protected $guarded = [];

    protected $casts = ['faktor' => 'integer'];

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }
}
