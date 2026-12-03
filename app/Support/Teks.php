<?php

declare(strict_types=1);

namespace App\Support;

final class Teks
{
    /**
     * Rapikan teks sel: buang spasi di ujung (termasuk spasi non-pecah) dan ubah baris baru
     * menjadi spasi. Spasi di tengah dibiarkan agar nama tetap identik dengan SAKTI (BR-02).
     */
    public static function bersih(?string $s): string
    {
        if ($s === null) {
            return '';
        }
        $s = preg_replace('/[\r\n\t]+/u', ' ', $s) ?? $s;

        return preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $s) ?? $s;
    }

    /** Kunci pembanding nama: huruf kecil dan spasi dirapatkan. Dipakai untuk mencegah nama aktif ganda. */
    public static function kunci(string $s): string
    {
        $s = preg_replace('/[\s\x{00A0}]+/u', ' ', $s) ?? $s;

        return mb_strtolower(trim($s), 'UTF-8');
    }

    /** Kunci longgar (hanya huruf dan angka). Dipakai untuk peringatan "nama mirip". */
    public static function longgar(string $s): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s, 'UTF-8')) ?? '';
    }

    /** Escape karakter khusus LIKE agar input pengguna tidak dianggap pola. */
    public static function likeAman(string $s): string
    {
        return addcslashes($s, '\\%_');
    }
}
