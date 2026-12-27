# SIMBA (Laravel + MySQL) — Tahap A sampai E

**A**: UC (Bahan Opname SAKTI) → master barang + saldo awal → Barang Keluar → Nota.
**B**: Barang Masuk → Berita Acara Serah Terima (BST), konversi satuan.
**C**: Rekonsiliasi dengan UC, laporan (layar, Excel, PDF), rekap pengambilan, penyesuaian stok.
**D**: Cadangan database harian, salinan ke perangkat lain, dan uji pemulihan.
**E** (baru): Selisih nota vs fisik dan lampiran nota pada BST, kartu persediaan dan daftar BST yang bisa dicetak, periode cepat, dashboard, saldo SAKTI manual, UC dalam bentuk CSV, laporan ketepatan pencatatan, peringatan nama mirip, kunci periode opsional, pembatasan login per akun, waktu habis sesi, stok minimum bawaan, batas satuan tambahan, dan penandaan rekap yang sudah diserahkan ke Operator SAKTI.

## Isi

| Bagian | Tahap | Isi |
| --- | --- | --- |
| Login dan peran | A | Admin, Pengurus Barang, Operator SAKTI, Bendahara, PPK, Pimpinan |
| Impor UC | A | Pratinjau, angka kontrol, sahkan sebagai saldo awal |
| Barang Keluar + Nota | A | Layar ala kasir, nomor otomatis, cetak/PDF |
| Barang Masuk + BST | B | Formulir ala kasir, cetak/PDF mengikuti contoh BST, satuan pembelian |
| Rekonsiliasi | C | UC terbaru dibandingkan dengan stok SIMBA pada tanggal acuan; catatan per baris; selesai/terkunci; Excel dan PDF |
| Laporan | C | Stok saat ini, Mutasi per periode, Rekap pengambilan (per barang, per penerima, rinci): layar, Excel, PDF |
| Cadangan | D | Menu Admin > Cadangan: buat sekarang, uji pemulihan, unduh; perintah `simba:cadangkan` untuk jadwal harian |
| Penyesuaian stok | C | Tambah, kurangi, atau atur stok menjadi angka hitung fisik; alasan wajib; tercatat sebagai mutasi |
| Selisih nota vs fisik | E | Kolom Jumlah nota dan Jumlah terima pada Barang Masuk; selisih disimpan, keterangan wajib bila berbeda, tercetak di kolom Keterangan BST; laporan Selisih penerimaan |
| Lampiran nota | E | PDF/JPG/PNG pada BST, disimpan di luar folder web, hanya bisa dibuka lewat SIMBA; unggah dan hapus tercatat di jejak audit |
| Kartu persediaan dan Daftar BST | E | Layar, Excel, dan PDF/cetak dari halaman Kartu dan halaman Daftar BST (membawa penyaring yang sedang aktif) |
| Periode cepat | E | Hari ini, kemarin, minggu ini, minggu lalu, bulan ini, bulan lalu pada laporan berperiode |
| Dashboard | E | Ditambah BST terbaru, jumlah baris berselisih 30 hari, dan ringkasan rekonsiliasi terakhir |
| Rekonsiliasi manual | E | Ketik saldo SAKTI sebagian barang tanpa berkas UC |
| UC dalam CSV | E | Impor dan rekonsiliasi menerima .csv selain .xlsx |
| Ketepatan pencatatan | E | Laporan persen nota dan BST yang dicatat pada hari kejadian (target 95%), ringkasan atau daftar yang terlambat; kartu di dashboard; formulir memberi peringatan bila tanggal bukan hari ini |
| Nama mirip | E | Saat menambah dan mengganti nama barang: peringatan (tidak memblokir) untuk nama yang beda spasi/tanda baca atau salah ketik; varian yang hanya beda angka tidak diperingatkan |
| Kunci periode | E | Opsional, mati bawaan (Pengaturan, Admin): tanggal acuan rekonsiliasi terakhir yang selesai, lengkap, dan bersih menolak transaksi bertanggal sampai batas itu |
| Pembatasan login | E | 5 percobaan gagal per kombinasi username dan IP mengunci 15 menit; opsi "ingat saya" dihapus |
| Waktu habis sesi | E | Diatur Admin di Pengaturan (5 sampai 1440 menit tidak aktif); kosong = SESSION_LIFETIME di .env |
| Pengaturan barang | E | Admin mengatur stok minimum bawaan (barang baru dari formulir) dan batas satuan pembelian tambahan per barang (1 sampai 5; bawaan 2) |
| Header keamanan | E | Semua halaman membawa nosniff, larangan dibingkai situs lain, kebijakan referrer; HSTS hanya lewat HTTPS |
| Penyerahan rekap | E | Opsional (BR-07): di rekap pengambilan, tandai rentang yang sudah diserahkan ke Operator SAKTI; nota yang diinput sesudahnya dideteksi sebagai susulan |

