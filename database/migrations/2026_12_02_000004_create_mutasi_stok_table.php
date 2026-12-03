<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Buku mutasi: hanya-tambah. Stok = jumlah seluruh mutasi (PRD bagian 11).
        Schema::create('mutasi_stok', function (Blueprint $t) {
            $t->id();
            $t->foreignId('barang_id')->constrained('barang')->restrictOnDelete();
            $t->date('tanggal');
            $t->string('jenis', 20);                            // saldo_awal | masuk | keluar | penyesuaian
            $t->integer('jumlah');                              // bertanda: + masuk, - keluar
            $t->string('ref_tipe', 40)->nullable();             // mis. barang_keluar, impor_batch
            $t->unsignedBigInteger('ref_id')->nullable();
            // Satu mutasi hanya boleh dibatalkan sekali: dijaga oleh unique di database.
            $t->unsignedBigInteger('membatalkan_id')->nullable()->unique();
            // Satu barang hanya boleh punya satu saldo awal: dijaga oleh unique di database.
            $t->unsignedBigInteger('saldo_awal_kunci')->nullable()->unique();
            $t->string('keterangan', 255)->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at')->nullable();

            $t->foreign('membatalkan_id')->references('id')->on('mutasi_stok')->restrictOnDelete();
            $t->index(['barang_id', 'tanggal', 'id']);
            $t->index(['ref_tipe', 'ref_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mutasi_stok');
    }
};
