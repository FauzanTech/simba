<?php

namespace App\Services;

use App\Models\BarangMasuk;
use App\Models\BarangMasukLampiran;
use App\Support\Teks;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Lampiran nota pada BST (FR-37). Berkas disimpan di disk privat (storage/app/private), dengan nama buatan
 * sistem (ULID + ekstensi dari jenis isi berkas), bukan nama dari pengguna. Jenis ditentukan dari ISI berkas,
 * bukan dari ekstensinya. Pengunggahan dan penghapusan tercatat di jejak audit lengkap dengan sidik jari SHA-256.
 */
class LampiranNotaService
{
    public function disk(): Filesystem
    {
        return Storage::disk((string) config('simba.lampiran.disk', 'local'));
    }

    /** @return array<string, array<int, string>> */
    public static function aturan(bool $wajib): array
    {
        $maksKb = (int) config('simba.lampiran.maks_kb', 8192);
        $maks = (int) config('simba.lampiran.maks_berkas', 5);
        $mime = implode(',', array_keys((array) config('simba.lampiran.mime', [])));

        return [
            'lampiran' => [$wajib ? 'required' : 'nullable', 'array', 'max:'.$maks],
            'lampiran.*' => ['bail', 'file', 'max:'.$maksKb, self::dapatDibaca(...), 'mimetypes:'.$mime],
        ];
    }

    /**
     * Antivirus (mis. Windows Defender) memblokir pembacaan berkas berbahaya: berkasnya ada tetapi tidak bisa dibuka,
     * dan pemeriksaan jenis berkas melempar galat 500. Tolak lebih dulu dengan pesan yang jelas.
     */
    private static function dapatDibaca(string $atribut, mixed $nilai, \Closure $gagal): void
    {
        $aliran = $nilai instanceof UploadedFile ? @fopen($nilai->getPathname(), 'rb') : false;
        if ($aliran === false) {
            $gagal('Berkas lampiran tidak bisa dibaca. Kemungkinan diblokir antivirus; periksa berkasnya lalu coba lagi.');

            return;
        }
        fclose($aliran);
    }

    /** @return array<string, string> */
    public static function pesan(): array
    {
        $mb = (int) round((int) config('simba.lampiran.maks_kb', 8192) / 1024);

        return [
            'lampiran.required' => 'Pilih berkas lampiran dulu.',
            'lampiran.max' => 'Maksimal '.(int) config('simba.lampiran.maks_berkas', 5).' berkas sekali unggah.',
            'lampiran.*.max' => "Setiap lampiran maksimal {$mb} MB.",
            'lampiran.*.mimetypes' => 'Lampiran harus berupa PDF, JPG, atau PNG.',
            'lampiran.*.file' => 'Berkas lampiran gagal diunggah. Periksa ukurannya (maksimal '.$mb.' MB).',
            'lampiran.*.uploaded' => 'Berkas lampiran gagal diunggah. Periksa ukurannya (maksimal '.$mb.' MB).',
        ];
    }

    public function sisaKuota(BarangMasuk $masuk): int
    {
        return max(0, (int) config('simba.lampiran.maks_total', 10) - BarangMasukLampiran::query()->where('barang_masuk_id', $masuk->id)->count());
    }

    /** @throws RuntimeException bila jenis tidak diizinkan, kuota habis, atau berkas gagal ditulis */
    public function simpan(BarangMasuk $masuk, UploadedFile $berkas, int $userId): BarangMasukLampiran
    {
        if ($this->sisaKuota($masuk) < 1) {
            throw new RuntimeException('Satu BST maksimal '.(int) config('simba.lampiran.maks_total', 10).' lampiran. Hapus yang tidak perlu dulu.');
        }

        $jalurSementara = (string) $berkas->getRealPath();
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($jalurSementara);
        $ekstensi = ((array) config('simba.lampiran.mime', []))[$mime] ?? null;
        if ($ekstensi === null) {
            throw new RuntimeException('Jenis berkas tidak diizinkan (hanya PDF, JPG, PNG).');
        }

        $sha = (string) hash_file('sha256', $jalurSementara);
        $ukuran = (int) filesize($jalurSementara);
        $jalur = trim((string) config('simba.lampiran.folder', 'lampiran-nota'), '/').'/'.date('Y').'/'.strtolower((string) Str::ulid()).'.'.$ekstensi;

        $disk = $this->disk();
        $tersimpan = $disk->putFileAs(dirname($jalur), $berkas, basename($jalur));
        if ($tersimpan === false) {
            throw new RuntimeException('Berkas gagal disimpan di penyimpanan. Periksa izin tulis folder storage.');
        }

        try {
            return DB::transaction(function () use ($masuk, $userId, $berkas, $jalur, $mime, $ukuran, $sha) {
                $lampiran = BarangMasukLampiran::query()->create([
                    'barang_masuk_id' => $masuk->id,
                    'nama_asli' => $this->namaAman($berkas),
                    'jalur' => $jalur,
                    'mime' => $mime,
                    'ukuran' => $ukuran,
                    'sha256' => $sha,
                    'diunggah_oleh' => $userId,
                    'created_at' => now(),
                ]);
                AuditService::catat('unggah_lampiran', 'barang_masuk', $masuk->id, null, [
                    'berkas' => $lampiran->nama_asli, 'ukuran' => $ukuran, 'jenis' => $mime, 'sha256' => $sha,
                ]);

                return $lampiran;
            });
        } catch (Throwable $e) {
            $disk->delete($jalur); // jangan tinggalkan berkas tanpa catatan
            throw $e;
        }
    }

    public function hapus(BarangMasukLampiran $lampiran): void
    {
        DB::transaction(function () use ($lampiran) {
            AuditService::catat('hapus_lampiran', 'barang_masuk', $lampiran->barang_masuk_id, [
                'berkas' => $lampiran->nama_asli, 'ukuran' => $lampiran->ukuran, 'jenis' => $lampiran->mime, 'sha256' => $lampiran->sha256,
            ]);
            $lampiran->delete();
        });
        // Setelah catatan terhapus. Bila berkas fisik gagal dihapus, yang tersisa hanya berkas yatim (tidak berbahaya).
        $this->disk()->delete($lampiran->jalur);
    }

    private function namaAman(UploadedFile $berkas): string
    {
        $nama = basename(str_replace('\\', '/', (string) $berkas->getClientOriginalName()));
        $nama = preg_replace('/[\x00-\x1F\x7F]+/u', '', $nama) ?? $nama;
        $nama = mb_substr(Teks::bersih($nama), 0, 255);

        return $nama !== '' ? $nama : 'lampiran';
    }
}
