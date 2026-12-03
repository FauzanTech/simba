<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barang_keluar', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 40)->unique();
            $t->date('tanggal')->index();
            $t->foreignId('pegawai_id')->nullable()->constrained('pegawai')->restrictOnDelete();
            // Salinan data saat nota terbit, supaya nota lama tidak berubah bila data pegawai diubah.
            $t->string('penerima_nama', 150);
            $t->string('penerima_nip', 30)->nullable();
            $t->string('unit_kerja', 150)->nullable();
            $t->string('permintaan', 100)->nullable();          // isian "Permintaan ATK/ARK"
            $t->string('admin_nama', 150)->nullable();          // Administrator Gudang
            $t->string('admin_nip', 30)->nullable();
            $t->string('status', 20)->default('terbit');        // terbit | dibatalkan
            $t->string('alasan_batal', 255)->nullable();
            $t->timestamp('dibatalkan_pada')->nullable();
            $t->foreignId('dibatalkan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('barang_keluar_rinci', function (Blueprint $t) {
            $t->id();
            $t->foreignId('barang_keluar_id')->constrained('barang_keluar')->cascadeOnDelete();
            $t->foreignId('barang_id')->constrained('barang')->restrictOnDelete();
            $t->foreignId('mutasi_id')->nullable()->constrained('mutasi_stok')->restrictOnDelete();
            $t->unsignedSmallInteger('urut');
            $t->string('nama_barang', 255);                      // salinan nama saat nota terbit
            $t->string('satuan', 50);
            $t->unsignedInteger('jumlah');
            $t->string('keterangan', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barang_keluar_rinci');
        Schema::dropIfExists('barang_keluar');
    }
};
