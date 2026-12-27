<?php

namespace App\Models;

use App\Casts\TanggalSaja;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RekapDiserahkan extends Model
{
    protected $table = 'rekap_diserahkan';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'dari' => TanggalSaja::class,
        'sampai' => TanggalSaja::class,
        'diserahkan_pada' => 'datetime',
        'dibatalkan_pada' => 'datetime',
    ];

    public function penyerah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diserahkan_oleh');
    }

    public function pembatal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibatalkan_oleh');
    }

    /** @param Builder<RekapDiserahkan> $q @return Builder<RekapDiserahkan> */
    public function scopeAktif(Builder $q): Builder
    {
        return $q->whereNull('dibatalkan_pada');
    }

    public function dibatalkan(): bool
    {
        return $this->dibatalkan_pada !== null;
    }
}
