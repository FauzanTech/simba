<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rekonsiliasi stok SIMBA dengan saldo SAKTI (UC / Bahan Opname) pada satu tanggal acuan (FR-60 sampai FR-63).
        Schema::create('rekonsiliasi', function (Blueprint $t) {
            $t->id();
            $t->date('tanggal_acuan');
            $t->string('nama_file', 255);
            $t->string('uakpb', 255)->nullable();
            $t->string('kode_uakpb', 60)->nullable();
            $t->string('status', 20)->default('draft');          // draft | selesai
            $t->unsignedInteger('jumlah_cocok')->default(0);
            $t->unsignedInteger('jumlah_selisih')->default(0);
            $t->unsignedInteger('jumlah_satuan_beda')->default(0);
            $t->unsignedInteger('jumlah_hanya_sakti')->default(0);
            $t->unsignedInteger('jumlah_hanya_simba')->default(0);
            $t->unsignedInteger('jumlah_nol')->default(0);
            $t->unsignedInteger('jumlah_galat_uc')->default(0);
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->foreignId('diselesaikan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('diselesaikan_pada')->nullable();
            $t->timestamps();
        });

        Schema::create('rekonsiliasi_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rekonsiliasi_id')->constrained('rekonsiliasi')->cascadeOnDelete();
            $t->foreignId('barang_id')->nullable()->constrained('barang')->restrictOnDelete();
            $t->string('kode', 30);
            $t->string('nama', 255);
            $t->string('satuan_sakti', 50)->nullable();
            $t->integer('saldo_sakti')->nullable();
            $t->string('satuan_simba', 50)->nullable();
            $t->integer('saldo_simba')->nullable();              // stok SIMBA pada tanggal acuan (satuan terkecil)
            $t->bigInteger('saldo_sakti_konversi')->nullable();  // saldo SAKTI setelah dikonversi ke satuan terkecil
            $t->bigInteger('selisih')->nullable();               // SIMBA - SAKTI
            $t->string('status', 20);                            // cocok | selisih | satuan_beda | hanya_sakti | hanya_simba
            $t->string('catatan', 255)->nullable();
            $t->index(['rekonsiliasi_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rekonsiliasi_baris');
        Schema::dropIfExists('rekonsiliasi');
    }
};
