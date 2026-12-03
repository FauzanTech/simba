# SIMBA (Laravel + MySQL) — Tahap A: UC → Barang Keluar → Nota

Tahap pertama pembangunan SIMBA, mengikuti panduan Langkah 1–3 dan 5 serta sebagian Langkah 6:
**file UC (Bahan Opname SAKTI) menjadi modal awal** (master barang + saldo awal) dan
**Nota Pengambilan Barang menjadi keluaran** (tampilan cetak A4 dan PDF yang meniru formulir `NOTA_PENGAMBILAN_BARANG_PERSEDIAAN_2026.docx`).

## Yang sudah ada

| Bagian | Isi |
| --- | --- |
| Login dan peran | Admin, Pengurus Barang, Operator SAKTI, Bendahara, PPK, Pimpinan; ganti kata sandi sendiri |
| Impor UC | Unggah XLSX, pratinjau per baris, angka kontrol, sahkan (satu transaksi) |
| Master barang | Nama identik SAKTI, satuan, stok minimum, aktif/nonaktif, pencegah nama aktif ganda |
| Buku mutasi | Stok = jumlah mutasi; hanya-tambah; pembatalan lewat mutasi lawan |
| Barang keluar | Layar ala kasir (ketik, Enter, jumlah, Enter), stok dicek di dalam transaksi |
| Nota | Nomor otomatis, tampilan cetak, PDF, status DIBATALKAN |
| Stok dan kartu persediaan | Saldo berjalan per barang |
| Pegawai/penerima | Tambah satu-satu atau tempel dari Excel |
| Pengaturan, jejak audit | Kop, Administrator Gudang, pola nomor; log siapa-kapan-apa |

Belum ada (langkah berikutnya): Barang Masuk dan BST, konversi/normalisasi satuan, rekonsiliasi, laporan periode.

## Pasang (Windows, paling mudah dengan Laragon)

1. Pasang **Laragon (Full)**: sudah berisi PHP 8.3, MySQL 8, dan Composer. Buka Laragon, klik **Start All**.
2. Buka **Terminal** Laragon, lalu buat proyek Laravel baru:
   ```
   composer create-project laravel/laravel simba
   ```
3. Salin **seluruh isi folder `simba-laravel`** (zip ini) ke dalam folder `simba`. Pilih **Timpa/Replace** bila ditanya.
4. Di Terminal, masuk ke folder proyek lalu pasang pustaka PDF:
   ```
   cd simba
   composer require barryvdh/laravel-dompdf
   ```
5. Buat database `simba` (Laragon > Database, atau):
   ```
   mysql -u root -e "CREATE DATABASE simba CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   ```
6. Buka file `.env`, ubah ke MySQL (di Laravel baru barisnya masih `sqlite` dan sebagian diberi tanda `#`):
   ```
   APP_NAME=SIMBA
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=simba
   DB_USERNAME=root
   DB_PASSWORD=
   ```
7. Buat tabel dan akun awal:
   ```
   php artisan migrate --seed
   ```
   **Catat kata sandi sementara** untuk `admin` dan `pengurus` yang tampil di layar (hanya muncul sekali).
8. Jalankan: `php artisan serve`, lalu buka http://127.0.0.1:8000 (atau http://simba.test bila memakai Laragon).

Ekstensi PHP yang dipakai: `zip`, `mbstring`, `xml`, `gd`, `fileinfo`, `pdo_mysql` (semuanya aktif bawaan Laragon).

## Pemakaian pertama

