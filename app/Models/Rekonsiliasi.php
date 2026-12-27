<?php

namespace App\Models;

use App\Casts\TanggalSaja;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rekonsiliasi extends Model
{
    protected $table = 'rekonsiliasi';

    protected $guarded = [];

    protected $casts = [
        'lengkap' => 'boolean',
        'tanggal_acuan' => TanggalSaja::class,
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

    /**
     * Rekonsiliasi yang boleh mengunci periode: selesai, lengkap, dan bersih sama sekali.
     *
     * @param  Builder<Rekonsiliasi>  $q
     * @return Builder<Rekonsiliasi>
     */
    public function scopePengunci(Builder $q): Builder
    {
        return $q->where('status', 'selesai')->where('lengkap', true)
            ->where('jumlah_selisih', 0)->where('jumlah_satuan_beda', 0)
            ->where('jumlah_hanya_sakti', 0)->where('jumlah_hanya_simba', 0)->where('jumlah_galat_uc', 0);
    }

    public function selesai(): bool
    {
        return $this->status === 'selesai';
    }
}
