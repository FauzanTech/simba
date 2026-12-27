<?php

namespace App\Models;

use App\Casts\TanggalSaja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImporBatch extends Model
{
    protected $table = 'impor_batch';

    protected $guarded = [];

    protected $casts = [
        'tanggal_cutoff' => TanggalSaja::class,
        'disahkan_pada' => 'datetime',
    ];

    public function baris(): HasMany
    {
        return $this->hasMany(ImporBaris::class, 'impor_batch_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function draft(): bool
    {
        return $this->status === 'draft';
    }
}
