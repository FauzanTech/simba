<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaturan', function (Blueprint $t) {
            $t->string('kunci', 60)->primary();
            $t->text('nilai')->nullable();
        });

        Schema::create('penomoran', function (Blueprint $t) {
            $t->id();
            $t->string('jenis', 30);
            $t->unsignedSmallInteger('tahun');
            $t->unsignedInteger('terakhir')->default(0);
            $t->unique(['jenis', 'tahun']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penomoran');
        Schema::dropIfExists('pengaturan');
    }
};
