<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarangMasukRinci extends Model
{
    protected $table = 'barang_masuk_rinci';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'jumlah_nota' => 'integer',
        'selisih' => 'integer',
    ];

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function mutasi(): BelongsTo
    {
        return $this->belongsTo(MutasiStok::class, 'mutasi_id');
    }
}
