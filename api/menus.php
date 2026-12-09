<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

try {
    $pdo = Database::pdo();
    $method = Response::method();

    if ($method === 'GET') {
        $activeOnly = !empty($_GET['active_only']);
        $menuWhere = $activeOnly ? 'WHERE is_active = 1' : '';
        $addonWhere = $activeOnly ? 'WHERE is_active = 1' : '';

        $menus = $pdo->query("SELECT * FROM menus {$menuWhere} ORDER BY sort_order ASC, id ASC")->fetchAll();
        $addons = $pdo->query("SELECT * FROM addons {$addonWhere} ORDER BY id ASC")->fetchAll();

        foreach ($menus as &$m) {
            $m['id'] = (int) $m['id'];
            $m['price'] = (int) $m['price'];
            $m['is_active'] = (int) $m['is_active'];
            $m['sort_order'] = (int) $m['sort_order'];
        }
        unset($m);

        foreach ($addons as &$a) {
            $a['id'] = (int) $a['id'];
            $a['price'] = (int) $a['price'];
            $a['is_active'] = (int) $a['is_active'];
        }
        unset($a);

        Response::ok([
            'menus'  => $menus,
            'addons' => $addons,
        ]);
    }

    Auth::verifyCsrf();
    Auth::requireRole(['admin']);

    $in = Response::input();
    $type = (string) ($in['type'] ?? $_GET['type'] ?? 'menus');
    if (!in_array($type, ['menus', 'addons'], true)) {
        Response::error('Tipe item tidak valid (gunakan menus atau addons).', 422);
    }

    $table = $type;
    $action = (string) ($in['action'] ?? match ($method) {
        'POST'   => 'create',
        'PUT', 'PATCH' => 'update',
        'DELETE' => 'delete',
        default  => '',
    });

    if ($action === 'toggle') {
        $id = (int) ($in['id'] ?? 0);
        if ($id <= 0) {
            Response::error('ID item tidak valid.', 422);
        }
        $stmt = $pdo->prepare("SELECT is_active FROM {$table} WHERE id = ?");
        $stmt->execute([$id]);
        $cur = $stmt->fetchColumn();
        if ($cur === false) {
            Response::error('Item tidak ditemukan.', 404);
        }
        $next = ((int) $cur) === 1 ? 0 : 1;
        $upd = $pdo->prepare("UPDATE {$table} SET is_active = ? WHERE id = ?");
        $upd->execute([$next, $id]);
        Response::ok(['id' => $id, 'is_active' => $next]);
    }

    if ($action === 'delete') {
        $id = (int) ($in['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::error('ID item tidak valid.', 422);
        }
        $stmt = $pdo->prepare("SELECT image_path FROM {$table} WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            Response::error('Item tidak ditemukan.', 404);
        }

        $del = $pdo->prepare("DELETE FROM {$table} WHERE id = ?");
        $del->execute([$id]);
        Upload::deleteImage($row['image_path'] ?? null);

        Response::ok(['message' => 'Item berhasil dihapus.']);
    }

    if ($action === 'create' || $action === 'update') {
        $id = (int) ($in['id'] ?? 0);
        $name = trim((string) ($in['name'] ?? ''));
        $price = (int) ($in['price'] ?? 0);
        $emoji = trim((string) ($in['emoji'] ?? ($type === 'menus' ? '🍲' : '✨')));
        $isActive = isset($in['is_active']) ? ((int) $in['is_active'] ? 1 : 0) : 1;

        if ($name === '' || $price <= 0) {
            Response::error('Nama wajib diisi dan harga harus lebih dari Rp0.', 422);
        }
        if ($emoji === '') {
            $emoji = $type === 'menus' ? '🍲' : '✨';
        }

        $uploadedPath = null;
        if (!empty($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadedPath = Upload::saveImage($_FILES['image']);
        }
        $removeImage = !empty($in['remove_image']);

        if ($action === 'create') {
            if ($type === 'menus') {
                $desc = trim((string) ($in['description'] ?? 'Menu spesial Seblak Teh Dewi'));
                $cat = trim((string) ($in['category'] ?? 'Seblak')) ?: 'Seblak';
                $sort = (int) ($in['sort_order'] ?? 0);
                $stmt = $pdo->prepare(
                    'INSERT INTO menus (name, description, price, category, emoji, image_path, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$name, $desc, $price, $cat, $emoji, $uploadedPath, $isActive, $sort]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO addons (name, price, emoji, image_path, is_active) VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([$name, $price, $emoji, $uploadedPath, $isActive]);
            }
            Response::ok(['id' => (int) $pdo->lastInsertId(), 'message' => 'Item berhasil ditambahkan.'], 201);
        }

        // Update existing item
        if ($id <= 0) {
            Response::error('ID item wajib disertakan untuk update.', 422);
        }

        $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = ?");
        $stmt->execute([$id]);
        $existing = $stmt->fetch();
        if (!$existing) {
            Response::error('Item tidak ditemukan.', 404);
        }

        $finalImage = $existing['image_path'];
        if ($uploadedPath !== null) {
            Upload::deleteImage($existing['image_path']);
            $finalImage = $uploadedPath;
        } elseif ($removeImage) {
            Upload::deleteImage($existing['image_path']);
            $finalImage = null;
        }

        if ($type === 'menus') {
            $desc = trim((string) ($in['description'] ?? $existing['description']));
            $cat = trim((string) ($in['category'] ?? $existing['category'])) ?: 'Seblak';
            $sort = isset($in['sort_order']) ? (int) $in['sort_order'] : (int) $existing['sort_order'];
            $upd = $pdo->prepare(
                'UPDATE menus SET name = ?, description = ?, price = ?, category = ?, emoji = ?, image_path = ?, is_active = ?, sort_order = ? WHERE id = ?'
            );
            $upd->execute([$name, $desc, $price, $cat, $emoji, $finalImage, $isActive, $sort, $id]);
        } else {
            $upd = $pdo->prepare(
                'UPDATE addons SET name = ?, price = ?, emoji = ?, image_path = ?, is_active = ? WHERE id = ?'
            );
            $upd->execute([$name, $price, $emoji, $finalImage, $isActive, $id]);
        }

        Response::ok(['id' => $id, 'message' => 'Perubahan berhasil disimpan.']);
    }

    Response::error('Aksi tidak dikenal.', 400);
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422);
} catch (Throwable $e) {
    Response::error('Gagal memproses menu: ' . $e->getMessage(), 500);
}