## Memasang dari nol (Windows + Laragon)

1. Pasang **Laragon (Full)** lalu **Start All**.
2. Terminal Laragon: `composer create-project laravel/laravel simba`
3. Salin **seluruh isi folder `simba-laravel`** ke folder `simba` (pilih Timpa).
4. `cd simba` lalu `composer require barryvdh/laravel-dompdf`
5. Buat database: `mysql -u root -e "CREATE DATABASE simba CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"`
6. Di `.env`: `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=simba`, `DB_USERNAME=root`, `DB_PASSWORD=` (hapus tanda `#` di depan baris DB_* bila ada).
7. `php artisan migrate --seed` dan **catat kata sandi sementara** `admin` dan `pengurus`.
8. `php artisan test` (berjalan di database terpisah `simba_test` yang dibuat otomatis; database `simba` tidak disentuh), lalu `php artisan serve` dan buka http://127.0.0.1:8000

`composer create-project laravel/laravel simba` kini menghasilkan **Laravel 13** (butuh PHP 8.3 atau lebih baru; Laragon Full sudah memenuhinya). Kode ini diuji pada Laravel 13.45 dengan `barryvdh/laravel-dompdf` 3.1.

## Menjalankan tes

`php artisan test` memakai database **`simba_test`** pada server MySQL yang sama (host, pengguna, dan kata sandi dari `.env`). Database itu dibuat otomatis, dan `tests/TestCase.php` menolak berjalan di database mana pun yang namanya tidak memuat `_test`, sehingga data kerja di `simba` tidak mungkin terhapus oleh tes. Lari cepat tanpa MySQL (SQLite di memori; tes pengaman database dilewati): `php vendor/bin/phpunit --configuration phpunit.sqlite.xml`.

## Sudah memasang tahap sebelumnya? Cukup perbarui

Salin isi folder ini menimpa proyek, lalu `php artisan migrate`. Data lama tidak berubah; tahap E hanya menambah kolom `jumlah_nota` dan `selisih` pada `barang_masuk_rinci` (BST lama tampil dengan tanda "–" pada Menurut nota) dan tabel `barang_masuk_lampiran`.

## Selisih nota dan lampiran nota

1. Di **Barang Masuk**, isi **Jumlah nota** sesuai nota penyedia lalu Enter: **Jumlah terima** mengikuti otomatis. Bila yang benar-benar diterima berbeda, tekan Tab, ubah Jumlah terima, dan tulis penyebabnya di **Keterangan** (wajib; server menolak bila kosong). Stok bertambah sesuai Jumlah terima. Kolom Jumlah nota boleh dikosongkan seperti sebelumnya.
2. Selisih (terima dikurangi nota) disimpan per baris, tercetak di kolom Keterangan BST (mis. "Nota 10 Box, diterima 9 Box (kurang 1 Box)") tanpa mengubah susunan kolom BST resmi, dan masuk ke laporan **Selisih penerimaan**. BST yang dibatalkan tidak dihitung.
3. **Lampiran nota** (PDF, JPG, PNG; maksimal 8 MB per berkas, 5 berkas sekali unggah, 10 per BST) bisa dilampirkan saat menerbitkan BST atau dari halaman BST. Jenis berkas diperiksa dari isinya, bukan namanya. BST yang dibatalkan tidak menerima atau melepas lampiran.
4. Batas unggah dibatasi juga oleh PHP. Pastikan di `php.ini` (Laragon: menu PHP > php.ini) `upload_max_filesize` minimal `8M` dan `post_max_size` minimal `40M`; bila lebih kecil, unggahan ditolak PHP sebelum sampai ke SIMBA.
5. Lampiran adalah berkas di `storage/app/private/lampiran-nota`, bukan isi database. `simba:cadangkan` menyalinnya bertahap ke `SIMBA_CADANGAN_SALINAN`; tanpa folder salinan, salin folder itu sendiri bersama cadangan database.

