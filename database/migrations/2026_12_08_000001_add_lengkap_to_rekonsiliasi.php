<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekonsiliasi dari UC memuat semua barang (lengkap). Rekonsiliasi dari saldo SAKTI yang diketik sebagian barang
 * tidak: hanya yang lengkap dan bersih yang boleh mengunci periode.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rekonsiliasi', function (Blueprint $t) {
            $t->boolean('lengkap')->default(true)->after('nama_file');
        });
    }

    public function down(): void
    {
        Schema::table('rekonsiliasi', function (Blueprint $t) {
            $t->dropColumn('lengkap');
        });
    }
};
