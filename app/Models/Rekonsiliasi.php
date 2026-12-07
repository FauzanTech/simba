<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rekonsiliasi extends Model
{
    protected $table = 'rekonsiliasi';

    protected $guarded = [];

    protected $casts = [
        'tanggal_acuan' => 'date',
        'diselesaikan_pada' => 'datetime',
    ];

    public function baris(): HasMany
    {
        return $this->hasMany(RekonsiliasiBaris::class, 'rekonsiliasi_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function selesai(): bool
    {
        return $this->status === 'selesai';
    }
}
