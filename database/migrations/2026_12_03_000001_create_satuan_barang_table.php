<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satuan pembelian tambahan per barang, mis. 1 Lusin = 12 Buah (FR-11). Satuan terkecil tetap di barang.satuan.
        Schema::create('satuan_barang', function (Blueprint $t) {
            $t->id();
            $t->foreignId('barang_id')->constrained('barang')->cascadeOnDelete();
            $t->string('nama', 50);
            $t->unsignedInteger('faktor');           // 1 satuan ini = faktor x satuan terkecil
            $t->timestamps();
            $t->unique(['barang_id', 'nama']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('satuan_barang');
    }
};
