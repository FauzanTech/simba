<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pegawai', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 150);
            $t->string('nip', 30)->nullable();
            $t->string('unit_kerja', 150)->nullable();
            $t->string('jabatan', 150)->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
            $t->index('nama');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pegawai');
    }
};
