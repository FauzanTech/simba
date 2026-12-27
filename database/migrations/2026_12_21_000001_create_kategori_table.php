<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kategori bernama (FR-10): pengelompokan internal untuk memudahkan pencarian dan penyaringan.
        // Tidak mengubah nama barang (tetap identik SAKTI) dan tidak menyentuh stok.
        Schema::create('kategori', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 100);
            $t->string('nama_kunci', 100)->unique();
            $t->timestamps();
        });

        Schema::table('barang', function (Blueprint $t) {
            $t->foreignId('kategori_id')->nullable()->after('kelompok')->constrained('kategori')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('barang', function (Blueprint $t) {
            $t->dropConstrainedForeignId('kategori_id');
        });
        Schema::dropIfExists('kategori');
    }
};
