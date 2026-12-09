<?php
declare(strict_types=1);

/**
 * Konfigurasi koneksi database MySQL untuk Laragon / XAMPP.
 * Dapat ditimpa melalui environment variable atau file config/database.local.php.
 */
$config = [
    'host'    => getenv('DB_HOST') ?: '127.0.0.1',
    'port'    => (int) (getenv('DB_PORT') ?: 3306),
    'dbname'  => getenv('DB_NAME') ?: 'seblak_teh_dewi',
    'user'    => getenv('DB_USER') ?: 'root',
    'pass'    => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    'charset' => 'utf8mb4',
];

$localOverride = __DIR__ . '/database.local.php';
if (is_file($localOverride)) {
    $custom = require $localOverride;
    if (is_array($custom)) {
        $config = array_merge($config, $custom);
    }
}

return $config;
