<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use PDO;
use PDOException;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    private static bool $databaseSiap = false;

    /**
     * RefreshDatabase menghapus seluruh tabel. Penjaga ini memastikan tes TIDAK PERNAH berjalan di database
     * kerja: nama database harus memuat "_test" (atau SQLite di memori), dan database uji MySQL dibuat otomatis.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        if (! self::$databaseSiap) {
            $this->siapkanDatabaseUji((array) $app['config']->get('database.connections.' . $app['config']->get('database.default')));
            self::$databaseSiap = true;
        }

        return $app;
    }

    /** @param array<string, mixed> $db */
    private function siapkanDatabaseUji(array $db): void
    {
        $driver = (string) ($db['driver'] ?? '');
        $nama = (string) ($db['database'] ?? '');

        if ($driver === 'sqlite') {
            if ($nama !== ':memory:' && ! str_contains($nama, 'test')) {
                throw new RuntimeException("Tes menolak berjalan pada berkas SQLite '{$nama}': RefreshDatabase akan menghapus seluruh tabelnya.");
            }

            return;
        }

        if (! str_contains($nama, '_test')) {
            throw new RuntimeException(
                "Tes menolak berjalan pada database '{$nama}': RefreshDatabase akan menghapus seluruh tabelnya. "
                . 'Pakai database khusus tes yang namanya memuat "_test" (phpunit.xml memakai simba_test).'
            );
        }
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }
        if (preg_match('/^[A-Za-z0-9_]+$/', $nama) !== 1) {
            throw new RuntimeException("Nama database uji tidak valid: {$nama}");
        }

        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'] ?? '127.0.0.1', (int) ($db['port'] ?? 3306)),
                (string) ($db['username'] ?? 'root'),
                (string) ($db['password'] ?? ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$nama}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (PDOException $e) {
            throw new RuntimeException(
                "Tidak bisa menyiapkan database uji '{$nama}': {$e->getMessage()}. "
                . "Pastikan MySQL menyala (Laragon: Start All), lalu buat manual bila perlu: mysql -u root -e \"CREATE DATABASE {$nama} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci\""
            );
        }
    }
}
