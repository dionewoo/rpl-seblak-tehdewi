<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

try {
    $pdo = Database::pdo();
    $method = Response::method();

    if ($method === 'GET') {
        Response::ok(['settings' => Helpers::getSettings($pdo)]);
    }

    if ($method !== 'POST') {
        Response::error('Method tidak diizinkan.', 405);
    }

    Auth::verifyCsrf();
    Auth::requireRole(['admin']);

    $in = Response::input();
    $current = Helpers::getSettings($pdo);

    $storeName = trim((string) ($in['store_name'] ?? $current['store_name']));
    $storeTagline = trim((string) ($in['store_tagline'] ?? $current['store_tagline']));
    $storeAddress = trim((string) ($in['store_address'] ?? $current['store_address']));
    $openTime = trim((string) ($in['open_time'] ?? $current['open_time']));
    $closeTime = trim((string) ($in['close_time'] ?? $current['close_time']));
    $maxSlot = (int) ($in['max_orders_per_slot'] ?? $current['max_orders_per_slot']);
    $timezone = trim((string) ($in['timezone'] ?? ($current['timezone'] ?? 'auto')));
    $qrisNote = trim((string) ($in['qris_note'] ?? $current['qris_note']));

    if ($storeName === '') {
        Response::error('Nama warung tidak boleh kosong.', 422);
    }
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $openTime) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $closeTime)) {
        Response::error('Format jam operasional tidak valid (HH:MM).', 422);
    }
    if ($openTime === $closeTime) {
        Response::error('Jam buka dan jam tutup tidak boleh sama persis.', 422);
    }
    if ($maxSlot < 1 || $maxSlot > 100) {
        Response::error('Maksimal pesanan per slot harus antara 1 sampai 100.', 422);
    }
    if ($timezone !== 'auto' && !in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
        Response::error('Zona waktu tidak valid.', 422);
    }

    $qrisPath = (string) ($current['qris_image_path'] ?? '');
    if (!empty($_FILES['qris_image']) && ($_FILES['qris_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $newPath = Upload::saveImage($_FILES['qris_image'], 'qris_');
        if ($qrisPath !== '') {
            Upload::deleteImage($qrisPath);
        }
        $qrisPath = (string) $newPath;
    } elseif (!empty($in['remove_qris_image'])) {
        if ($qrisPath !== '') {
            Upload::deleteImage($qrisPath);
        }
        $qrisPath = '';
    }

    $pairs = [
        'store_name'          => $storeName,
        'store_tagline'       => $storeTagline,
        'store_address'       => $storeAddress,
        'open_time'           => $openTime,
        'close_time'          => $closeTime,
        'max_orders_per_slot' => (string) $maxSlot,
        'timezone'            => $timezone,
        'qris_image_path'     => $qrisPath,
        'qris_note'           => $qrisNote,
    ];

    $stmt = $pdo->prepare('REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)');
    foreach ($pairs as $k => $v) {
        $stmt->execute([$k, $v]);
    }

    Response::ok([
        'settings' => Helpers::getSettings($pdo),
        'message'  => 'Pengaturan berhasil disimpan.',
    ]);
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422);
} catch (Throwable $e) {
    Response::error('Gagal menyimpan pengaturan: ' . $e->getMessage(), 500);
}
