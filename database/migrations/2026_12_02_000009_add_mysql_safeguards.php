<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pengaman tambahan di tingkat database (hanya MySQL/MariaDB):
 *  - stok tidak boleh negatif (FR-41),
 *  - buku mutasi dan jejak audit hanya-tambah: UPDATE dan DELETE ditolak (BR-10, FR-03).
 * Jika akun database tidak punya hak membuat trigger, langkah ini dilewati dengan peringatan;
 * aplikasi tetap menjaga aturan yang sama di tingkat kode.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        try {
            DB::statement('ALTER TABLE barang ADD CONSTRAINT ck_barang_stok_tak_negatif CHECK (stok_saat_ini >= 0)');
        } catch (Throwable $e) {
            echo "  [peringatan] CHECK stok >= 0 tidak dibuat: {$e->getMessage()}\n";
        }

        foreach (['mutasi_stok', 'jejak_audit'] as $tabel) {
            foreach (['UPDATE' => 'diubah', 'DELETE' => 'dihapus'] as $aksi => $kata) {
                $nama = "{$tabel}_tolak_" . strtolower($aksi);
                try {
                    DB::unprepared("DROP TRIGGER IF EXISTS {$nama}");
                    DB::unprepared(
                        "CREATE TRIGGER {$nama} BEFORE {$aksi} ON {$tabel} FOR EACH ROW "
                        . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabel} bersifat hanya-tambah, tidak boleh {$kata}'"
                    );
                } catch (Throwable $e) {
                    echo "  [peringatan] trigger {$nama} tidak dibuat: {$e->getMessage()}\n";
                }
            }
        }
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (['mutasi_stok', 'jejak_audit'] as $tabel) {
            foreach (['update', 'delete'] as $aksi) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$tabel}_tolak_{$aksi}");
            }
        }
        try {
            DB::statement('ALTER TABLE barang DROP CHECK ck_barang_stok_tak_negatif');
        } catch (Throwable $e) {
            // MariaDB memakai sintaks DROP CONSTRAINT
            try {
                DB::statement('ALTER TABLE barang DROP CONSTRAINT ck_barang_stok_tak_negatif');
            } catch (Throwable $e2) {
            }
        }
    }
};
