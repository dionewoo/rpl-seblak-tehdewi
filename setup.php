<?php
declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

$cfg = require __DIR__ . '/config/database.php';
$checks = [];
$checks[] = ['label' => 'Versi PHP', 'ok' => PHP_VERSION_ID >= 80100, 'detail' => PHP_VERSION];
$checks[] = ['label' => 'Ekstensi PDO MySQL', 'ok' => extension_loaded('pdo_mysql'), 'detail' => extension_loaded('pdo_mysql') ? 'Aktif' : 'Tidak aktif'];
$checks[] = ['label' => 'Ekstensi Fileinfo (Upload)', 'ok' => extension_loaded('fileinfo'), 'detail' => extension_loaded('fileinfo') ? 'Aktif' : 'Tidak aktif'];
$checks[] = ['label' => 'Folder assets/uploads writable', 'ok' => is_writable(__DIR__ . '/assets/uploads'), 'detail' => __DIR__ . '/assets/uploads'];

$dbOk = false;
$tables = [];
$dbMsg = '';
try {
    $pdo = Database::pdo();
    $dbOk = true;
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $dbMsg = 'Terhubung ke database `' . $cfg['dbname'] . '` di ' . $cfg['host'] . ':' . $cfg['port'];
} catch (Throwable $e) {
    $dbMsg = $e->getMessage();
}
$checks[] = ['label' => 'Koneksi & Skema MySQL', 'ok' => $dbOk, 'detail' => $dbMsg];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Diagnostik Setup - Seblak Teh Dewi</title>
  <link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@600;700&family=Nunito:wght@500;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
  <div id="app">
    <div class="hero">
      <span class="fl">🛠️</span>
      <h1>Diagnostik Setup</h1>
      <p>Pemeriksaan lingkungan PHP 8 + MySQL Laragon/XAMPP</p>
    </div>

    <?php foreach ($checks as $c): ?>
      <div class="card row sp">
        <div>
          <b class="b"><?= htmlspecialchars($c['label'], ENT_QUOTES, 'UTF-8') ?></b>
          <div style="font-size:13px;color:var(--soft);word-break:break-word"><?= htmlspecialchars($c['detail'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <span class="chip <?= $c['ok'] ? 'ok' : 'no' ?>"><?= $c['ok'] ? 'OK' : 'Cek' ?></span>
      </div>
    <?php endforeach; ?>

    <?php if ($dbOk): ?>
      <div class="card">
        <b class="b">Tabel Database Terpasang (<?= count($tables) ?>)</b>
        <div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:6px">
          <?php foreach ($tables as $t): ?>
            <span class="chip"><?= htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8') ?></span>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <a class="btn w" href="index.php" style="display:block;text-align:center;text-decoration:none">Buka Aplikasi Seblak Teh Dewi</a>
  </div>
</body>
</html>
