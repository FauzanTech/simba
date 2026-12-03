<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarangKeluarRinci extends Model
{
    protected $table = 'barang_keluar_rinci';

    public $timestamps = false;

    protected $guarded = [];

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function mutasi(): BelongsTo
    {
        return $this->belongsTo(MutasiStok::class, 'mutasi_id');
    }
}
