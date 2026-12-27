<?php

use App\Http\Controllers\AkunController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarangController;
use App\Http\Controllers\BarangMasukController;
use App\Http\Controllers\CadanganController;
use App\Http\Controllers\BarangKeluarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImporUcController;
use App\Http\Controllers\KategoriController;
use App\Http\Controllers\LampiranNotaController;
use App\Http\Controllers\PenyerahanRekapController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\PegawaiController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\PenyesuaianController;
use App\Http\Controllers\RekonsiliasiController;
use App\Http\Controllers\StokController;
use App\Http\Middleware\CheckRole;
use App\Support\Peran;
use Illuminate\Support\Facades\Route;

// Hak akses mengikuti matriks di panduan (turunan FR-02 dan BR-11).
$tulis = CheckRole::class . ':' . implode(',', [Peran::ADMIN, Peran::PENGURUS]);
$lihat = CheckRole::class . ':' . implode(',', [Peran::ADMIN, Peran::PENGURUS, Peran::OPERATOR, Peran::PIMPINAN]);
$adminSaja = CheckRole::class . ':' . Peran::ADMIN;
$sakti = CheckRole::class . ':' . implode(',', [Peran::ADMIN, Peran::PENGURUS, Peran::OPERATOR]);
$rekon = $sakti; // Admin, Pengurus Barang, dan Operator SAKTI melakukan rekonsiliasi

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'formMasuk'])->name('login');
    Route::post('/login', [AuthController::class, 'proses'])->middleware('throttle:60,1')->name('login.proses');
});

