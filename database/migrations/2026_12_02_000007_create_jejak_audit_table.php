<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jejak_audit', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('user_nama', 100)->nullable();
            $t->string('objek_tipe', 60);
            $t->unsignedBigInteger('objek_id')->nullable();
            $t->string('aksi', 40);
            $t->json('sebelum')->nullable();
            $t->json('sesudah')->nullable();
            $t->string('keterangan', 255)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('waktu')->nullable()->index();
            $t->index(['objek_tipe', 'objek_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jejak_audit');
    }
};
