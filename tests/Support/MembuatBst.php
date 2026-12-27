<?php

namespace Tests\Support;

use App\Models\Barang;
use App\Models\BarangMasuk;
use App\Models\User;
use App\Support\Peran;

/** Bahan bersama tes BST: pengguna, barang berkonversi (Box = 5 Rim), dan penerbitan BST lewat formulir. */
trait MembuatBst
{
    protected function penggunaDengan(string $peran = Peran::PENGURUS): User
    {
        return User::query()->firstOrCreate(['username' => 'uji_' . $peran], [
            'name' => 'Uji ' . $peran, 'email' => "uji_{$peran}@simba.local",
            'password' => 'rahasia123', 'role' => $peran, 'aktif' => true,
        ]);
    }

    /** Kertas HVS, satuan terkecil Rim, dengan satuan beli Box (1 Box = 5 Rim). */
    protected function barangKertas(): Barang
    {
        $this->actingAs($this->penggunaDengan());
        $b = Barang::query()->create(['kode' => '1010301001000001', 'nama_baku' => 'Kertas HVS A4 70 gr', 'satuan' => 'Rim']);
        $this->post(route('barang.satuan.tambah', $b), ['satuan_nama' => 'Box', 'faktor' => 5])->assertSessionHasNoErrors();

        return $b;
    }

    /**
     * @param  array<string, mixed>  $baris  menimpa baris pertama
     * @param  array<string, mixed>  $header  menimpa isian kepala BST
     */
    protected function dataBst(Barang $b, array $baris = [], array $header = []): array
    {
        return $header + [
            'tanggal' => now()->toDateString(), 'penyedia_nama' => 'CV Sumber Jaya', 'pihak1_jabatan' => 'Pemberi Barang',
            'pihak2_nama' => 'Syahruddin', 'pihak2_alamat' => 'Jl. Uji', 'pihak2_jabatan' => 'Staf Umum',
            'baris' => [$baris + ['barang_id' => $b->id, 'jumlah' => 5, 'satuan' => 'Rim']],
        ];
    }

    /** @param  array<string, mixed>  $baris @param  array<string, mixed>  $header */
    protected function terbitkanBst(Barang $b, array $baris = [], array $header = []): BarangMasuk
    {
        $this->actingAs($this->penggunaDengan());
        $this->post(route('masuk.store'), $this->dataBst($b, $baris, $header))->assertSessionHasNoErrors();

        return BarangMasuk::query()->latest('id')->firstOrFail();
    }
}
