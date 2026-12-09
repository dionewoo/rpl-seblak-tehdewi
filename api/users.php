<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

try {
    $pdo = Database::pdo();
    $currentAdmin = Auth::requireRole(['admin']);
    $method = Response::method();

    if ($method === 'GET') {
        $users = $pdo->query('SELECT id, username, role, display_name, created_at FROM users ORDER BY id ASC')->fetchAll();
        foreach ($users as &$u) {
            $u['id'] = (int) $u['id'];
        }
        unset($u);
        Response::ok(['users' => $users]);
    }

    if ($method !== 'POST') {
        Response::error('Method tidak diizinkan.', 405);
    }

    Auth::verifyCsrf();
    $in = Response::input();
    $action = (string) ($in['action'] ?? 'create');

    if ($action === 'create') {
        $username = strtolower(trim((string) ($in['username'] ?? '')));
        $displayName = trim((string) ($in['display_name'] ?? ''));
        $role = (string) ($in['role'] ?? 'dapur');
        $password = (string) ($in['password'] ?? '');

        if (!preg_match('/^[a-z0-9_.-]{3,30}$/', $username)) {
            Response::error('Username harus 3-30 karakter (huruf kecil, angka, titik, underscore, atau strip).', 422);
        }
        if ($displayName === '') {
            Response::error('Nama tampilan wajib diisi.', 422);
        }
        if (!in_array($role, ['dapur', 'admin'], true)) {
            Response::error('Role tidak valid.', 422);
        }
        if (strlen($password) < 4) {
            Response::error('Password minimal 4 karakter.', 422);
        }

        $chk = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $chk->execute([$username]);
        if ($chk->fetchColumn() !== false) {
            Response::error('Username sudah dipakai.', 422);
        }

        $ins = $pdo->prepare('INSERT INTO users (username, password, role, display_name) VALUES (?, ?, ?, ?)');
        $ins->execute([$username, $password, $role, $displayName]);

        Response::ok(['id' => (int) $pdo->lastInsertId(), 'message' => 'Akun staff berhasil ditambahkan.'], 201);
    }

    if ($action === 'reset_password') {
        $id = (int) ($in['id'] ?? 0);
        $newPass = (string) ($in['password'] ?? '');
        if ($id <= 0 || strlen($newPass) < 4) {
            Response::error('ID tidak valid atau password baru minimal 4 karakter.', 422);
        }

        $upd = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $upd->execute([$newPass, $id]);

        Response::ok(['message' => 'Password staff berhasil diperbarui.']);
    }

    if ($action === 'delete') {
        $id = (int) ($in['id'] ?? 0);
        if ($id <= 0) {
            Response::error('ID tidak valid.', 422);
        }
        if ($id === (int) $currentAdmin['id']) {
            Response::error('Tidak dapat menghapus akun yang sedang digunakan.', 422);
        }
        $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $del->execute([$id]);
        Response::ok(['message' => 'Akun staff berhasil dihapus.']);
    }

    Response::error('Aksi tidak dikenal.', 400);
} catch (Throwable $e) {
    Response::error('Gagal memproses akun staff: ' . $e->getMessage(), 500);
}
