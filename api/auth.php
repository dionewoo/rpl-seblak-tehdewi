<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

try {
    $pdo = Database::pdo();
    $settings = Helpers::getSettings($pdo);
    Helpers::applyTimezone($settings);
    Auth::startSession();
    Auth::customerToken();

    $method = Response::method();
    if ($method === 'GET') {
        Response::ok([
            'user'       => Auth::currentUser(),
            'csrf_token' => Auth::csrfToken(),
            'settings'   => $settings,
        ]);
    }

    if ($method !== 'POST') {
        Response::error('Method tidak diizinkan.', 405);
    }

    Auth::verifyCsrf();
    $in = Response::input();
    $action = (string) ($in['action'] ?? 'login');

    if ($action === 'login') {
        $username = trim((string) ($in['username'] ?? ''));
        $password = (string) ($in['password'] ?? '');
        if ($username === '' || $password === '') {
            Response::error('Username dan password wajib diisi.', 422);
        }

        $user = Auth::attemptLogin($pdo, $username, $password);
        if (!$user) {
            Response::error('Username atau password salah.', 401);
        }

        Response::ok([
            'user'       => $user,
            'csrf_token' => Auth::csrfToken(),
            'message'    => 'Berhasil masuk!',
        ]);
    }

    if ($action === 'logout') {
        Auth::logout();
        Response::ok([
            'user'       => null,
            'csrf_token' => Auth::csrfToken(),
            'message'    => 'Berhasil keluar.',
        ]);
    }

    if ($action === 'change_password') {
        $current = Auth::requireRole(['dapur', 'admin']);
        $oldPass = (string) ($in['old_password'] ?? '');
        $newPass = (string) ($in['new_password'] ?? '');

        if ($oldPass === '' || strlen($newPass) < 4) {
            Response::error('Password lama wajib diisi dan password baru minimal 4 karakter.', 422);
        }

        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ?');
        $stmt->execute([$current['id']]);
        $stored = (string) $stmt->fetchColumn();

        if (!Auth::verifyPassword($oldPass, $stored)) {
            Response::error('Password lama tidak sesuai.', 401);
        }

        $upd = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $upd->execute([$newPass, $current['id']]);

        Response::ok(['message' => 'Password berhasil diperbarui.']);
    }

    Response::error('Aksi tidak dikenal.', 400);
} catch (Throwable $e) {
    Response::error('Terjadi kesalahan server: ' . $e->getMessage(), 500);
}
