<?php

namespace App\Models;

use App\Support\Teks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kategori extends Model
{
    protected $table = 'kategori';

    protected $fillable = ['nama'];

    protected static function booted(): void
    {
        static::saving(function (Kategori $k) {
            $k->nama_kunci = Teks::kunci((string) $k->nama);
        });
    }

    public function barang(): HasMany
    {
        return $this->hasMany(Barang::class, 'kategori_id');
    }
}
