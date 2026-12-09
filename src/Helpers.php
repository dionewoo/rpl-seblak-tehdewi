<?php
declare(strict_types=1);

/**
 * Fungsi bantu domain Warung Seblak Mimi (pengaturan, kode pesanan, hidrasi item).
 */
final class Helpers
{
    public const KITCHEN_LABELS = [
        0 => 'Menunggu',
        1 => 'Diproses',
        2 => 'Siap',
        3 => 'Selesai',
    ];

    public static function getSettings(PDO $pdo): array
    {
        $defaults = [
            'store_name'          => 'Seblak Teh Dewi',
            'store_tagline'       => 'Pesan mandiri, jam pasti, dapur tertata 🌸',
            'store_address'       => 'Jalan Raya Cibeuti',
            'open_time'           => '10:00',
            'close_time'          => '21:00',
            'max_orders_per_slot' => '3',
            'timezone'            => 'auto',
            'qris_image_path'     => '',
            'qris_note'           => 'Pastikan nama merchant sesuai sebelum membayar.',
        ];

        $rows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        foreach ($rows as $r) {
            $defaults[(string) $r['setting_key']] = (string) $r['setting_value'];
        }

        $defaults['max_orders_per_slot'] = max(1, (int) $defaults['max_orders_per_slot']);
        return $defaults;
    }

    /**
     * Menentukan & menerapkan zona waktu aktif (dari pengaturan admin atau header X-Timezone browser).
     */
    public static function applyTimezone(array $settings): string
    {
        $configured = (string) ($settings['timezone'] ?? 'auto');
        $validZones = DateTimeZone::listIdentifiers();

        if ($configured !== '' && $configured !== 'auto' && in_array($configured, $validZones, true)) {
            date_default_timezone_set($configured);
            return $configured;
        }

        $headerTz = trim((string) ($_SERVER['HTTP_X_TIMEZONE'] ?? ''));
        if ($headerTz !== '' && in_array($headerTz, $validZones, true)) {
            date_default_timezone_set($headerTz);
            return $headerTz;
        }

        $fallback = 'Asia/Jakarta';
        date_default_timezone_set($fallback);
        return $fallback;
    }

    public static function generateOrderCode(PDO $pdo): string
    {
        $maxNum = 100;
        $rows = $pdo->query("SELECT order_code FROM orders WHERE order_code LIKE 'MM%'")->fetchAll();
        foreach ($rows as $row) {
            $num = (int) substr((string) $row['order_code'], 2);
            if ($num > $maxNum) {
                $maxNum = $num;
            }
        }
        return 'MM' . ($maxNum + 1);
    }

    /**
     * Menghidrasi daftar pesanan beserta items dan addons dalam 2 query tambahan saja (tanpa N+1).
     *
     * @param array<int, array<string, mixed>> $orders
     * @return array<int, array<string, mixed>>
     */
    public static function hydrateOrders(PDO $pdo, array $orders): array
    {
        if (empty($orders)) {
            return [];
        }

        $orderIds = array_map(static fn($o) => (int) $o['id'], $orders);
        $inOrders = implode(',', array_fill(0, count($orderIds), '?'));

        $itemStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ({$inOrders}) ORDER BY id ASC");
        $itemStmt->execute($orderIds);
        $items = $itemStmt->fetchAll();

        $itemIds = array_map(static fn($i) => (int) $i['id'], $items);
        $addonsByItem = [];
        if (!empty($itemIds)) {
            $inItems = implode(',', array_fill(0, count($itemIds), '?'));
            $addonStmt = $pdo->prepare("SELECT * FROM order_item_addons WHERE order_item_id IN ({$inItems}) ORDER BY id ASC");
            $addonStmt->execute($itemIds);
            foreach ($addonStmt->fetchAll() as $ad) {
                $itemId = (int) $ad['order_item_id'];
                $addonsByItem[$itemId][] = [
                    'id'         => (int) $ad['id'],
                    'addon_id'   => $ad['addon_id'] !== null ? (int) $ad['addon_id'] : null,
                    'addon_name' => (string) $ad['addon_name'],
                    'unit_price' => (int) $ad['unit_price'],
                    'quantity'   => (int) $ad['quantity'],
                    'line_total' => (int) $ad['line_total'],
                ];
            }
        }

        $itemsByOrder = [];
        foreach ($items as $it) {
            $oid = (int) $it['order_id'];
            $iid = (int) $it['id'];
            $itemsByOrder[$oid][] = [
                'id'         => $iid,
                'menu_id'    => $it['menu_id'] !== null ? (int) $it['menu_id'] : null,
                'menu_name'  => (string) $it['menu_name'],
                'unit_price' => (int) $it['unit_price'],
                'quantity'   => (int) $it['quantity'],
                'line_total' => (int) $it['line_total'],
                'addons'     => $addonsByItem[$iid] ?? [],
            ];
        }

        foreach ($orders as &$o) {
            $oid = (int) $o['id'];
            $o['id'] = $oid;
            $o['subtotal'] = (int) $o['subtotal'];
            $o['total'] = (int) $o['total'];
            $o['kitchen_status'] = (int) $o['kitchen_status'];
            $o['kitchen_label'] = self::KITCHEN_LABELS[$o['kitchen_status']] ?? 'Menunggu';
            $o['customer_seen'] = (int) $o['customer_seen'];
            $o['items'] = $itemsByOrder[$oid] ?? [];
            unset($o['session_token']);
        }
        unset($o);

        return $orders;
    }