Route::middleware('auth')->group(function () use ($tulis, $lihat, $adminSaja, $sakti, $rekon) {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Semua peran
    Route::get('/akun/sandi', [AkunController::class, 'form'])->name('akun.sandi');
    Route::put('/akun/sandi', [AkunController::class, 'ubah'])->name('akun.sandi.ubah');
    Route::get('/stok', [StokController::class, 'index'])->name('stok.index');
    Route::get('/stok/{barang}/kartu', [StokController::class, 'kartu'])->whereNumber('barang')->name('stok.kartu');
    Route::get('/masuk', [BarangMasukController::class, 'index'])->name('masuk.index');
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/{jenis}', [LaporanController::class, 'tampil'])->whereIn('jenis', ['stok', 'mutasi', 'pengambilan', 'selisih', 'kartu', 'daftar-bst', 'ketepatan'])->name('laporan.tampil');
    Route::get('/laporan/{jenis}/excel', [LaporanController::class, 'excel'])->whereIn('jenis', ['stok', 'mutasi', 'pengambilan', 'selisih', 'kartu', 'daftar-bst', 'ketepatan'])->name('laporan.excel');
    Route::get('/laporan/{jenis}/pdf', [LaporanController::class, 'pdf'])->whereIn('jenis', ['stok', 'mutasi', 'pengambilan', 'selisih', 'kartu', 'daftar-bst', 'ketepatan'])->name('laporan.pdf');

    // Admin, Pengurus Barang (tulis)
    Route::middleware($tulis)->group(function () {
        Route::get('/api/barang/cari', [BarangController::class, 'cari'])->name('api.barang.cari');
        Route::get('/api/barang/cari-masuk', [BarangController::class, 'cariMasuk'])->name('api.barang.cari_masuk');

        Route::get('/barang/baru', [BarangController::class, 'baru'])->name('barang.baru');
        Route::post('/barang', [BarangController::class, 'simpan'])->name('barang.simpan');
        Route::get('/barang/{barang}/edit', [BarangController::class, 'edit'])->whereNumber('barang')->name('barang.edit');
        Route::put('/barang/{barang}', [BarangController::class, 'perbarui'])->whereNumber('barang')->name('barang.perbarui');
        Route::post('/barang/{barang}/toggle', [BarangController::class, 'toggle'])->whereNumber('barang')->name('barang.toggle');
        Route::post('/barang/{barang}/satuan', [BarangController::class, 'tambahSatuan'])->whereNumber('barang')->name('barang.satuan.tambah');
        Route::delete('/barang/{barang}/satuan/{satuan}', [BarangController::class, 'hapusSatuan'])->whereNumber('barang')->whereNumber('satuan')->name('barang.satuan.hapus');

        Route::get('/masuk/baru', [BarangMasukController::class, 'create'])->name('masuk.create');
        Route::post('/masuk', [BarangMasukController::class, 'store'])->name('masuk.store');
        Route::post('/masuk/{masuk}/batal', [BarangMasukController::class, 'batal'])->whereNumber('masuk')->name('masuk.batal');
        Route::post('/masuk/{masuk}/lampiran', [LampiranNotaController::class, 'simpan'])->whereNumber('masuk')->name('masuk.lampiran.simpan');
        Route::delete('/masuk/{masuk}/lampiran/{lampiran}', [LampiranNotaController::class, 'hapus'])->whereNumber(['masuk', 'lampiran'])->name('masuk.lampiran.hapus');

        Route::get('/impor-uc', [ImporUcController::class, 'index'])->name('impor.index');
        Route::post('/impor-uc', [ImporUcController::class, 'unggah'])->name('impor.unggah');
        Route::get('/impor-uc/{batch}', [ImporUcController::class, 'tinjau'])->whereNumber('batch')->name('impor.tinjau');
        Route::post('/impor-uc/{batch}/sahkan', [ImporUcController::class, 'sahkan'])->whereNumber('batch')->name('impor.sahkan');
        Route::delete('/impor-uc/{batch}', [ImporUcController::class, 'hapus'])->whereNumber('batch')->name('impor.hapus');

        Route::get('/keluar/baru', [BarangKeluarController::class, 'create'])->name('keluar.create');
        Route::post('/keluar', [BarangKeluarController::class, 'store'])->name('keluar.store');
        Route::post('/keluar/{keluar}/batal', [BarangKeluarController::class, 'batal'])->whereNumber('keluar')->name('keluar.batal');

        Route::get('/penyesuaian', [PenyesuaianController::class, 'index'])->name('penyesuaian.index');
        Route::post('/penyesuaian', [PenyesuaianController::class, 'store'])->name('penyesuaian.store');

        Route::get('/kategori', [KategoriController::class, 'index'])->name('kategori.index');
        Route::post('/kategori', [KategoriController::class, 'simpan'])->name('kategori.simpan');
        Route::put('/kategori/{kategori}', [KategoriController::class, 'perbarui'])->whereNumber('kategori')->name('kategori.perbarui');
        Route::delete('/kategori/{kategori}', [KategoriController::class, 'hapus'])->whereNumber('kategori')->name('kategori.hapus');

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
        Route::get('/rekonsiliasi', [RekonsiliasiController::class, 'index'])->name('rekon.index');
        Route::get('/rekonsiliasi/{rekon}', [RekonsiliasiController::class, 'show'])->whereNumber('rekon')->name('rekon.show');
        Route::get('/rekonsiliasi/{rekon}/excel', [RekonsiliasiController::class, 'excel'])->whereNumber('rekon')->name('rekon.excel');
        Route::get('/rekonsiliasi/{rekon}/pdf', [RekonsiliasiController::class, 'pdf'])->whereNumber('rekon')->name('rekon.pdf');
        Route::get('/keluar', [BarangKeluarController::class, 'index'])->name('keluar.index');
        Route::get('/keluar/{keluar}', [BarangKeluarController::class, 'show'])->whereNumber('keluar')->name('keluar.show');
        Route::get('/keluar/{keluar}/nota', [BarangKeluarController::class, 'nota'])->whereNumber('keluar')->name('keluar.nota');
        Route::get('/keluar/{keluar}/nota.pdf', [BarangKeluarController::class, 'pdf'])->whereNumber('keluar')->name('keluar.pdf');
    });

    // Detail dan cetak BST: semua peran (Bendahara/PPK perlu melihat dan mencetak BST)
    Route::get('/masuk/{masuk}', [BarangMasukController::class, 'show'])->whereNumber('masuk')->name('masuk.show');
    Route::get('/masuk/{masuk}/bst', [BarangMasukController::class, 'bst'])->whereNumber('masuk')->name('masuk.bst');
    Route::get('/masuk/{masuk}/bst.pdf', [BarangMasukController::class, 'pdf'])->whereNumber('masuk')->name('masuk.pdf');
    Route::get('/masuk/{masuk}/lampiran/{lampiran}', [LampiranNotaController::class, 'unduh'])->whereNumber(['masuk', 'lampiran'])->name('masuk.lampiran.unduh');

    // Admin, Pengurus Barang, Operator SAKTI: tandai BST sudah diinput di SAKTI
    Route::post('/masuk/{masuk}/sakti', [BarangMasukController::class, 'tandaiSakti'])->middleware($sakti)->whereNumber('masuk')->name('masuk.sakti');
    Route::post('/laporan/pengambilan/serah', [PenyerahanRekapController::class, 'simpan'])->middleware($sakti)->name('rekap.serah');
    Route::post('/rekap-serah/{serah}/batal', [PenyerahanRekapController::class, 'batal'])->middleware($sakti)->whereNumber('serah')->name('rekap.serah.batal');

    // Admin, Pengurus Barang, Operator SAKTI: membuat dan menyelesaikan rekonsiliasi
    Route::middleware($rekon)->group(function () {
        Route::post('/rekonsiliasi', [RekonsiliasiController::class, 'unggah'])->name('rekon.unggah');
        Route::post('/rekonsiliasi/manual', [RekonsiliasiController::class, 'manual'])->name('rekon.manual');
        Route::post('/rekonsiliasi/{rekon}/catatan', [RekonsiliasiController::class, 'catatan'])->whereNumber('rekon')->name('rekon.catatan');
        Route::post('/rekonsiliasi/{rekon}/selesai', [RekonsiliasiController::class, 'selesai'])->whereNumber('rekon')->name('rekon.selesai');
        Route::delete('/rekonsiliasi/{rekon}', [RekonsiliasiController::class, 'hapus'])->whereNumber('rekon')->name('rekon.hapus');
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

        Route::get('/cadangan', [CadanganController::class, 'index'])->name('cadangan.index');
        Route::post('/cadangan', [CadanganController::class, 'buat'])->name('cadangan.buat');
        Route::post('/cadangan/uji', [CadanganController::class, 'uji'])->name('cadangan.uji');
        Route::get('/cadangan/{nama}', [CadanganController::class, 'unduh'])->where('nama', 'simba-[0-9]{8}-[0-9]{6}\.sql\.gz')->name('cadangan.unduh');
    });
});
