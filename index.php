<?php
declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

$portalMode = $portalMode ?? 'customer';
$dbReady = true;
$dbError = '';
$bootstrapData = [
    'portal'     => $portalMode,
    'user'       => null,
    'csrf_token' => '',
    'settings'   => [
        'store_name'          => 'Seblak Teh Dewi',
        'store_tagline'       => 'Pesan mandiri, jam pasti, dapur tertata 🌸',
        'store_address'       => 'Jalan Raya Cibeuti',
        'open_time'           => '10:00',
        'close_time'          => '21:00',
        'max_orders_per_slot' => 3,
        'qris_image_path'     => '',
        'qris_note'           => '',
    ],
];

try {
    $pdo = Database::pdo();
    $loadedSettings = Helpers::getSettings($pdo);
    Helpers::applyTimezone($loadedSettings);
    Auth::startSession();
    Auth::customerToken();
    $bootstrapData = [
        'portal'     => $portalMode,
        'user'       => Auth::currentUser(),
        'csrf_token' => Auth::csrfToken(),
        'settings'   => $loadedSettings,
    ];
} catch (Throwable $e) {
    $dbReady = false;
    $dbError = $e->getMessage();
}

$storeName = htmlspecialchars((string) ($bootstrapData['settings']['store_name'] ?? 'Seblak Teh Dewi'), ENT_QUOTES, 'UTF-8');
$pageTitle = $portalMode === 'customer' ? $storeName : 'Portal Staff - ' . $storeName;
$cssVer = @filemtime(__DIR__ . '/assets/css/app.css') ?: time();
$apiVer = @filemtime(__DIR__ . '/assets/js/api.js') ?: time();
$appVer = @filemtime(__DIR__ . '/assets/js/app.js') ?: time();

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= $pageTitle ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@500;700;800&family=Nunito:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css?v=<?= $cssVer ?>">
</head>
<body>
  <div id="app">
    <?php if (!$dbReady): ?>
      <div class="hero">
        <span class="fl">🍜</span>
        <h1><?= $storeName ?></h1>
        <p>Sistem Pemesanan & Operasional Warung</p>
      </div>
      <div class="card" style="margin-top:16px">
        <h2>Database MySQL Belum Terhubung 🔌</h2>
        <p style="color:var(--soft);font-size:14px;line-height:1.5">
          Aplikasi tidak dapat terhubung ke server MySQL. Pastikan layanan <b>MySQL</b> di Laragon atau XAMPP sudah dijalankan, lalu muat ulang halaman ini.
        </p>
        <div class="err" style="word-break:break-word">Detail: <?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
        <div class="row" style="margin-top:14px;flex-wrap:wrap">
          <a class="btn" href="<?= $portalMode === 'customer' ? 'index.php' : 'staff.php' ?>">Muat Ulang</a>
          <a class="btn s" href="setup.php">Cek Diagnostik Setup</a>
        </div>
      </div>
    <?php else: ?>
      <div class="empty"><span>🍜</span>Memuat <?= $storeName ?>...</div>
    <?php endif; ?>
  </div>

  <?php if ($dbReady): ?>
  <script>
    window.__MIMI_BOOT__ = <?= json_encode($bootstrapData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  </script>
  <script src="assets/js/api.js?v=<?= $apiVer ?>"></script>
  <script src="assets/js/app.js?v=<?= $appVer ?>"></script>
  <?php endif; ?>
</body>
</html>
