<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** FR-37: lampiran nota (PDF/JPG/PNG) pada BST. Berkas disimpan di luar folder web; di sini hanya petunjuknya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barang_masuk_lampiran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('barang_masuk_id')->constrained('barang_masuk')->restrictOnDelete();
            $t->string('nama_asli', 255);                       // nama berkas dari pengguna (hanya untuk tampilan)
            $t->string('jalur', 255)->unique();                 // lokasi di disk lampiran, dibuat sistem (bukan dari pengguna)
            $t->string('mime', 100);
            $t->unsignedInteger('ukuran');                      // byte
            $t->char('sha256', 64);
            $t->foreignId('diunggah_oleh')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at')->nullable();

            $t->index('barang_masuk_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barang_masuk_lampiran');
    }
};
