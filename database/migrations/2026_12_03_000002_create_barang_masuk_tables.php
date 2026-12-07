<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barang_masuk', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 80)->unique();                    // nomor BST
            $t->date('tanggal')->index();
            // Salinan data pihak saat BST terbit.
            $t->string('penyedia_nama', 200);                     // PIHAK PERTAMA
            $t->string('pihak1_jabatan', 100)->nullable();
            $t->string('pihak2_nama', 150)->nullable();           // PIHAK KEDUA (penerima barang)
            $t->string('pihak2_alamat', 255)->nullable();
            $t->string('pihak2_jabatan', 150)->nullable();
            $t->string('no_nota', 100)->nullable();               // nomor faktur/kuitansi penyedia
            $t->string('catatan', 255)->nullable();
            $t->string('status', 20)->default('terbit');          // terbit | dibatalkan
            $t->string('alasan_batal', 255)->nullable();
            $t->timestamp('dibatalkan_pada')->nullable();
            $t->foreignId('dibatalkan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('diinput_sakti_pada')->nullable();      // FR-35: sudah diinput di SAKTI
            $t->foreignId('diinput_sakti_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('barang_masuk_rinci', function (Blueprint $t) {
            $t->id();
            $t->foreignId('barang_masuk_id')->constrained('barang_masuk')->cascadeOnDelete();
            $t->foreignId('barang_id')->constrained('barang')->restrictOnDelete();
            $t->foreignId('mutasi_id')->nullable()->constrained('mutasi_stok')->restrictOnDelete();
            $t->unsignedSmallInteger('urut');
            $t->string('nama_barang', 255);                       // salinan nama saat BST terbit
            $t->unsignedInteger('jumlah');                        // dalam satuan beli
            $t->string('satuan', 50);                             // satuan beli
            $t->unsignedInteger('faktor')->default(1);            // konversi ke satuan terkecil
            $t->unsignedBigInteger('jumlah_terkecil');            // jumlah x faktor: inilah yang masuk ke stok
            $t->string('satuan_terkecil', 50);
            $t->decimal('harga_satuan', 15, 2)->nullable();       // per satuan beli
            $t->decimal('nilai', 17, 2)->nullable();              // jumlah x harga_satuan = kolom "Jumlah" pada BST
            $t->string('keterangan', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barang_masuk_rinci');
        Schema::dropIfExists('barang_masuk');
    }
};
