<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use FilesystemIterator;
use Illuminate\Support\Facades\Storage;
use PDO;
use PDOException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

/**
 * Pencadangan dan uji pemulihan database MySQL/MariaDB tanpa shell: memanggil mysqldump dan mysql lewat
 * proc_open (bentuk larik, aman untuk jalur ber-spasi di Windows). Kata sandi dikirim lewat berkas opsi
 * sementara, bukan di baris perintah.
 */
final class Pencadangan
{
    public const POLA_BERKAS = '/^simba-(\d{8})-(\d{6})\.sql\.gz$/';

    private const OPSI_DASAR = ['--single-transaction', '--triggers', '--routines', '--default-character-set=utf8mb4'];

    /** Cadangan terbaru yang selalu disimpan walaupun sudah lewat batas hari (jaga-jaga bila server lama mati). */
    private const MIN_DISIMPAN = 3;

    /**
     * @param  array{host: string, port: int, database: string, username: string, password: string}  $db
     * @param  string[]  $opsiDump
     */
    public function __construct(
        private readonly array $db,
        private readonly string $folder,
        private readonly ?string $folderSalinan = null,
        private readonly string $mysqldump = 'mysqldump',
        private readonly string $mysql = 'mysql',
        private readonly int $simpanHari = 30,
        private readonly array $opsiDump = [],
        private readonly ?string $folderLampiran = null,
    ) {
    }

