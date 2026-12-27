<?php

return [
    'nama' => 'SIMBA',
    'nama_lengkap' => 'Sistem Informasi Mutasi Barang',
    'instansi' => 'BPS Kabupaten Pangkajene dan Kepulauan',

    // WITA. Dipasang di AppServiceProvider supaya tanggal transaksi tidak mundur sehari di pagi hari.
    'zona_waktu' => 'Asia/Makassar',

    // Jumlah baris pada formulir Nota Pengambilan Barang (sama dengan formulir kertas).
    'maks_baris_nota' => 15,

    // Batas baris satu BST dan jumlah satuan pembelian tambahan per barang (selain satuan terkecil).
    'maks_baris_bst' => 30,
    'maks_satuan_tambahan' => 2,

    // Target metrik PRD: persentase dokumen yang dicatat pada hari kejadian.
    'target_tepat_persen' => 95,

    // Lampiran nota pada BST (FR-37). Berkas disimpan di storage/app/private (di luar folder web) dan hanya bisa
    // dibuka lewat aplikasi oleh pengguna yang sudah masuk. php.ini perlu upload_max_filesize >= maks_kb
    // dan post_max_size >= maks_berkas x maks_kb.
    'lampiran' => [
        'disk' => 'local',
        'folder' => 'lampiran-nota',
        'maks_kb' => 8192,
        'maks_berkas' => 5,           // per sekali unggah
        'maks_total' => 10,           // per BST
        'mime' => ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'],
    ],

    // Teks baku Berita Acara Serah Terima, disalin dari contoh BST kantor. Ubah di sini bila kalimatnya direvisi.
    // **teks** dicetak tebal. Penanda {hari} {tanggal_kata} {bulan} {tahun_kata} diisi otomatis dari tanggal BST.
    'bst_teks' => [
        'judul' => 'BERITA ACARA SERAH TERIMA',
        'pembuka' => 'Pada hari ini, {hari} tanggal {tanggal_kata} bulan {bulan} {tahun_kata}. kami yang bertanda tangan di bawah ini :',
        'sebutan1' => 'Untuk selanjutnya disebut sebagai “**PIHAK PERTAMA**” (I)',
        'sebutan2' => 'Untuk selanjutnya disebut sebagai “**PIHAK KEDUA**” (II)',
        'penyerahan' => '**PIHAK PERTAMA** menyerahkan barang kepada **PIHAK KEDUA**, dan **PIHAK KEDUA** menyatakan telah menerima barang dari **PIHAK PERTAMA** berupa :',
        'penutup' => 'Demikian Berita Acara Serah Terima Barang ini dibuat dan ditandatangani oleh kedua belah pihak pada hari dan tanggal tersebut pada awal surat ini, untuk dapat dipergunakan sebagaimana mestinya. Adapun barang-barang tersebut dalam keadaan baik dan cukup, sejak penandatanganan berita acara ini.',
        'ttd1' => 'Pihak Pertama',
        'ttd2' => 'Pihak Kedua',
        'ttd2_sub' => 'Penerima Barang',
    ],

    // Pencadangan database (FR NFR: cadangan harian dan uji pemulihan berkala). Semua boleh dibiarkan bawaan.
    'cadangan' => [
        'folder' => env('SIMBA_CADANGAN_FOLDER'),            // bawaan: storage/app/cadangan
        'salinan' => env('SIMBA_CADANGAN_SALINAN'),          // folder kedua di perangkat lain (flashdisk/NAS), mis. E:\CadanganSIMBA
        'mysqldump' => env('SIMBA_MYSQLDUMP', 'mysqldump'),  // di Laragon: C:\laragon\bin\mysql\mysql-8.x\bin\mysqldump.exe
        'mysql' => env('SIMBA_MYSQL', 'mysql'),
        'simpan_hari' => (int) env('SIMBA_CADANGAN_HARI', 30),
        'opsi_dump' => [],                                   // mis. ['--no-tablespaces'] bila akun database bukan root (MySQL 8)
    ],
];