## Kunci periode (opsional)

Mati secara bawaan. Admin mengaktifkannya di **Pengaturan > Keamanan data**. Setelah aktif, rekonsiliasi dari UC yang **selesai** dan **bersih** (tanpa selisih, satuan beda, hanya di SAKTI, hanya di SIMBA, maupun baris UC galat) menjadi batas kunci: BST, nota, penyesuaian, dan pembatalan bertanggal sampai tanggal acuannya ditolak, dan kolom tanggal formulir tidak bisa memilih tanggal terkunci. Rekonsiliasi dari saldo yang diketik sebagian barang **tidak** mengunci. Saldo awal barang baru dikecualikan. Pembatalan dokumen lama tetap boleh karena mutasi lawannya bertanggal hari ini; bila acuan jatuh hari ini, pembatalan hari ini ikut ditolak sampai besok. Rekonsiliasi yang sudah selesai tidak dapat dihapus, jadi satu-satunya cara membuka kunci adalah mematikan opsinya di Pengaturan.

## Penyerahan rekap ke Operator SAKTI (opsional)

Di halaman laporan **Rekap pengambilan**, bagian paling bawah memuat tombol **Tandai sudah diserahkan ke Operator SAKTI** untuk rentang yang sedang dilihat, dengan catatan opsional, dan riwayat 10 penandaan terakhir. Yang boleh menandai dan membatalkan: Admin, Pengurus Barang, dan Operator SAKTI (yang lain hanya melihat riwayat). Sebuah nota dianggap sudah diserahkan bila ada penandaan berlaku yang rentangnya memuat tanggal nota **dan** dibuat tidak lebih awal dari waktu nota diinput. Nota yang diinput sesudah rentangnya diserahkan disebut **susulan**: tampil sebagai peringatan di rekap dan sebagai kartu di dashboard; menandai ulang rentang yang sama menyerahkan susulannya (rentang boleh tumpang tindih). Salah tandai dibatalkan dengan alasan; barisnya tidak dihapus dan tercatat di jejak audit.

## Keamanan dasar

Semua halaman membawa `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN` (dan `frame-ancestors 'self'`), `Referrer-Policy: same-origin`, serta `Permissions-Policy` yang mematikan kamera, mikrofon, dan lokasi; `Strict-Transport-Security` dikirim hanya bila diakses lewat HTTPS. CSP penuh sengaja tidak dipasang karena tampilan memakai skrip dan gaya sebaris. Untuk komputer server yang dipakai sungguhan, di `.env`: `APP_ENV=production`, `APP_DEBUG=false`, dan `SESSION_SECURE_COOKIE=true` bila diakses lewat HTTPS.

## Rekonsiliasi dengan UC

1. Cetak **Bahan Opname (UC)** terbaru dari SAKTI. Menu **Rekonsiliasi** → unggah berkas → **Bandingkan** (tanggal acuan otomatis dari tanggal cetak UC; stok SIMBA dihitung sampai tanggal itu).
2. Hasilnya dipilah: **Selisih** (SIMBA dikurangi SAKTI), **Satuan beda**, **Hanya di SAKTI**, **Hanya di SIMBA**, **Cocok**. Barang bersaldo nol di kedua sisi tidak ditampilkan.
3. Telusuri lewat **Kartu**; bila yang benar angka SAKTI atau hasil hitung fisik, klik **Sesuaikan** (formulir penyesuaian terisi dulu, tidak otomatis diterapkan).
4. Isi catatan per baris lalu **Simpan catatan**; **Selesaikan** untuk mengunci, lalu unduh Excel atau PDF.
5. Tanpa berkas UC: kartu **Atau ketik saldo SAKTI sendiri**. Satu barang per baris, `nama atau kode ; saldo ; satuan` (satuan boleh kosong; pemisah titik koma, garis tegak, atau Tab dari Excel). Bila daftar hanya sebagian barang, yang tidak diketik **tidak** dilaporkan "Hanya di SIMBA"; centang "Daftar ini lengkap" bila memang semua barang diketik. Satu baris bermasalah membatalkan seluruh masukan dan pesannya menyebut nomor barisnya.
6. UC boleh berupa `.csv`: baris judul harus memuat Kode Barang, Nama Barang, Satuan, Saldo; pemisah koma, titik koma, atau Tab; kolom Kode Barang harus berformat **Teks** (Excel yang menyimpannya sebagai Angka mengubah kode menjadi 1,01E+15; baris seperti itu ditandai galat, tidak dilewati diam-diam).

