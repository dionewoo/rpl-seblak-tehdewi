<?php
declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

$code = strtoupper(trim((string) ($_GET['code'] ?? '')));
$order = null;
$settings = ['store_name' => 'Seblak Teh Dewi'];
$error = '';

try {
    $pdo = Database::pdo();
    $settings = Helpers::getSettings($pdo);
    Helpers::applyTimezone($settings);
    if ($code !== '') {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_code = ? LIMIT 1');
        $stmt->execute([$code]);
        $row = $stmt->fetch();
        if ($row) {
            $hydrated = Helpers::hydrateOrders($pdo, [$row]);
            $order = $hydrated[0];
        } else {
            $error = "Pesanan dengan kode {$code} tidak ditemukan.";
        }
    } else {
        $error = 'Kode pesanan belum diberikan.';
    }
} catch (Throwable $e) {
    $error = 'Gagal memuat struk: ' . $e->getMessage();
}

function rp(int $n): string {
    return 'Rp' . number_format($n, 0, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Struk <?= htmlspecialchars($code ?: 'Pesanan', ENT_QUOTES, 'UTF-8') ?> - <?= htmlspecialchars($settings['store_name'], ENT_QUOTES, 'UTF-8') ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@600;700&family=Nunito:wght@500;700&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 20px 12px 40px;
      background: #fff7fb;
      color: #4a3f55;
      font-family: Nunito, system-ui, sans-serif;
      display: flex;
      flex-direction: column;
      align-items: center;
    }
    .receipt {
      width: 100%;
      max-width: 360px;
      background: #fff;
      border-radius: 22px;
      padding: 22px 20px;
      box-shadow: 0 8px 0 rgba(229, 101, 154, 0.14);
      border: 2px dashed #f1e3ef;
    }
    h1 { font-family: 'Baloo 2', sans-serif; margin: 0; font-size: 22px; text-align: center; }
    .sub { text-align: center; font-size: 12px; color: #8d7f9a; margin-bottom: 14px; }
    .sep { border-top: 2px dashed #f1e3ef; margin: 12px 0; }
    .kv { display: flex; justify-content: space-between; font-size: 13px; margin: 4px 0; gap: 8px; }
    .kv b { text-align: right; }
    .item { margin: 8px 0; font-size: 14px; }
    .item-main { display: flex; justify-content: space-between; font-weight: 700; }
    .item-ad { display: flex; justify-content: space-between; font-size: 12px; color: #7a6b88; padding-left: 12px; }
    .tot { display: flex; justify-content: space-between; font-family: 'Baloo 2', sans-serif; font-size: 20px; font-weight: 700; color: #e5659a; }
    .badge {
      display: inline-block; padding: 3px 10px; border-radius: 999px;
      font-size: 12px; font-weight: 700; background: #e3dbff;
    }
    .badge.ok { background: #cdf3e2; }
    .badge.no { background: #ffe2d1; }
    .note { background: #fff7fb; border-radius: 12px; padding: 8px 10px; font-size: 12px; margin-top: 8px; }
    .actions { display: flex; gap: 8px; margin-top: 16px; width: 100%; max-width: 360px; }
    .btn {
      flex: 1; text-align: center; text-decoration: none; border: 0; border-radius: 999px;
      padding: 11px 16px; font: 700 14px 'Baloo 2', sans-serif; cursor: pointer;
      background: #ff8fb8; color: #fff; box-shadow: 0 4px 0 #e5659a;
    }
    .btn.sec { background: #e3dbff; color: #4a3f55; box-shadow: 0 4px 0 rgba(0,0,0,0.08); }
    @media print {
      body { background: #fff; padding: 0; }
      .receipt { box-shadow: none; border: none; max-width: 80mm; padding: 8px; }
      .actions { display: none; }
    }
  </style>
</head>
<body>
<?php if ($order): ?>
  <div class="receipt">
    <h1>🍜 <?= htmlspecialchars($settings['store_name'], ENT_QUOTES, 'UTF-8') ?></h1>
    <?php if (!empty($settings['store_address'])): ?>
      <div class="sub" style="margin-bottom:2px"><?= htmlspecialchars($settings['store_address'], ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <div class="sub">Struk Pemesanan</div>
    <div class="sep"></div>
    <div class="kv"><span>Kode Pesanan</span><b><?= htmlspecialchars($order['order_code'], ENT_QUOTES, 'UTF-8') ?></b></div>
    <div class="kv"><span>Tanggal</span><b><?= htmlspecialchars($order['order_date'], ENT_QUOTES, 'UTF-8') ?></b></div>
    <div class="kv"><span>Jam <?= $order['service_type'] === 'Dine-in' ? 'Datang' : 'Ambil' ?></span><b><?= htmlspecialchars($order['pickup_time'], ENT_QUOTES, 'UTF-8') ?></b></div>
    <div class="kv"><span>Layanan</span><b><?= htmlspecialchars($order['service_type'], ENT_QUOTES, 'UTF-8') ?></b></div>
    <div class="kv"><span>Pemesan</span><b><?= htmlspecialchars($order['customer_name'], ENT_QUOTES, 'UTF-8') ?></b></div>
    <?php if (!empty($order['customer_phone'])): ?>
      <div class="kv"><span>No. HP / WA</span><b><?= htmlspecialchars($order['customer_phone'], ENT_QUOTES, 'UTF-8') ?></b></div>
    <?php endif; ?>
    <div class="sep"></div>

    <?php foreach ($order['items'] as $it): ?>
      <div class="item">
        <div class="item-main">
          <span><?= (int) $it['quantity'] ?>x <?= htmlspecialchars($it['menu_name'], ENT_QUOTES, 'UTF-8') ?></span>
          <span><?= rp((int) $it['unit_price'] * (int) $it['quantity']) ?></span>
        </div>
        <?php foreach ($it['addons'] as $ad): ?>
          <div class="item-ad">
            <span>+ <?= htmlspecialchars($ad['addon_name'], ENT_QUOTES, 'UTF-8') ?> x<?= (int) $ad['quantity'] ?></span>
            <span><?= rp((int) $ad['line_total']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>

    <?php if (!empty($order['customer_note'])): ?>
      <div class="note">📝 Catatan: <?= htmlspecialchars($order['customer_note'], ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="sep"></div>
    <div class="tot"><span>Total</span><span><?= rp((int) $order['total']) ?></span></div>
    <div class="kv" style="margin-top:8px">
      <span>Pembayaran</span>
      <b><?= htmlspecialchars($order['payment_method'] ?: 'Belum dipilih', ENT_QUOTES, 'UTF-8') ?></b>
    </div>
    <div class="kv">
      <span>Status Bayar</span>
      <span class="badge <?= $order['payment_status'] === 'Lunas' ? 'ok' : ($order['payment_status'] === 'Ditolak' ? 'no' : '') ?>">
        <?= htmlspecialchars($order['payment_status'], ENT_QUOTES, 'UTF-8') ?>
      </span>
    </div>
    <div class="kv">
      <span>Status Dapur</span>
      <span class="badge"><?= htmlspecialchars($order['kitchen_label'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <div class="sep"></div>
    <div class="sub" style="margin:0">Terima kasih sudah jajan di <?= htmlspecialchars($settings['store_name'], ENT_QUOTES, 'UTF-8') ?>! 🌸</div>
  </div>
  <div class="actions">
    <button class="btn" onclick="window.print()">🖨️ Cetak Struk</button>
    <a class="btn sec" href="index.php">⬅️ Kembali</a>
  </div>
<?php else: ?>
  <div class="receipt">
    <h1>😿 Struk Tidak Ditemukan</h1>
    <div class="sep"></div>
    <p style="text-align:center;font-size:14px"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
  </div>
  <div class="actions">
    <a class="btn" href="index.php">⬅️ Kembali ke Aplikasi</a>
  </div>
<?php endif; ?>
</body>
</html>
