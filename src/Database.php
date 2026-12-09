<?php
declare(strict_types=1);

/**
 * Manajemen koneksi PDO MySQL dengan auto-inisialisasi skema dan seed data.
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static bool $initialized = false;

    /**
     * Mengembalikan instance PDO aktif. Membuat database & tabel otomatis bila belum ada.
     */
    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $cfg = require __DIR__ . '/../config/database.php';
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'],
            $cfg['port'],
            $cfg['dbname'],
            $cfg['charset']
        );

        try {
            $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
        } catch (PDOException $e) {
            // Jika database belum dibuat (SQLSTATE 1049), buat otomatis dari schema.sql
            if (str_contains($e->getMessage(), '1049') || str_contains($e->getMessage(), 'Unknown database')) {
                $rootDsn = sprintf('mysql:host=%s;port=%d;charset=%s', $cfg['host'], $cfg['port'], $cfg['charset']);
                $rootPdo = new PDO($rootDsn, $cfg['user'], $cfg['pass'], $options);
                $dbName = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $cfg['dbname']);
                $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
            } else {
                throw $e;
            }
        }

        self::$pdo = $pdo;
        self::ensureSchema($pdo, (string) $cfg['dbname']);

        return self::$pdo;
    }

    /**
     * Mengizinkan injeksi PDO khusus untuk pengujian otomatis.
     */
    public static function setTestPdo(?PDO $pdo): void
    {
        self::$pdo = $pdo;
        self::$initialized = $pdo !== null;
    }

    /**
     * Memastikan tabel dan data awal sudah terpasang di database target.
     */
    public static function ensureSchema(PDO $pdo, string $dbName = 'seblak_teh_dewi'): void
    {
        if (self::$initialized) {
            return;
        }

        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver !== 'mysql') {
            self::$initialized = true;
            return;
        }

        $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
        if ($stmt && $stmt->fetchColumn() !== false) {
            $colStmt = $pdo->query("SHOW COLUMNS FROM `orders` LIKE 'payment_proof_path'");
            if ($colStmt && $colStmt->fetchColumn() === false) {
                $pdo->exec('ALTER TABLE `orders` ADD COLUMN `payment_proof_path` VARCHAR(255) NULL DEFAULT NULL AFTER `payment_status`');
            }
            $pwCol = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'password_hash'");
            if ($pwCol && $pwCol->fetchColumn() !== false) {
                $pdo->exec('ALTER TABLE `users` CHANGE COLUMN `password_hash` `password` VARCHAR(255) NOT NULL');
                $pdo->exec("UPDATE `users` SET `password` = '1234' WHERE `password` = '\$2y\$10\$gx58nWkvL6YQ8FR5a8CNauNwXWUbDnDL5qd.lLw07B/af9EEL90U.'");
            }
            $pdo->exec("UPDATE `settings` SET `setting_value` = 'Seblak Teh Dewi' WHERE `setting_key` = 'store_name' AND `setting_value` = 'Warung Seblak Mimi'");
            $pdo->exec("UPDATE `settings` SET `setting_value` = 'Jalan Raya Cibeuti' WHERE `setting_key` = 'store_address' AND `setting_value` = 'Jl. Melati No. 12'");
            self::$initialized = true;
            return;
        }

        $schemaFile = __DIR__ . '/../database/schema.sql';
        if (!is_file($schemaFile)) {
            throw new RuntimeException('File schema.sql tidak ditemukan.');
        }

        $sql = file_get_contents($schemaFile);
        if ($sql === false) {
            throw new RuntimeException('Gagal membaca schema.sql.');
        }

        // Sesuaikan nama database jika user menggunakan nama custom
        $safeDb = preg_replace('/[^a-zA-Z0-9_]/', '', $dbName);
        if ($safeDb !== '' && $safeDb !== 'seblak_teh_dewi') {
            $sql = str_replace('`seblak_teh_dewi`', "`{$safeDb}`", $sql);
        }

        foreach (self::splitSqlStatements($sql) as $statement) {
            $pdo->exec($statement);
        }

        self::$initialized = true;
    }

    /**
     * Memecah isi file SQL menjadi statement individual secara aman terhadap tanda kutip.
     *
     * @return string[]
     */
    public static function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $inSingle = false;
        $inDouble = false;
        $len = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $prev = $i > 0 ? $sql[$i - 1] : '';

            // Lewati komentar satu baris (-- ...) di luar string
            if (!$inSingle && !$inDouble && $ch === '-' && ($i + 1 < $len) && $sql[$i + 1] === '-') {
                $nl = strpos($sql, "\n", $i);
                if ($nl === false) {
                    break;
                }
                $i = $nl;
                continue;
            }

            if ($ch === "'" && !$inDouble && $prev !== '\\') {
                $inSingle = !$inSingle;
            } elseif ($ch === '"' && !$inSingle && $prev !== '\\') {
                $inDouble = !$inDouble;
            } elseif ($ch === ';' && !$inSingle && !$inDouble) {
                $trimmed = trim($current);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $current = '';
                continue;
            }

            $current .= $ch;
        }

        $trimmed = trim($current);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }

        return $statements;
    }
}
