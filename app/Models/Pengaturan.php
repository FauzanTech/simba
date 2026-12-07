<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Pengaturan extends Model
{
    protected $table = 'pengaturan';

    protected $primaryKey = 'kunci';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['kunci', 'nilai'];

    /** Nilai bawaan; diubah lewat menu Pengaturan tanpa pemrograman ulang. */
    public const BAWAAN = [
        'instansi_baris1' => 'BADAN PUSAT STATISTIK',
        'instansi_baris2' => 'KABUPATEN PANGKAJENE DAN KEPULAUAN',
        'kota_ttd' => 'Pangkajene',
        'admin_gudang_nama' => '',
        'admin_gudang_nip' => '',
        'permintaan_bawaan' => 'ATK',
        'pola_nomor_keluar' => '{no}/NPB/{tahun}',
        'tampilkan_nomor_nota' => '1',
        // Berita Acara Serah Terima (BST) barang masuk
        'pola_nomor_bst' => 'BAST/B-{n}/7309/KA.040/{tahun}',
        'bst_pihak1_jabatan' => 'Pemberi Barang',
        'bst_pihak2_nama' => '',
        'bst_pihak2_alamat' => 'Jl. Sultan Hasanuddin No. 36',
        'bst_pihak2_jabatan' => 'Staf Sub Bagian Umum',
    ];

    /** @var array<string, string>|null */
    private static ?array $cache = null;

    /** @return array<string, string> */
    public static function semua(): array
    {
        if (self::$cache === null) {
            $tersimpan = [];
            foreach (static::query()->get(['kunci', 'nilai']) as $baris) {
                $tersimpan[$baris->kunci] = (string) ($baris->nilai ?? '');
            }
            self::$cache = array_merge(self::BAWAAN, $tersimpan);
        }

        return self::$cache;
    }

    public static function ambil(string $kunci, string $bawaan = ''): string
    {
        return self::semua()[$kunci] ?? $bawaan;
    }

    /** @param array<string, string|null> $nilai */
    public static function simpan(array $nilai): void
    {
        foreach ($nilai as $kunci => $isi) {
            if (! array_key_exists($kunci, self::BAWAAN)) {
                continue;
            }
            DB::table('pengaturan')->updateOrInsert(['kunci' => $kunci], ['nilai' => (string) ($isi ?? '')]);
        }
        self::$cache = null;
    }
}
