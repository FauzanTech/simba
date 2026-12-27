<?php

namespace App\Models;

use App\Casts\TanggalSaja;
use App\Support\Teks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BarangMasuk extends Model
{
    protected $table = 'barang_masuk';

    protected $guarded = [];

    protected $casts = [
        'tanggal' => TanggalSaja::class,
        'kontrak_tanggal' => TanggalSaja::class,
        'dibatalkan_pada' => 'datetime',
        'diinput_sakti_pada' => 'datetime',
    ];

    public function rinci(): HasMany
    {
        return $this->hasMany(BarangMasukRinci::class, 'barang_masuk_id')->orderBy('urut');
    }

    /**
     * Penyaring daftar BST, dipakai layar daftar dan laporan Daftar BST agar isinya selalu sama.
     * Kunci: q, dari, sampai (Y-m-d), status (terbit|dibatalkan), sakti (belum|sudah).
     *
     * @param  Builder<BarangMasuk>  $q
     * @param  array<string, mixed>  $f
     * @return Builder<BarangMasuk>
     */
    public function scopeSaring(Builder $q, array $f): Builder
    {
        $kata = trim((string) ($f['q'] ?? ''));
        if ($kata !== '') {
            $like = '%' . Teks::likeAman($kata) . '%';
            $q->where(function ($w) use ($like) {
                $w->where('nomor', 'like', $like)->orWhere('penyedia_nama', 'like', $like)->orWhere('no_nota', 'like', $like)
                    ->orWhere('kontrak_nomor', 'like', $like);
            });
        }
        if (! empty($f['dari'])) {
            $q->whereDate('tanggal', '>=', $f['dari']);
        }
        if (! empty($f['sampai'])) {
            $q->whereDate('tanggal', '<=', $f['sampai']);
        }
        if (in_array($f['status'] ?? null, ['terbit', 'dibatalkan'], true)) {
            $q->where('status', $f['status']);
        }
        if (($f['sakti'] ?? null) === 'belum') {
            $q->where('status', 'terbit')->whereNull('diinput_sakti_pada');
        } elseif (($f['sakti'] ?? null) === 'sudah') {
            $q->whereNotNull('diinput_sakti_pada');
        }

        return $q;
    }

    public function lampiran(): HasMany
    {
        return $this->hasMany(BarangMasukLampiran::class, 'barang_masuk_id')->orderBy('id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function dibatalkan(): bool
    {
        return $this->status === 'dibatalkan';
    }

    public function sudahDiinputSakti(): bool
    {
        return $this->diinput_sakti_pada !== null;
    }
}
