<?php

use App\Http\Controllers\AkunController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarangController;
use App\Http\Controllers\BarangKeluarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImporUcController;
use App\Http\Controllers\PegawaiController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\StokController;
use App\Http\Middleware\CheckRole;
use App\Support\Peran;
use Illuminate\Support\Facades\Route;

// Hak akses mengikuti matriks di panduan (turunan FR-02 dan BR-11).
$tulis = CheckRole::class . ':' . implode(',', [Peran::ADMIN, Peran::PENGURUS]);
$lihat = CheckRole::class . ':' . implode(',', [Peran::ADMIN, Peran::PENGURUS, Peran::OPERATOR, Peran::PIMPINAN]);
$adminSaja = CheckRole::class . ':' . Peran::ADMIN;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'formMasuk'])->name('login');
    Route::post('/login', [AuthController::class, 'proses'])->middleware('throttle:10,1')->name('login.proses');
});

Route::middleware('auth')->group(function () use ($tulis, $lihat, $adminSaja) {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Semua peran
    Route::get('/akun/sandi', [AkunController::class, 'form'])->name('akun.sandi');
    Route::put('/akun/sandi', [AkunController::class, 'ubah'])->name('akun.sandi.ubah');
    Route::get('/stok', [StokController::class, 'index'])->name('stok.index');
    Route::get('/stok/{barang}/kartu', [StokController::class, 'kartu'])->whereNumber('barang')->name('stok.kartu');

    // Admin, Pengurus Barang (tulis)
    Route::middleware($tulis)->group(function () {
        Route::get('/api/barang/cari', [BarangController::class, 'cari'])->name('api.barang.cari');

        Route::get('/barang/baru', [BarangController::class, 'baru'])->name('barang.baru');
        Route::post('/barang', [BarangController::class, 'simpan'])->name('barang.simpan');
        Route::get('/barang/{barang}/edit', [BarangController::class, 'edit'])->whereNumber('barang')->name('barang.edit');
        Route::put('/barang/{barang}', [BarangController::class, 'perbarui'])->whereNumber('barang')->name('barang.perbarui');
        Route::post('/barang/{barang}/toggle', [BarangController::class, 'toggle'])->whereNumber('barang')->name('barang.toggle');

        Route::get('/impor-uc', [ImporUcController::class, 'index'])->name('impor.index');
        Route::post('/impor-uc', [ImporUcController::class, 'unggah'])->name('impor.unggah');
        Route::get('/impor-uc/{batch}', [ImporUcController::class, 'tinjau'])->whereNumber('batch')->name('impor.tinjau');
        Route::post('/impor-uc/{batch}/sahkan', [ImporUcController::class, 'sahkan'])->whereNumber('batch')->name('impor.sahkan');
        Route::delete('/impor-uc/{batch}', [ImporUcController::class, 'hapus'])->whereNumber('batch')->name('impor.hapus');

        Route::get('/keluar/baru', [BarangKeluarController::class, 'create'])->name('keluar.create');
        Route::post('/keluar', [BarangKeluarController::class, 'store'])->name('keluar.store');
        Route::post('/keluar/{keluar}/batal', [BarangKeluarController::class, 'batal'])->whereNumber('keluar')->name('keluar.batal');

        Route::get('/pegawai', [PegawaiController::class, 'index'])->name('pegawai.index');
        Route::post('/pegawai', [PegawaiController::class, 'simpan'])->name('pegawai.simpan');
        Route::post('/pegawai/impor', [PegawaiController::class, 'impor'])->name('pegawai.impor');
        Route::get('/pegawai/{pegawai}/edit', [PegawaiController::class, 'edit'])->whereNumber('pegawai')->name('pegawai.edit');
        Route::put('/pegawai/{pegawai}', [PegawaiController::class, 'perbarui'])->whereNumber('pegawai')->name('pegawai.perbarui');
        Route::post('/pegawai/{pegawai}/toggle', [PegawaiController::class, 'toggle'])->whereNumber('pegawai')->name('pegawai.toggle');
    });

    // Admin, Pengurus Barang, Operator SAKTI, Pimpinan (lihat)
    Route::middleware($lihat)->group(function () {
        Route::get('/barang', [BarangController::class, 'index'])->name('barang.index');
        Route::get('/keluar', [BarangKeluarController::class, 'index'])->name('keluar.index');
        Route::get('/keluar/{keluar}', [BarangKeluarController::class, 'show'])->whereNumber('keluar')->name('keluar.show');
        Route::get('/keluar/{keluar}/nota', [BarangKeluarController::class, 'nota'])->whereNumber('keluar')->name('keluar.nota');
        Route::get('/keluar/{keluar}/nota.pdf', [BarangKeluarController::class, 'pdf'])->whereNumber('keluar')->name('keluar.pdf');
    });

    // Admin saja
    Route::middleware($adminSaja)->group(function () {
        Route::get('/pengguna', [PenggunaController::class, 'index'])->name('pengguna.index');
        Route::get('/pengguna/baru', [PenggunaController::class, 'baru'])->name('pengguna.baru');
        Route::post('/pengguna', [PenggunaController::class, 'simpan'])->name('pengguna.simpan');
        Route::get('/pengguna/{pengguna}/edit', [PenggunaController::class, 'edit'])->whereNumber('pengguna')->name('pengguna.edit');
        Route::put('/pengguna/{pengguna}', [PenggunaController::class, 'perbarui'])->whereNumber('pengguna')->name('pengguna.perbarui');

        Route::get('/pengaturan', [PengaturanController::class, 'edit'])->name('pengaturan.edit');
        Route::put('/pengaturan', [PengaturanController::class, 'perbarui'])->name('pengaturan.perbarui');
        Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
    });
});