Aturan pencocokan: kode barang SAKTI; barang SIMBA berkode sementara (`TMP-`) dicocokkan lewat nama; bila SAKTI memakai satuan pembelian yang terdaftar (mis. SAKTI 6 Lusin, SIMBA 72 Buah dengan Lusin = 12) angkanya dikonversi dulu, bila tidak ada konversinya baris ditandai **Satuan beda** dan tidak dihitung selisihnya.

## Laporan

Menu **Laporan** → pilih jenis dan rentang tanggal (atau **Periode cepat**) → **Lihat**, **Excel**, atau **PDF**. Kartu persediaan dibuka dari halaman Kartu setiap barang, dan Daftar BST dari halaman Barang Masuk; keduanya punya tombol Excel dan PDF/Cetak. Ketiganya memakai data yang sama persis. Rekap pengambilan hanya menghitung nota berstatus terbit (nota batal tidak ikut) dan dalam satuan terkecil. Pada Mutasi periode, kolom Masuk memuat juga saldo awal yang dicatat dalam periode itu dan Penyesuaian memuat pembatalan, sehingga: saldo awal + masuk − keluar + penyesuaian = saldo akhir.

## Cadangan database

1. Menu **Cadangan** (admin): **Buat cadangan sekarang**, **Uji pemulihan cadangan terbaru**, dan unduh berkas `.sql.gz`.
2. Jadwal harian lewat **Windows Task Scheduler**: program `php.exe`, argumen `artisan simba:cadangkan`, mulai di folder proyek (petunjuk lengkap ada di halaman Cadangan).
3. Tambahkan di `.env` bila perlu:
   ```
   SIMBA_CADANGAN_SALINAN=E:\CadanganSIMBA        # perangkat kedua (flashdisk/NAS), sangat disarankan
   SIMBA_MYSQLDUMP=C:\laragon\bin\mysql\mysql-8.x\bin\mysqldump.exe
   SIMBA_MYSQL=C:\laragon\bin\mysql\mysql-8.x\bin\mysql.exe
   SIMBA_CADANGAN_HARI=30                         # cadangan lebih tua dihapus, 3 terbaru selalu disisakan
   ```
4. Uji pemulihan memulihkan cadangan ke database sementara bernama `<database>_uji_pulih`, memeriksa jumlah data dan kecocokan stok dengan buku mutasi, lalu menghapusnya. Database asli tidak disentuh. Akun database harus boleh membuat dan menghapus database. Lakukan minimal sebulan sekali; perintahnya `php artisan simba:uji-pemulihan`.

## Keputusan yang saya ambil

