<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

try {
    $pdo = Database::pdo();
    $settings = Helpers::getSettings($pdo);
    $activeTz = Helpers::applyTimezone($settings);
    Auth::startSession();
    $customerToken = Auth::customerToken();
    $method = Response::method();

    if ($method === 'GET') {
        $scope = (string) ($_GET['scope'] ?? 'customer');

        if ($scope === 'slots') {
            $date = (string) ($_GET['date'] ?? date('Y-m-d'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $date = date('Y-m-d');
            }
            $stmt = $pdo->prepare(
                "SELECT pickup_time, COUNT(*) AS used FROM orders WHERE order_date = ? AND payment_status <> 'Ditolak' GROUP BY pickup_time"
            );
            $stmt->execute([$date]);
            $slots = [];
            foreach ($stmt->fetchAll() as $row) {
                $slots[(string) $row['pickup_time']] = (int) $row['used'];
            }
            Response::ok([
                'date'        => $date,
                'server_date' => date('Y-m-d'),
                'server_time' => date('H:i'),
                'timezone'    => $activeTz,
                'slots'       => $slots,
                'settings'    => $settings,
            ]);
        }

        if ($scope === 'kitchen') {
            Auth::requireRole(['dapur', 'admin']);
            $today = date('Y-m-d');
            $yesterday = date('Y-m-d', strtotime('-1 day'));
            $includeDone = !empty($_GET['include_done']);
            if ($includeDone) {
                $stmt = $pdo->prepare(
                    "SELECT * FROM orders
                     WHERE (order_date = ? OR (order_date >= ? AND kitchen_status < 3))
                       AND payment_status IN ('Lunas', 'Menunggu Pembayaran Tunai')
                     ORDER BY order_date ASC, pickup_time ASC, id ASC"
                );
                $stmt->execute([$today, $yesterday]);
            } else {
                $stmt = $pdo->prepare(
                    "SELECT * FROM orders
                     WHERE order_date >= ?
                       AND kitchen_status < 3
                       AND payment_status IN ('Lunas', 'Menunggu Pembayaran Tunai')
                     ORDER BY order_date ASC, pickup_time ASC, id ASC"
                );
                $stmt->execute([$yesterday]);
            }
            $orders = Helpers::hydrateOrders($pdo, $stmt->fetchAll());
            Response::ok(['orders' => $orders, 'date' => $today]);
        }

        if ($scope === 'admin') {
            Auth::requireRole(['admin']);
            $filter = (string) ($_GET['filter'] ?? 'pending');
            $search = trim((string) ($_GET['search'] ?? ''));
            $date = trim((string) ($_GET['date'] ?? ''));

            $where = ['1=1'];
            $params = [];

            if ($filter === 'pending') {
                $where[] = "payment_status IN ('Menunggu Konfirmasi', 'Menunggu Pembayaran Tunai')";
            } elseif ($filter !== 'all') {
                $where[] = 'payment_status = ?';
                $params[] = $filter;
            }

            if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $where[] = 'order_date = ?';
                $params[] = $date;
            }

            if ($search !== '') {
                $where[] = '(order_code LIKE ? OR customer_name LIKE ?)';
                $like = '%' . $search . '%';
                $params[] = $like;
                $params[] = $like;
            }

            $sql = 'SELECT * FROM orders WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT 100';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $orders = Helpers::hydrateOrders($pdo, $stmt->fetchAll());
            Response::ok(['orders' => $orders]);
        }

        if ($scope === 'receipt') {
            $code = strtoupper(trim((string) ($_GET['code'] ?? '')));
            if ($code === '') {
                Response::error('Kode pesanan wajib diisi.', 422);
            }
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_code = ? LIMIT 1');
            $stmt->execute([$code]);
            $row = $stmt->fetch();
            if (!$row) {
                Response::error('Pesanan tidak ditemukan.', 404);
            }
            $hydrated = Helpers::hydrateOrders($pdo, [$row]);
            Response::ok(['order' => $hydrated[0], 'settings' => Helpers::getSettings($pdo)]);
        }

        // Default: customer scope
        $search = strtoupper(trim((string) ($_GET['search'] ?? '')));
        if ($search !== '') {
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_code = ? LIMIT 1');
            $stmt->execute([$search]);
            $orders = Helpers::hydrateOrders($pdo, $stmt->fetchAll());
            Response::ok(['orders' => $orders]);
        }

        $extraCodes = [];
        if (!empty($_GET['codes'])) {
            foreach (explode(',', (string) $_GET['codes']) as $c) {
                $c = strtoupper(trim($c));
                if (preg_match('/^MM\d+$/', $c)) {
                    $extraCodes[] = $c;
                }
            }
        }
        $extraCodes = array_values(array_unique($extraCodes));

        $cutoffDate = date('Y-m-d', strtotime('-7 days'));
        if (!empty($extraCodes)) {
            $inCodes = implode(',', array_fill(0, count($extraCodes), '?'));
            $stmt = $pdo->prepare(
                "SELECT * FROM orders
                 WHERE (session_token = ? OR order_code IN ({$inCodes}))
                   AND order_date >= ?
                 ORDER BY id DESC LIMIT 50"
            );
            $stmt->execute(array_merge([$customerToken], $extraCodes, [$cutoffDate]));
        } else {
            $stmt = $pdo->prepare(
                'SELECT * FROM orders
                 WHERE session_token = ?
                   AND order_date >= ?
                 ORDER BY id DESC LIMIT 50'
            );
            $stmt->execute([$customerToken, $cutoffDate]);
        }

        $orders = Helpers::hydrateOrders($pdo, $stmt->fetchAll());
        Response::ok(['orders' => $orders]);
    }

    if ($method !== 'POST') {
        Response::error('Method tidak diizinkan.', 405);
    }

    Auth::verifyCsrf();
    $in = Response::input();
    $action = (string) ($in['action'] ?? 'create');

    if ($action === 'create') {
        $serviceType = (string) ($in['service_type'] ?? '');
        $pickupTime = trim((string) ($in['pickup_time'] ?? ''));
        $customerName = trim((string) ($in['customer_name'] ?? 'Pelanggan'));
        $customerPhone = trim((string) ($in['customer_phone'] ?? ''));
        $customerNote = trim((string) ($in['customer_note'] ?? ''));
        $itemsInput = $in['items'] ?? [];

        if (!in_array($serviceType, ['Dine-in', 'Takeaway'], true)) {
            Response::error('Silakan pilih layanan terlebih dahulu (Dine-in atau Takeaway).', 422);
        }
        if ($customerName === '') {
            $customerName = 'Pelanggan';
        }
        if (!is_array($itemsInput) || empty($itemsInput)) {
            Response::error('Keranjang pesanan masih kosong.', 422);
        }

        $settings = Helpers::getSettings($pdo);
        $orderDate = date('Y-m-d');
        Helpers::validatePickupSlot($pdo, $pickupTime, $orderDate, $settings);

        // Ambil menu & addon aktif dari database agar harga otoritatif
        $menuRows = $pdo->query('SELECT * FROM menus WHERE is_active = 1')->fetchAll();
        $menuMap = [];
        foreach ($menuRows as $m) {
            $menuMap[(int) $m['id']] = $m;
        }

        $addonRows = $pdo->query('SELECT * FROM addons WHERE is_active = 1')->fetchAll();
        $addonMap = [];
        foreach ($addonRows as $a) {
            $addonMap[(int) $a['id']] = $a;
        }

        $normalizedItems = [];
        $orderSubtotal = 0;

        foreach ($itemsInput as $it) {
            $menuId = (int) ($it['menu_id'] ?? 0);
            $qty = (int) ($it['quantity'] ?? 0);
            if (!isset($menuMap[$menuId]) || $qty < 1 || $qty > 99) {
                Response::error('Menu tidak tersedia atau jumlah pesanan tidak valid.', 422);
            }

            $menu = $menuMap[$menuId];
            $menuPrice = (int) $menu['price'];
            $lineTotal = $menuPrice * $qty;

            $normAddons = [];
            $addonsIn = is_array($it['addons'] ?? null) ? $it['addons'] : [];
            foreach ($addonsIn as $ad) {
                $adId = (int) ($ad['addon_id'] ?? 0);
                $adQty = (int) ($ad['quantity'] ?? 0);
                if ($adQty <= 0) {
                    continue;
                }
                if (!isset($addonMap[$adId]) || $adQty > 50) {
                    Response::error('Topping/add-on tidak tersedia atau jumlah tidak valid.', 422);
                }
                $addon = $addonMap[$adId];
                $adPrice = (int) $addon['price'];
                $adLine = $adPrice * $adQty;
                $lineTotal += $adLine;
                $normAddons[] = [
                    'addon_id'   => $adId,
                    'addon_name' => (string) $addon['name'],
                    'unit_price' => $adPrice,
                    'quantity'   => $adQty,
                    'line_total' => $adLine,
                ];
            }

            $orderSubtotal += $lineTotal;
            $normalizedItems[] = [
                'menu_id'    => $menuId,
                'menu_name'  => (string) $menu['name'],
                'unit_price' => $menuPrice,
                'quantity'   => $qty,
                'line_total' => $lineTotal,
                'addons'     => $normAddons,
            ];
        }

        $pdo->beginTransaction();
        try {
            // Re-cek kuota slot di dalam transaksi
            Helpers::validatePickupSlot($pdo, $pickupTime, $orderDate, $settings);
            $orderCode = Helpers::generateOrderCode($pdo);

            $insOrder = $pdo->prepare(
                "INSERT INTO orders
                  (order_code, customer_name, customer_phone, customer_note, service_type, pickup_time, order_date, subtotal, total, payment_method, payment_status, kitchen_status, customer_seen, session_token)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 'Menunggu Pembayaran', 0, 0, ?)"
            );
            $insOrder->execute([
                $orderCode,
                mb_substr($customerName, 0, 100),
                $customerPhone !== '' ? mb_substr($customerPhone, 0, 30) : null,
                $customerNote !== '' ? mb_substr($customerNote, 0, 255) : null,
                $serviceType,
                $pickupTime,
                $orderDate,
                $orderSubtotal,
                $orderSubtotal,
                $customerToken,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $insItem = $pdo->prepare(
                'INSERT INTO order_items (order_id, menu_id, menu_name, unit_price, quantity, line_total) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $insAddon = $pdo->prepare(
                'INSERT INTO order_item_addons (order_item_id, addon_id, addon_name, unit_price, quantity, line_total) VALUES (?, ?, ?, ?, ?, ?)'
            );

            foreach ($normalizedItems as $ni) {
                $insItem->execute([
                    $orderId,
                    $ni['menu_id'],
                    $ni['menu_name'],
                    $ni['unit_price'],
                    $ni['quantity'],
                    $ni['line_total'],
                ]);
                $orderItemId = (int) $pdo->lastInsertId();
                foreach ($ni['addons'] as $na) {
                    $insAddon->execute([
                        $orderItemId,
                        $na['addon_id'],
                        $na['addon_name'],
                        $na['unit_price'],
                        $na['quantity'],
                        $na['line_total'],
                    ]);
                }
            }

            $pdo->commit();
        } catch (Throwable $txErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txErr;
        }

        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $stmt->execute([$orderId]);
        $hydrated = Helpers::hydrateOrders($pdo, [$stmt->fetch()]);
        Response::ok(['order' => $hydrated[0], 'message' => 'Pesanan berhasil dibuat.'], 201);
    }

    if ($action === 'pay') {
        $orderId = (int) ($in['order_id'] ?? 0);
        $payMethod = (string) ($in['payment_method'] ?? '');
        if ($orderId <= 0 || !in_array($payMethod, ['QRIS', 'Tunai'], true)) {
            Response::error('Silakan pilih metode pembayaran yang valid (QRIS atau Tunai).', 422);
        }

        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            Response::error('Pesanan tidak ditemukan.', 404);
        }

        $user = Auth::currentUser();
        $isAdmin = $user && $user['role'] === 'admin';
        if (!$isAdmin && $order['session_token'] !== $customerToken) {
            Response::error('Anda tidak berhak mengubah pembayaran pesanan ini.', 403);
        }

        if ($order['payment_status'] === 'Lunas') {
            Response::error('Pesanan ini sudah lunas.', 422);
        }

        $proofPath = $order['payment_proof_path'] ?? null;
        if (!empty($_FILES['payment_proof']) && ($_FILES['payment_proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $newProof = Upload::saveImage($_FILES['payment_proof'], 'proof_');
            if ($proofPath) {
                Upload::deleteImage((string) $proofPath);
            }
            $proofPath = $newProof;
        }

        $nextStatus = $payMethod === 'QRIS' ? 'Menunggu Konfirmasi' : 'Menunggu Pembayaran Tunai';
        $upd = $pdo->prepare('UPDATE orders SET payment_method = ?, payment_status = ?, payment_proof_path = ? WHERE id = ?');
        $upd->execute([$payMethod, $nextStatus, $proofPath, $orderId]);

        $stmt->execute([$orderId]);
        $hydrated = Helpers::hydrateOrders($pdo, [$stmt->fetch()]);
        Response::ok(['order' => $hydrated[0], 'message' => 'Pembayaran tercatat.']);
    }

    if ($action === 'mark_seen') {
        $orderId = (int) ($in['order_id'] ?? 0);
        if ($orderId <= 0) {
            Response::error('ID pesanan tidak valid.', 422);
        }
        $stmt = $pdo->prepare('SELECT session_token FROM orders WHERE id = ?');
        $stmt->execute([$orderId]);
        $token = $stmt->fetchColumn();
        if ($token === false) {
            Response::error('Pesanan tidak ditemukan.', 404);
        }

        $user = Auth::currentUser();
        $isStaff = $user && in_array($user['role'], ['admin', 'dapur'], true);
        if (!$isStaff && $token !== $customerToken) {
            Response::error('Akses ditolak.', 403);
        }

        $upd = $pdo->prepare('UPDATE orders SET customer_seen = 1 WHERE id = ?');
        $upd->execute([$orderId]);
        Response::ok(['id' => $orderId]);
    }

    if ($action === 'kitchen_next') {
        Auth::requireRole(['dapur', 'admin']);
        $orderId = (int) ($in['order_id'] ?? 0);
        if ($orderId <= 0) {
            Response::error('ID pesanan tidak valid.', 422);
        }
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            Response::error('Pesanan tidak ditemukan.', 404);
        }

        $cur = (int) $order['kitchen_status'];
        $next = isset($in['target_status']) ? (int) $in['target_status'] : min(3, $cur + 1);
        if ($next < 0 || $next > 3) {
            Response::error('Status dapur tidak valid.', 422);
        }

        $upd = $pdo->prepare('UPDATE orders SET kitchen_status = ? WHERE id = ?');
        $upd->execute([$next, $orderId]);

        $stmt->execute([$orderId]);
        $hydrated = Helpers::hydrateOrders($pdo, [$stmt->fetch()]);
        Response::ok([
            'order'   => $hydrated[0],
            'message' => $next === 2 ? 'Pesanan siap! Notifikasi dikirim ke pelanggan.' : 'Status dapur diperbarui.',
        ]);
    }

    if ($action === 'confirm_payment') {
        Auth::requireRole(['admin']);
        $orderId = (int) ($in['order_id'] ?? 0);
        $decision = (string) ($in['decision'] ?? '');
        if ($orderId <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
            Response::error('Parameter konfirmasi tidak valid.', 422);
        }

        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            Response::error('Pesanan tidak ditemukan.', 404);
        }

        if ($decision === 'approve') {
            $upd = $pdo->prepare("UPDATE orders SET payment_status = 'Lunas', paid_at = COALESCE(paid_at, NOW()) WHERE id = ?");
            $upd->execute([$orderId]);
            $msg = 'Pembayaran dikonfirmasi Lunas.';
        } else {
            $upd = $pdo->prepare("UPDATE orders SET payment_status = 'Ditolak' WHERE id = ?");
            $upd->execute([$orderId]);
            $msg = 'Pembayaran ditolak.';
        }

        $stmt->execute([$orderId]);
        $hydrated = Helpers::hydrateOrders($pdo, [$stmt->fetch()]);
        Response::ok(['order' => $hydrated[0], 'message' => $msg]);
    }

    Response::error('Aksi tidak dikenal.', 400);
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422);
} catch (Throwable $e) {
    Response::error('Gagal memproses pesanan: ' . $e->getMessage(), 500);
}
