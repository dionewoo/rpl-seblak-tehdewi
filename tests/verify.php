<?php
declare(strict_types=1);

/**
 * Suite pengujian otomatis logika inti (Auth, Slot, Order Hydration, & SQL Schema Parser)
 * menggunakan SQLite in-memory PDO agar dapat dijalankan tanpa koneksi MySQL eksternal.
 */

require_once __DIR__ . '/../src/bootstrap.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. Uji parser schema.sql
$schemaSql = file_get_contents(__DIR__ . '/../database/schema.sql');
$statements = Database::splitSqlStatements($schemaSql ?: '');
assertTrue(count($statements) >= 12, 'schema.sql terpecah menjadi minimal 12 SQL statements');

// 2. Bangun database uji SQLite in-memory yang identik secara struktur
$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pdo->exec('
CREATE TABLE users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  username TEXT NOT NULL UNIQUE,
  password TEXT NOT NULL,
  role TEXT NOT NULL,
  display_name TEXT NOT NULL
);
CREATE TABLE menus (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  description TEXT NOT NULL DEFAULT "",
  price INTEGER NOT NULL,
  category TEXT NOT NULL DEFAULT "Seblak",
  emoji TEXT NOT NULL DEFAULT "🍲",
  image_path TEXT NULL,
  is_active INTEGER NOT NULL DEFAULT 1,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE addons (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  price INTEGER NOT NULL,
  emoji TEXT NOT NULL DEFAULT "✨",
  image_path TEXT NULL,
  is_active INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE orders (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_code TEXT NOT NULL UNIQUE,
  customer_name TEXT NOT NULL DEFAULT "Pelanggan",
  customer_phone TEXT NULL,
  customer_note TEXT NULL,
  service_type TEXT NOT NULL,
  pickup_time TEXT NOT NULL,
  order_date TEXT NOT NULL,
  subtotal INTEGER NOT NULL,
  total INTEGER NOT NULL,
  payment_method TEXT NULL,
  payment_status TEXT NOT NULL DEFAULT "Menunggu Pembayaran",
  payment_proof_path TEXT NULL,
  kitchen_status INTEGER NOT NULL DEFAULT 0,
  customer_seen INTEGER NOT NULL DEFAULT 0,
  session_token TEXT NOT NULL DEFAULT "",
  paid_at TEXT NULL
);
CREATE TABLE order_items (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id INTEGER NOT NULL,
  menu_id INTEGER NULL,
  menu_name TEXT NOT NULL,
  unit_price INTEGER NOT NULL,
  quantity INTEGER NOT NULL,
  line_total INTEGER NOT NULL
);
CREATE TABLE order_item_addons (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_item_id INTEGER NOT NULL,
  addon_id INTEGER NULL,
  addon_name TEXT NOT NULL,
  unit_price INTEGER NOT NULL,
  quantity INTEGER NOT NULL,
  line_total INTEGER NOT NULL
);
CREATE TABLE settings (
  setting_key TEXT PRIMARY KEY,
  setting_value TEXT NOT NULL
);
');

Database::setTestPdo($pdo);

// Seed user & settings (plain text dan bcrypt sama-sama didukung)
$hash = password_hash('1234', PASSWORD_BCRYPT);
$pdo->prepare('INSERT INTO users (username, password, role, display_name) VALUES (?, ?, ?, ?)')->execute(['dapur', '1234', 'dapur', 'Tim Dapur']);
$pdo->prepare('INSERT INTO users (username, password, role, display_name) VALUES (?, ?, ?, ?)')->execute(['admin', $hash, 'admin', 'Admin Mimi']);
$pdo->exec("INSERT INTO settings VALUES ('store_name', 'Seblak Teh Dewi'), ('open_time', '10:00'), ('close_time', '21:00'), ('max_orders_per_slot', '3')");

// 3. Uji autentikasi
$badLogin = Auth::attemptLogin($pdo, 'admin', 'salah');
assertTrue($badLogin === null, 'Login gagal dengan password salah');

$okPlainLogin = Auth::attemptLogin($pdo, 'dapur', '1234');
assertTrue($okPlainLogin !== null && $okPlainLogin['role'] === 'dapur', 'Login berhasil untuk dapur dengan password plain-text');

$okLogin = Auth::attemptLogin($pdo, 'admin', '1234');
assertTrue($okLogin !== null && $okLogin['role'] === 'admin', 'Login berhasil untuk admin dengan password hash bcrypt');

// 4. Uji pengaturan & kode pesanan
$settings = Helpers::getSettings($pdo);
assertTrue($settings['max_orders_per_slot'] === 3, 'Pengaturan max_orders_per_slot terbaca sebagai integer 3');
assertTrue(Helpers::generateOrderCode($pdo) === 'MM101', 'Kode pesanan awal adalah MM101');

// 5. Uji validasi slot jam operasional & kapasitas
$today = date('Y-m-d');
$slotOutsideCaught = false;
try {
    Helpers::validatePickupSlot($pdo, '08:00', $today, $settings, '07:00');
} catch (InvalidArgumentException $e) {
    $slotOutsideCaught = true;
}
assertTrue($slotOutsideCaught, 'Validasi menolak jam di luar jam operasional (08:00)');

$slotPastCaught = false;
try {
    Helpers::validatePickupSlot($pdo, '11:00', $today, $settings, '12:00');
} catch (InvalidArgumentException $e) {
    $slotPastCaught = true;
}
assertTrue($slotPastCaught, 'Validasi menolak jam yang sudah terlewat');

// Isi 3 pesanan pada slot 15:00
for ($i = 1; $i <= 3; $i++) {
    $code = Helpers::generateOrderCode($pdo);
    $pdo->prepare('INSERT INTO orders (order_code, service_type, pickup_time, order_date, subtotal, total, payment_status) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$code, 'Dine-in', '15:00', $today, 18000, 18000, 'Lunas']);
}
assertTrue(Helpers::generateOrderCode($pdo) === 'MM104', 'Generate order code berurutan ke MM104');

$slotFullCaught = false;
try {
    Helpers::validatePickupSlot($pdo, '15:00', $today, $settings, '10:00');
} catch (InvalidArgumentException $e) {
    $slotFullCaught = true;
}
assertTrue($slotFullCaught, 'Validasi menolak slot penuh (3/3)');

// 6. Uji hidrasi pesanan beserta items & addons
$pdo->exec("INSERT INTO order_items (order_id, menu_id, menu_name, unit_price, quantity, line_total) VALUES (1, 1, 'Seblak Prasmanan', 18000, 1, 21000)");
$pdo->exec("INSERT INTO order_item_addons (order_item_id, addon_id, addon_name, unit_price, quantity, line_total) VALUES (1, 1, 'Telur', 3000, 1, 3000)");
$orders = $pdo->query('SELECT * FROM orders ORDER BY id ASC')->fetchAll();
$hydrated = Helpers::hydrateOrders($pdo, $orders);
assertTrue(
    count($hydrated) === 3 &&
    $hydrated[0]['items'][0]['menu_name'] === 'Seblak Prasmanan' &&
    $hydrated[0]['items'][0]['addons'][0]['addon_name'] === 'Telur' &&
    !array_key_exists('session_token', $hydrated[0]),
    'HydrateOrders menggabungkan items & addons serta menyembunyikan session_token'
);

// 7. Uji skenario jam dini hari & jam lintas tengah malam
$earlySettings = ['open_time' => '00:07', 'close_time' => '02:00', 'max_orders_per_slot' => 3];
$earlyPassed = true;
try {
    Helpers::validatePickupSlot($pdo, '01:00', $today, $earlySettings, '00:13');
} catch (Throwable $e) {
    $earlyPassed = false;
}
assertTrue($earlyPassed, 'Jam 00:13 memesan jam 01:00 pada jam buka 00:07-02:00 berhasil');

$overnightSettings = ['open_time' => '17:00', 'close_time' => '02:00', 'max_orders_per_slot' => 3];
$ovn1 = true;
try {
    Helpers::validatePickupSlot($pdo, '01:00', $today, $overnightSettings, '22:00');
} catch (Throwable $e) {
    $ovn1 = false;
}
assertTrue($ovn1, 'Lintas tengah malam 17:00-02:00: pukul 22:00 memesan 01:00 berhasil');

$ovn2 = false;
try {
    Helpers::validatePickupSlot($pdo, '21:00', $today, $overnightSettings, '22:00');
} catch (InvalidArgumentException $e) {
    $ovn2 = true;
}
assertTrue($ovn2, 'Lintas tengah malam 17:00-02:00: pukul 22:00 memesan 21:00 ditolak (sudah lewat)');

$ovn3 = true;
try {
    Helpers::validatePickupSlot($pdo, '01:00', $today, $overnightSettings, '00:13');
} catch (Throwable $e) {
    $ovn3 = false;
}
assertTrue($ovn3, 'Lintas tengah malam 17:00-02:00: pukul 00:13 memesan 01:00 berhasil');

$ovn4 = false;
try {
    Helpers::validatePickupSlot($pdo, '03:00', $today, $overnightSettings, '10:00');
} catch (InvalidArgumentException $e) {
    $ovn4 = true;
}
assertTrue($ovn4, 'Lintas tengah malam 17:00-02:00: jam 03:00 ditolak (di luar jam operasional)');

// 8. Uji applyTimezone dengan header X-Timezone
$_SERVER['HTTP_X_TIMEZONE'] = 'Asia/Jayapura';
$appliedAuto = Helpers::applyTimezone(['timezone' => 'auto']);
assertTrue($appliedAuto === 'Asia/Jayapura' && date_default_timezone_get() === 'Asia/Jayapura', 'Timezone auto mengikuti X-Timezone browser (Asia/Jayapura)');

$appliedFixed = Helpers::applyTimezone(['timezone' => 'Asia/Jakarta']);
assertTrue($appliedFixed === 'Asia/Jakarta' && date_default_timezone_get() === 'Asia/Jakarta', 'Timezone eksplisit mengunci zona waktu (Asia/Jakarta)');

echo "\nRingkasan: {$passed} lulus, {$failed} gagal.\n";
exit($failed > 0 ? 1 : 0);
