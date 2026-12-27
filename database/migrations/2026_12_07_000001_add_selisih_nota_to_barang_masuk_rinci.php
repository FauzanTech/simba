<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-32: selisih nota vs fisik. Jumlah yang masuk ke stok tetap kolom "jumlah" (jumlah terima);
 * di sini ditambah jumlah menurut nota penyedia dan selisihnya (terima dikurangi nota), keduanya
 * dalam satuan beli yang sama. NULL pada jumlah_nota berarti nota tidak dicatat (data lama).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barang_masuk_rinci', function (Blueprint $t) {
            $t->unsignedInteger('jumlah_nota')->nullable()->after('satuan_terkecil');
            $t->integer('selisih')->default(0)->after('jumlah_nota');
        });
    }

    public function down(): void
    {
        Schema::table('barang_masuk_rinci', function (Blueprint $t) {
            $t->dropColumn(['jumlah_nota', 'selisih']);
        });
    }
};
