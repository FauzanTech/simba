<?php

namespace App\Models;

use App\Support\Teks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Barang extends Model
{
    protected $table = 'barang';

    // stok_saat_ini sengaja tidak mass-assignable: hanya StokService yang boleh mengubahnya.
    protected $fillable = ['kode', 'nama_baku', 'kelompok', 'kategori_id', 'merek', 'tipe', 'satuan', 'stok_minimum', 'aktif'];

    protected $attributes = ['aktif' => true, 'stok_minimum' => 0, 'stok_saat_ini' => 0];

    protected $casts = [
        'aktif' => 'boolean',
        'stok_minimum' => 'integer',
        'stok_saat_ini' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (Barang $b) {
            // nama_kunci hanya terisi untuk barang aktif -> unique mencegah nama aktif ganda (BR-08)
            $b->nama_kunci = $b->aktif ? Teks::kunci((string) $b->nama_baku) : null;
            if (blank($b->kelompok) && filled($b->kode) && ctype_digit((string) $b->kode)) {
                $b->kelompok = substr((string) $b->kode, 0, 7);
            }
        });
    }

    public function mutasi(): HasMany
    {
        return $this->hasMany(MutasiStok::class, 'barang_id');
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class, 'kategori_id');
    }

    public function satuanTambahan(): HasMany
    {
        return $this->hasMany(SatuanBarang::class, 'barang_id')->orderBy('faktor');
    }

    public function kodeSementara(): bool
    {
        return str_starts_with((string) $this->kode, 'TMP-');
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    /** Semua kata harus cocok di nama, kode, merek, atau tipe. */
    public function scopeCari(Builder $q, ?string $kata): Builder
    {
        $kata = trim((string) $kata);
        if ($kata === '') {
            return $q;
        }
        foreach (preg_split('/\s+/u', $kata) ?: [] as $k) {
            $like = '%' . Teks::likeAman($k) . '%';
            $q->where(function (Builder $w) use ($like) {
                $w->where('nama_baku', 'like', $like)
                    ->orWhere('kode', 'like', $like)
                    ->orWhere('merek', 'like', $like)
                    ->orWhere('tipe', 'like', $like);
            });
        }

        return $q;
    }

    /**
     * Penyaring bersama untuk daftar barang dan layar stok.
     *
     * @param  array{q?: ?string, status?: ?string, kelompok?: ?string, kategori?: ?string, stok?: ?string}  $f
     */
    public function scopeSaring(Builder $q, array $f): Builder
    {
        $q->cari($f['q'] ?? null);

        $status = $f['status'] ?? 'aktif';
        if ($status === 'aktif') {
            $q->where('aktif', true);
        } elseif ($status === 'nonaktif') {
            $q->where('aktif', false);
        }
        if (! empty($f['kelompok'])) {
            $q->where('kelompok', $f['kelompok']);
        }
        if (($f['kategori'] ?? '') === 'tanpa') {
            $q->whereNull('kategori_id');
        } elseif (! empty($f['kategori'])) {
            $q->where('kategori_id', (int) $f['kategori']);
        }

        $stok = $f['stok'] ?? '';
        if ($stok === 'ada') {
            $q->where('stok_saat_ini', '>', 0);
        } elseif ($stok === 'kosong') {
            $q->where('stok_saat_ini', '<=', 0);
        } elseif ($stok === 'menipis') {
            $q->where('stok_minimum', '>', 0)->whereColumn('stok_saat_ini', '<', 'stok_minimum');
        }

        return $q;
    }

    /** kosong | menipis | tersedia */
    public function statusStok(): string
    {
        if ($this->stok_saat_ini <= 0) {
            return 'kosong';
        }
        if ($this->stok_minimum > 0 && $this->stok_saat_ini < $this->stok_minimum) {
            return 'menipis';
        }

        return 'tersedia';
    }
}