1. Masuk sebagai `admin`, buka **Ganti kata sandi**.
2. **Pengaturan**: isi nama dan NIP **Administrator Gudang** (tercetak di sisi kiri nota); cek kop dan kota tanda tangan.
3. **Pegawai / Penerima**: tempel daftar pegawai (Nama, NIP, Unit kerja; kolom dipisah tab atau `|`).
4. **Impor UC (Saldo Awal)**: unggah `UC_PER014_Bahan_Opname_Fisik.xlsx`. Untuk berkas yang Anda kirim, pratinjau harus menunjukkan
   **2.370 baris, 83 bersaldo, total saldo 1.233, 0 galat**. Bila cocok dengan cetakan SAKTI, centang konfirmasi lalu **Sahkan**.
   - Barang bersaldo menjadi **aktif**; 2.287 barang bersaldo 0 masuk master sebagai **nonaktif** (supaya pilihan transaksi bersih dan tidak ada nama aktif ganda). Aktifkan lagi dari Master Barang saat barangnya dibeli.
5. **+ Barang Keluar**: pilih tanggal dan penerima, ketik nama barang, Enter, isi jumlah, Enter, ulangi, lalu **Terbitkan nota**. Buka nota untuk cetak atau unduh PDF.

## Aturan yang ditegakkan

- Stok tidak pernah diedit langsung; hanya `StokService` yang menulis mutasi, selalu di dalam transaksi dengan baris barang terkunci (`SELECT ... FOR UPDATE`, urut id).
- Stok negatif ditolak (kode dan `CHECK` di MySQL 8). Dua orang mengambil barang yang sama bersamaan: yang kedua ditolak bila stok habis.
- `mutasi_stok` dan `jejak_audit` hanya-tambah: aplikasi tidak pernah meng-update/menghapusnya, dan migrasi `..._add_mysql_safeguards` memasang trigger MySQL yang menolak UPDATE/DELETE (dilewati dengan peringatan bila akun database tidak berhak membuat trigger).
- Satu mutasi hanya bisa dibatalkan sekali, satu barang hanya punya satu saldo awal (unique di database).
- Nama barang aktif tidak boleh kembar (unique pada `nama_kunci`, terisi hanya untuk barang aktif).
- Nota menyimpan salinan nama barang, penerima, NIP, dan Administrator Gudang saat terbit, jadi nota lama tidak berubah bila master diubah.
- Satu nota maksimal 15 baris (sama dengan formulir kertas). Nomor nota memakai pola di Pengaturan, default `0001/NPB/2026`, dan nomor kecil itu dicetak di kaki halaman nota untuk penelusuran.
- Zona waktu dipaksa WITA di `AppServiceProvider` (bawaan Laravel UTC membuat tanggal mundur sehari sebelum pukul 08.00).

Pemeriksaan malam (opsional): `php artisan simba:periksa-stok` membandingkan `stok_saat_ini` dengan jumlah seluruh mutasi.

## Status pengujian (jujur)

Sudah saya uji dengan berkas Anda:
- Parser UC pada file asli: 2.370 baris, 83 bersaldo, total 1.233, 0 galat (dibandingkan dengan analisis terpisah).
- Tampilan nota di dompdf versus render formulir `.docx` asli: garis kolom tabel identik, posisi teks selisih ≤ 1 piksel pada 80 dpi, tersisa 1 halaman, termasuk teks panjang dan tanda DIBATALKAN.
- Semua berkas PHP lolos `php -l`; semua view Blade lolos pemeriksaan sintaks dan keseimbangan direktif; JavaScript lolos pemeriksaan sintaks.

**Belum** bisa saya jalankan: aplikasi di atas Laravel dan MySQL sungguhan (lingkungan saya tidak bisa mengunduh paket Composer). Jadi migrasi pertama dan klik-klik layar adalah ujian sebenarnya.
Tes otomatis sudah ditulis (`tests/`) tetapi belum dijalankan; jalankan `php artisan test` setelah langkah 7. Bila ada galat, kirim pesan galatnya.

## Catatan data UC

Sebagian barang bersaldo di UC memakai satuan besar (mis. `Lusin`, `Dos`, `Pak`). Saat ini stok disimpan **persis seperti di SAKTI** dan nota mengeluarkan dalam satuan yang sama. Normalisasi ke satuan terkecil (lusin ke buah) adalah keputusan terbuka #3 di PRD dan akan dikerjakan bersama Barang Masuk.