    /** Dibangun dari konfigurasi Laravel (config/database.php dan config/simba.php). */
    public static function dariKonfigurasi(): self
    {
        $db = (array) config('database.connections.' . config('database.default'));
        if (! in_array($db['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Pencadangan hanya mendukung MySQL/MariaDB (koneksi bawaan sekarang: ' . ($db['driver'] ?? '?') . ').');
        }

        return new self(
            [
                'host' => (string) ($db['host'] ?? '127.0.0.1'),
                'port' => (int) ($db['port'] ?? 3306),
                'database' => (string) $db['database'],
                'username' => (string) ($db['username'] ?? 'root'),
                'password' => (string) ($db['password'] ?? ''),
            ],
            (string) (config('simba.cadangan.folder') ?: storage_path('app/cadangan')),
            config('simba.cadangan.salinan') ?: null,
            (string) config('simba.cadangan.mysqldump', 'mysqldump'),
            (string) config('simba.cadangan.mysql', 'mysql'),
            (int) config('simba.cadangan.simpan_hari', 30),
            (array) config('simba.cadangan.opsi_dump', []),
            self::folderLampiranDariKonfigurasi(),
        );
    }

    /** Lokasi fisik folder lampiran nota (FR-37), atau null bila disk lampiran tidak berbasis folder lokal. */
    private static function folderLampiranDariKonfigurasi(): ?string
    {
        try {
            $disk = Storage::disk((string) config('simba.lampiran.disk', 'local'));

            return $disk->path(trim((string) config('simba.lampiran.folder', 'lampiran-nota'), '/'));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Salin lampiran nota ke folder salinan kedua secara bertahap: yang sudah ada dengan ukuran sama dilewati. Nama berkas
     * lampiran dibuat sistem dan isinya tidak pernah diubah, jadi cukup menyalin yang baru. Lampiran yang dihapus dari
     * SIMBA sengaja dibiarkan di salinan. Hasilnya jumlah berkas yang baru disalin.
     */
    public static function salinLampiran(string $sumber, string $tujuanInduk): int
    {
        if (! is_dir($sumber)) {
            return 0;
        }
        $tujuan = rtrim($tujuanInduk, '/\\') . DIRECTORY_SEPARATOR . 'lampiran-nota';
        $dasar = rtrim($sumber, '/\\');
        $disalin = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dasar, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $berkas) {
            if (! $berkas->isFile()) {
                continue;
            }
            $relatif = substr($berkas->getPathname(), strlen($dasar) + 1);
            $tujuanBerkas = $tujuan . DIRECTORY_SEPARATOR . $relatif;
            if (is_file($tujuanBerkas) && filesize($tujuanBerkas) === $berkas->getSize()) {
                continue;
            }
            $folder = dirname($tujuanBerkas);
            if (! is_dir($folder) && ! @mkdir($folder, 0775, true) && ! is_dir($folder)) {
                throw new RuntimeException('Tidak bisa membuat folder salinan lampiran: ' . $folder);
            }
            if (! @copy($berkas->getPathname(), $tujuanBerkas)) {
                throw new RuntimeException("Salinan lampiran gagal: {$relatif}. Periksa folder salinan atau perangkatnya.");
            }
            $disalin++;
        }

        return $disalin;
    }

    public function folder(): string
    {
        return $this->folder;
    }

    /**
     * Buat cadangan: dump, periksa kelengkapan, kompres, salin ke folder kedua, lalu rapikan yang lama.
     *
     * @return array{berkas: string, ukuran: int, salinan: ?string, dihapus: string[], lampiran_disalin: ?int}
     */
    public function buat(?DateTimeInterface $waktu = null): array
    {
        $waktu ??= new DateTimeImmutable();
        $this->siapkanFolder($this->folder);

        $dasar = 'simba-' . $waktu->format('Ymd-His');
        $sql = $this->folder . DIRECTORY_SEPARATOR . $dasar . '.sql';
        $gz = $sql . '.gz';

        $opsi = $this->tulisOpsiKlien();
        try {
            $hasil = $this->jalankan(array_merge(
                [$this->mysqldump, '--defaults-extra-file=' . $opsi],
                self::OPSI_DASAR,
                $this->opsiDump,
                ['--result-file=' . $sql, $this->db['database']],
            ));
        } finally {
            @unlink($opsi);
        }
        if ($hasil['kode'] !== 0) {
            @unlink($sql);
            throw new RuntimeException('mysqldump gagal (kode ' . $hasil['kode'] . '): ' . $this->pesan($hasil, $this->mysqldump, 'SIMBA_MYSQLDUMP'));
        }
        if (! $this->selesaiDenganBenar($sql)) {
            @unlink($sql);
            throw new RuntimeException('Berkas cadangan tidak lengkap: penutup "Dump completed" tidak ditemukan.');
        }
        $this->kompres($sql, $gz);
        @unlink($sql);

        $salinan = null;
        if ($this->folderSalinan !== null && $this->folderSalinan !== '') {
            $this->siapkanFolder($this->folderSalinan);
            $tujuan = rtrim($this->folderSalinan, '/\\') . DIRECTORY_SEPARATOR . basename($gz);
            if (! @copy($gz, $tujuan)) {
                throw new RuntimeException("Cadangan utama berhasil ({$gz}) tetapi salinan ke {$this->folderSalinan} gagal. Periksa folder atau perangkatnya.");
            }
            $salinan = $tujuan;
        }

        // Lampiran nota adalah berkas di disk, bukan isi database: tanpa ini, memulihkan cadangan database saja
        // meninggalkan catatan lampiran yang berkasnya hilang.
        $lampiranDisalin = null;
        if ($salinan !== null && $this->folderLampiran !== null) {
            $lampiranDisalin = self::salinLampiran($this->folderLampiran, (string) $this->folderSalinan);
        }

        $dihapus = $this->bersihkan($this->folder, $waktu);
        if ($salinan !== null) {
            $dihapus = array_merge($dihapus, $this->bersihkan((string) $this->folderSalinan, $waktu));
        }

        return ['berkas' => $gz, 'ukuran' => (int) filesize($gz), 'salinan' => $salinan, 'dihapus' => $dihapus, 'lampiran_disalin' => $lampiranDisalin];
    }

    /**
     * Uji pemulihan: pulihkan cadangan ke database sementara, periksa isinya (jumlah baris dan kecocokan
     * stok dengan buku mutasi), lalu hapus database sementara. Database asli tidak disentuh.
     *
     * @return array{tabel: array<string, int|null>, tidak_cocok: int, lulus: bool, berkas: string, database_uji: string}
     */
    public function ujiPemulihan(string $berkasGz): array
    {
        if (! is_file($berkasGz)) {
            throw new RuntimeException('Berkas cadangan tidak ditemukan: ' . $berkasGz);
        }
        $uji = $this->namaDatabaseUji();
        $opsi = $this->tulisOpsiKlien();
        $sql = (string) tempnam(sys_get_temp_dir(), 'simba');
        try {
            $this->dekompres($berkasGz, $sql);
            $this->perintahMysql($opsi, ['-e', "DROP DATABASE IF EXISTS `{$uji}`; CREATE DATABASE `{$uji}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"]);
            $this->perintahMysql($opsi, [$uji], $sql);
            $hasil = $this->periksaHasilPulih($uji);
        } finally {
            try {
                $this->perintahMysql($opsi, ['-e', "DROP DATABASE IF EXISTS `{$uji}`"]);
            } catch (Throwable) {
                // database sementara gagal dihapus: tidak menutupi hasil/galat utama
            }
            @unlink($opsi);
            @unlink($sql);
        }

        return $hasil + ['berkas' => basename($berkasGz), 'database_uji' => $uji];
    }

    /** Daftar cadangan di folder utama, terbaru lebih dulu. @return array<int, array{nama: string, ukuran: int, waktu: DateTimeImmutable}> */
    public function daftar(): array
    {
        $hasil = [];
        foreach (glob($this->folder . DIRECTORY_SEPARATOR . 'simba-*.sql.gz') ?: [] as $jalur) {
            $waktu = self::waktuDariNama(basename($jalur));
            if ($waktu !== null) {
                $hasil[] = ['nama' => basename($jalur), 'ukuran' => (int) filesize($jalur), 'waktu' => $waktu];
            }
        }
        usort($hasil, static fn (array $a, array $b) => strcmp($b['nama'], $a['nama']));

        return $hasil;
    }

    /** Hapus cadangan yang lebih tua dari batas hari, tetapi selalu sisakan MIN_DISIMPAN yang terbaru. @return string[] nama berkas yang dihapus */
    public function bersihkan(string $folder, ?DateTimeInterface $sekarang = null): array
    {
        $sekarang ??= new DateTimeImmutable();
        $berkas = [];
        foreach (glob(rtrim($folder, '/\\') . DIRECTORY_SEPARATOR . 'simba-*.sql.gz') ?: [] as $jalur) {
            if (self::waktuDariNama(basename($jalur)) !== null) {
                $berkas[] = $jalur;
            }
        }
        rsort($berkas, SORT_STRING); // nama berformat tanggal, jadi urutan nama = urutan waktu

        $dihapus = [];
        foreach (array_slice($berkas, self::MIN_DISIMPAN) as $jalur) {
            $umurHari = ($sekarang->getTimestamp() - self::waktuDariNama(basename($jalur))->getTimestamp()) / 86400;
            if ($umurHari > $this->simpanHari && @unlink($jalur)) {
                $dihapus[] = basename($jalur);
            }
        }

        return $dihapus;
    }

    public static function waktuDariNama(string $nama): ?DateTimeImmutable
    {
        if (! preg_match(self::POLA_BERKAS, $nama, $m)) {
            return null;
        }
        $waktu = DateTimeImmutable::createFromFormat('YmdHis', $m[1] . $m[2]);

        return $waktu === false ? null : $waktu;
    }

    /** Berkas opsi klien sementara (kata sandi tidak muncul di daftar proses). Pemanggil wajib menghapusnya. */
    public function tulisOpsiKlien(): string
    {
        $esc = static fn (string $v): string => '"' . addcslashes($v, "\\\"") . '"';
        $jalur = (string) tempnam(sys_get_temp_dir(), 'simba');
        @chmod($jalur, 0600);
        file_put_contents($jalur, "[client]\nhost=" . $esc($this->db['host']) . "\nport=" . (int) $this->db['port']
            . "\nuser=" . $esc($this->db['username']) . "\npassword=" . $esc($this->db['password']) . "\n");

        return $jalur;
    }

    /** @return array{kode: int, keluar: string, galat: string} */
    private function jalankan(array $perintah, ?string $stdin = null): array
    {
        $keluarBerkas = (string) tempnam(sys_get_temp_dir(), 'simba');
        $galatBerkas = (string) tempnam(sys_get_temp_dir(), 'simba');
        $spesifikasi = [
            0 => $stdin !== null ? ['file', $stdin, 'r'] : ['pipe', 'r'],
            1 => ['file', $keluarBerkas, 'w'],
            2 => ['file', $galatBerkas, 'w'],
        ];
        $pipa = [];
        $proses = @proc_open($perintah, $spesifikasi, $pipa, null, null, ['bypass_shell' => true]);
        if (! is_resource($proses)) {
            @unlink($keluarBerkas);
            @unlink($galatBerkas);
            throw new RuntimeException('Tidak bisa menjalankan program "' . $perintah[0] . '". Isi SIMBA_MYSQLDUMP / SIMBA_MYSQL di .env dengan jalur lengkapnya (di Laragon biasanya C:\\laragon\\bin\\mysql\\mysql-8.x\\bin\\mysqldump.exe).');
        }
        if (isset($pipa[0]) && is_resource($pipa[0])) {
            fclose($pipa[0]);
        }
        $kode = proc_close($proses);
        $hasil = ['kode' => $kode, 'keluar' => (string) file_get_contents($keluarBerkas), 'galat' => (string) file_get_contents($galatBerkas)];
        @unlink($keluarBerkas);
        @unlink($galatBerkas);

        return $hasil;
    }

    /** @param string[] $argumen */
    private function perintahMysql(string $opsi, array $argumen, ?string $stdin = null): void
    {
        $hasil = $this->jalankan(array_merge([$this->mysql, '--defaults-extra-file=' . $opsi, '--default-character-set=utf8mb4'], $argumen), $stdin);
        if ($hasil['kode'] !== 0) {
            throw new RuntimeException('mysql gagal (kode ' . $hasil['kode'] . '): ' . $this->pesan($hasil, $this->mysql, 'SIMBA_MYSQL'));
        }
    }

    /** @param array{kode: int, keluar: string, galat: string} $hasil */
    private function pesan(array $hasil, string $program, string $envKunci): string
    {
        $teks = trim($hasil['galat'] !== '' ? $hasil['galat'] : $hasil['keluar']);
        if ($hasil['kode'] === 127 || stripos($teks, 'No such file') !== false || stripos($teks, 'not found') !== false || stripos($teks, 'tidak ditemukan') !== false) {
            $teks .= " (Program \"{$program}\" tidak ditemukan: isi {$envKunci} di .env dengan jalur lengkapnya.)";
        }

        return $teks !== '' ? $teks : 'tanpa pesan galat';
    }

    private function siapkanFolder(string $folder): void
    {
        if (! is_dir($folder) && ! @mkdir($folder, 0775, true) && ! is_dir($folder)) {
            throw new RuntimeException('Tidak bisa membuat folder cadangan: ' . $folder);
        }
        if (! is_writable($folder)) {
            throw new RuntimeException('Folder cadangan tidak bisa ditulisi: ' . $folder);
        }
    }

    private function selesaiDenganBenar(string $sql): bool
    {
        $f = @fopen($sql, 'rb');
        if ($f === false) {
            return false;
        }
        fseek($f, 0, SEEK_END);
        $ukuran = ftell($f);
        fseek($f, max(0, $ukuran - 2048));
        $ekor = (string) fread($f, 2048);
        fclose($f);

        return str_contains($ekor, 'Dump completed');
    }

    private function kompres(string $sql, string $gz): void
    {
        $masuk = fopen($sql, 'rb');
        $keluar = gzopen($gz, 'wb6');
        if ($masuk === false || $keluar === false) {
            throw new RuntimeException('Gagal mengompres cadangan (ekstensi zlib aktif?).');
        }
        while (! feof($masuk)) {
            gzwrite($keluar, (string) fread($masuk, 1048576));
        }
        fclose($masuk);
        gzclose($keluar);
    }

    private function dekompres(string $gz, string $sql): void
    {
        $kepala = (string) @file_get_contents($gz, false, null, 0, 2);
        if ($kepala !== "\x1f\x8b") {
            throw new RuntimeException('Berkas cadangan rusak: bukan format gzip (' . basename($gz) . ').');
        }
        $masuk = @gzopen($gz, 'rb');
        $keluar = fopen($sql, 'wb');
        if ($masuk === false || $keluar === false) {
            throw new RuntimeException('Berkas cadangan tidak bisa dibuka atau bukan gzip: ' . basename($gz));
        }
        while (! gzeof($masuk)) {
            fwrite($keluar, (string) gzread($masuk, 1048576));
        }
        gzclose($masuk);
        fclose($keluar);
    }

    private function namaDatabaseUji(): string
    {
        return preg_replace('/[^A-Za-z0-9_]/', '_', $this->db['database']) . '_uji_pulih';
    }

    /** @return array{tabel: array<string, int|null>, tidak_cocok: int, lulus: bool} */
    private function periksaHasilPulih(string $uji): array
    {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $this->db['host'], $this->db['port'], $uji),
            $this->db['username'],
            $this->db['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        $tabel = [];
        foreach (['barang', 'mutasi_stok', 'barang_masuk', 'barang_keluar', 'rekonsiliasi', 'jejak_audit'] as $t) {
            try {
                $tabel[$t] = (int) $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
            } catch (PDOException) {
                $tabel[$t] = null;
            }
        }
        if ($tabel['barang'] === null || $tabel['mutasi_stok'] === null) {
            throw new RuntimeException('Hasil pemulihan tidak memuat tabel barang/mutasi_stok: cadangan tidak valid.');
        }

        $tidakCocok = (int) $pdo->query(
            'SELECT COUNT(*) FROM (SELECT b.id FROM barang b LEFT JOIN mutasi_stok m ON m.barang_id = b.id '
            . 'GROUP BY b.id, b.stok_saat_ini HAVING b.stok_saat_ini <> COALESCE(SUM(m.jumlah), 0)) x'
        )->fetchColumn();

        return ['tabel' => $tabel, 'tidak_cocok' => $tidakCocok, 'lulus' => $tidakCocok === 0];
    }
}
