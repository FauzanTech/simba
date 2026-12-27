<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BR-07 (opsional): rentang tanggal rekap pengambilan yang sudah diserahkan ke Operator SAKTI untuk diinput ke SAKTI.
 * Baris tidak dihapus: salah tandai dibatalkan dengan alasan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rekap_diserahkan', function (Blueprint $t) {
            $t->id();
            $t->date('dari');
            $t->date('sampai');
            $t->string('catatan', 255)->nullable();
            $t->timestamp('diserahkan_pada');
            $t->foreignId('diserahkan_oleh')->constrained('users')->restrictOnDelete();
            $t->timestamp('dibatalkan_pada')->nullable();
            $t->foreignId('dibatalkan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('alasan_batal', 255)->nullable();

            $t->index(['dari', 'sampai']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rekap_diserahkan');
    }
};