    /**
     * Mengecek apakah jam berada di dalam jam operasional (mendukung jam lewat tengah malam, mis. 17:00 - 02:00).
     */
    public static function isWithinOperatingHours(string $time, string $open, string $close): bool
    {
        if ($open <= $close) {
            return $time >= $open && $time <= $close;
        }
        return $time >= $open || $time <= $close;
    }

    /**
     * Mengecek apakah jam pengambilan sudah terlewat dibanding waktu saat ini.
     */
    public static function isPickupTimePast(string $pickupTime, string $open, string $close, string $nowTime): bool
    {
        if ($open <= $close) {
            return $pickupTime < $nowTime;
        }
        // Jam operasional lintas tengah malam (mis. 17:00 - 02:00)
        if ($nowTime >= $open) {
            // Sedang sore/malam: jam setelah tengah malam (<= close) masih akan datang
            return $pickupTime >= $open && $pickupTime < $nowTime;
        }
        if ($nowTime <= $close) {
            // Sedang dini hari (00:00 - close): jam malam (>= open) milik sesi kemarin/berikutnya, jam dini hari < now sudah lewat
            return $pickupTime >= $open || $pickupTime < $nowTime;
        }
        // Sedang tutup di siang hari (close < now < open): jam dini hari sudah lewat pagi tadi, jam malam akan datang
        return $pickupTime <= $close;
    }

    /**
     * Memvalidasi format jam (HH:MM), jam operasional, waktu lampau, dan kuota slot.
     */
    public static function validatePickupSlot(
        PDO $pdo,
        string $pickupTime,
        string $orderDate,
        array $settings,
        ?string $nowTimeOverride = null
    ): void {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $pickupTime)) {
            throw new InvalidArgumentException('Format jam tidak valid (gunakan HH:MM).');
        }

        $open = (string) ($settings['open_time'] ?? '10:00');
        $close = (string) ($settings['close_time'] ?? '21:00');
        if (!self::isWithinOperatingHours($pickupTime, $open, $close)) {
            throw new InvalidArgumentException("Di luar jam operasional ({$open} - {$close}).");
        }

        $today = date('Y-m-d');
        $nowTime = $nowTimeOverride ?? date('H:i');
        if ($orderDate === $today && self::isPickupTimePast($pickupTime, $open, $close, $nowTime)) {
            throw new InvalidArgumentException("Jam {$pickupTime} sudah terlewat (waktu sekarang {$nowTime}), pilih jam lain ya.");
        }

        $maxPerSlot = (int) ($settings['max_orders_per_slot'] ?? 3);
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM orders WHERE order_date = ? AND pickup_time = ? AND payment_status <> 'Ditolak'"
        );
        $stmt->execute([$orderDate, $pickupTime]);
        $used = (int) $stmt->fetchColumn();

        if ($used >= $maxPerSlot) {
            throw new InvalidArgumentException("Slot jam {$pickupTime} sudah penuh ({$used}/{$maxPerSlot}), pilih jam lain ya.");
        }
    }
}
