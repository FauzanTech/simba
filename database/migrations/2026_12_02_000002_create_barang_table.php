<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barang', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 30)->unique();                  // kode barang SAKTI (16 digit)
            $t->string('nama_baku', 255);                       // identik dengan nama di SAKTI (BR-02)
            // Nama ternormalisasi, hanya terisi bila barang aktif. Unique di sini mencegah nama aktif ganda (BR-08)
            // tetapi tetap mengizinkan nama yang sama pada barang nonaktif.
            $t->string('nama_kunci', 255)->nullable()->unique();
            $t->string('kelompok', 10)->nullable()->index();    // 7 digit pertama kode SAKTI
            $t->string('merek', 100)->nullable();
            $t->string('tipe', 150)->nullable();
            $t->string('satuan', 50);                           // satuan terkecil
            $t->unsignedInteger('stok_minimum')->default(0);
            $t->integer('stok_saat_ini')->default(0);           // cache; sumber kebenaran = mutasi_stok
            $t->boolean('aktif')->default(true)->index();
            $t->timestamps();
            $t->index('nama_baku');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barang');
    }
};
