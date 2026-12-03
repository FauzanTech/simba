<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Area penampungan impor UC (Bahan Opname SAKTI): diperiksa dulu, baru disahkan (FR-20 sampai FR-22).
        Schema::create('impor_batch', function (Blueprint $t) {
            $t->id();
            $t->string('nama_file', 255);
            $t->date('tanggal_cutoff');
            $t->string('uakpb', 255)->nullable();
            $t->string('kode_uakpb', 60)->nullable();
            $t->string('status', 20)->default('draft');          // draft | disahkan
            $t->unsignedInteger('jumlah_baris')->default(0);
            $t->unsignedInteger('jumlah_siap')->default(0);
            $t->unsignedInteger('jumlah_lewati')->default(0);
            $t->unsignedInteger('jumlah_galat')->default(0);
            $t->unsignedInteger('jumlah_bersaldo')->default(0);
            $t->unsignedBigInteger('total_saldo')->default(0);
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->foreignId('disahkan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('disahkan_pada')->nullable();
            $t->timestamps();
        });

        Schema::create('impor_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('impor_batch_id')->constrained('impor_batch')->cascadeOnDelete();
            $t->unsignedInteger('baris_ke');
            $t->string('kode', 30);
            $t->string('nama', 255);
            $t->string('satuan', 50);
            $t->integer('saldo')->nullable();
            $t->string('status', 10);                            // siap | lewati | galat
            $t->string('pesan', 255)->nullable();
            $t->index(['impor_batch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impor_baris');
        Schema::dropIfExists('impor_batch');
    }
};
