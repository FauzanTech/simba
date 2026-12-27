<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Referensi kontrak/PPK pada BST (FR-30). Salinan data saat BST terbit: tidak merujuk ke tabel lain,
        // sehingga perubahan di tempat lain tidak mengubah BST yang sudah terbit.
        Schema::table('barang_masuk', function (Blueprint $t) {
            $t->string('kontrak_nomor', 150)->nullable()->after('no_nota');
            $t->date('kontrak_tanggal')->nullable()->after('kontrak_nomor');
            $t->string('kontrak_ppk', 150)->nullable()->after('kontrak_tanggal');
        });
    }

    public function down(): void
    {
        Schema::table('barang_masuk', function (Blueprint $t) {
            $t->dropColumn(['kontrak_nomor', 'kontrak_tanggal', 'kontrak_ppk']);
        });
    }
};