| Hal | Keputusan | Mengubahnya |
| --- | --- | --- |
| Kolom "Jumlah" di BST | Nilai rupiah = Qty × harga satuan | — |
| Nama hari di BST | Dihitung dari tanggal (contoh BST menulis "Senin" untuk 12 November 2026, padahal Kamis) | — |
| Nomor BST | Otomatis `BAST/B-{n}/7309/KA.040/{tahun}`, bisa ditimpa manual | Pengaturan |
| Kalimat baku BST | Disalin persis dari foto | `config/simba.php` → `bst_teks` |
| Selisih rekonsiliasi | SIMBA dikurangi SAKTI | — |
| Selisih nota vs fisik | Diterima dikurangi nota; negatif = kurang kirim | — |
| Selisih di BST resmi | Kalimat di kolom Keterangan; kolom BST kantor tidak ditambah | Perlu keputusan bila PRD ingin BST berbentuk lain |
| Opsi "ingat saya" di login | Dihapus: PRD mensyaratkan sesi habis saat tidak aktif, dan cookie ingat-saya masuk kembali otomatis | — |
| Pembatasan login | 5 percobaan gagal per (username, IP) dalam 15 menit mengunci kombinasi itu; yang berhasil mengosongkan hitungan; akun lain dari IP yang sama tidak terkunci | `AuthController::MAKS_GAGAL`, `REDAM_DETIK` |
| Ketepatan pencatatan | Tepat = tanggal input sama dengan tanggal kejadian (WITA); dokumen dibatalkan tidak dihitung; target 95% | `config/simba.php` → `target_tepat_persen` |
| Nama mirip | Hanya peringatan; sama bila huruf dan angkanya sama (spasi/tanda baca diabaikan); salah ketik bila kemiripan huruf minimal 90% pada nama minimal 10 karakter; varian yang hanya beda angka diabaikan | `App\Support\NamaMirip` |
| Kunci periode | Opsional, mati bawaan; hanya rekonsiliasi UC (lengkap) yang selesai dan bersih | Pengaturan |
| Waktu habis sesi | Pengaturan Admin, 5 sampai 1440 menit; kosong atau tidak valid = SESSION_LIFETIME (.env). Middleware `AturSesi` dipasang paling awal pada grup web lewat kernel HTTP karena harus mendahului StartSession | Pengaturan |
| Penyerahan rekap | Nota "diserahkan" bila ada penandaan berlaku yang rentangnya memuat tanggalnya dan waktunya tidak lebih awal dari waktu nota diinput; susulan = diinput sesudahnya; rentang boleh tumpang tindih | — |
| Penyesuaian | Selalu beralasan, tercatat sebagai mutasi; riwayat tidak dihapus | — |

## Status pengujian (jujur)

Kode ini sudah dijalankan di atas Laravel 13.45 sungguhan (PHP 8.3.6) dengan `php artisan migrate --seed` dan `php artisan test`.

| Mesin | Hasil |
| --- | --- |
| MySQL 8.0.46 | 240 tes lulus (2.169 pernyataan); migrasi tanpa peringatan; trigger dan CHECK aktif |
| MariaDB 10.11 | 240 tes lulus (2.169 pernyataan) |
| SQLite di memori | 240 tes, 7 dilewati (tes pengaman database khusus MySQL/MariaDB) |
| JavaScript (jsdom) | 12 skenario layar Barang Masuk dan 4 skenario peringatan tanggal mundur: `npm install --no-save jsdom` lalu `node tests/js/masuk.test.cjs` dan `node tests/js/tanggal-mundur.test.cjs` |

Diuji tambahan di MySQL 8:

- Setiap rute GET dibuka oleh keenam peran (486 pemeriksaan): yang berhak mendapat 200, yang tidak berhak 403, tanpa galat 500.
- Pengaman database diserang langsung: UPDATE/DELETE pada `mutasi_stok` dan `jejak_audit`, stok negatif, nama aktif kembar, saldo awal ganda, pembatalan ganda, nomor dokumen kembar; semuanya ditolak.
- Skala 2.370 barang (data sintetis): impor di bawah 1 detik, pencarian beberapa milidetik, PDF di bawah 0,4 detik.
- Konkurensi: 8 permintaan serentak untuk 1 unit terakhir menghasilkan 1 berhasil dan 7 ditolak; 12 nota serentak bernomor 0001 sampai 0012 tanpa kembar atau lubang.
- Cadangan dan uji pemulihan dengan `mysqldump` dan `mysql` versi 8, termasuk penyalinan lampiran bertahap ke folder salinan: lulus.
- Lampiran: berkas PHP/HTML yang menyamar jadi PDF/JPG, `.exe`, GIF, dan berkas di atas batas ukuran ditolak sebelum BST terbit; nama berkas berbahaya dibersihkan; alamat `/storage/...` ditolak.

**Belum terbukti:** tampilan di peramban sungguhan dan cetak ke printer, lingkungan Windows/Laragon (diuji di Linux), berkas UC asli lewat Laravel (parser sudah diuji dengan berkas asli; lewat Laravel dipakai data sintetis), dan lembar UAT di `SIMBA-LANJUTAN.md` secara manual.
