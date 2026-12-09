<?php
declare(strict_types=1);

/**
 * Manajemen autentikasi sesi staff, proteksi CSRF, dan token pelanggan.
 */
final class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (!headers_sent()) {
            session_name('MIMI_SESSID');
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
        }
        return (string) $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(): void
    {
        $method = Response::method();
        if ($method === 'GET' || $method === 'HEAD' || $method === 'OPTIONS') {
            return;
        }

        self::startSession();
        $expected = $_SESSION['csrf_token'] ?? '';
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '');

        if ($expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
            Response::error('Sesi kedaluwarsa atau token keamanan tidak valid. Muat ulang halaman.', 403);
        }
    }

    /**
     * Mengambil atau membuat token anonim browser pelanggan untuk riwayat pesanan.
     */
    public static function customerToken(): string
    {
        $cookieName = 'mimi_cust_token';
        $existing = $_COOKIE[$cookieName] ?? '';
        if (is_string($existing) && preg_match('/^[a-f0-9]{32,64}$/', $existing)) {
            return $existing;
        }

        $token = bin2hex(random_bytes(16));
        if (!headers_sent()) {
            setcookie($cookieName, $token, [
                'expires'  => time() + (86400 * 30),
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE[$cookieName] = $token;
        return $token;
    }

    public static function currentUser(): ?array
    {
        self::startSession();
        $user = $_SESSION['user'] ?? null;
        return is_array($user) ? $user : null;
    }

    public static function verifyPassword(string $input, string $stored): bool
    {
        if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$2a$')) {
            return password_verify($input, $stored);
        }
        return hash_equals($stored, $input);
    }

    public static function attemptLogin(PDO $pdo, string $username, string $password): ?array
    {
        $stmt = $pdo->prepare('SELECT id, username, password, role, display_name FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $row = $stmt->fetch();

        if (!$row || !self::verifyPassword($password, (string) $row['password'])) {
            return null;
        }

        self::startSession();
        if (!headers_sent()) {
            session_regenerate_id(true);
        }

        $user = [
            'id'           => (int) $row['id'],
            'username'     => (string) $row['username'],
            'role'         => (string) $row['role'],
            'display_name' => (string) $row['display_name'],
        ];
        $_SESSION['user'] = $user;
        return $user;
    }

    public static function logout(): void
    {
        self::startSession();
        unset($_SESSION['user']);
        if (!headers_sent()) {
            session_regenerate_id(true);
        }
    }

    /**
     * Memastikan pengguna memiliki salah satu role yang diizinkan.
     *
     * @param string[] $allowedRoles
     */
    public static function requireRole(array $allowedRoles): array
    {
        $user = self::currentUser();
        if (!$user) {
            Response::error('Silakan login terlebih dahulu.', 401);
        }
        if (!in_array($user['role'], $allowedRoles, true)) {
            Response::error('Anda tidak memiliki izin untuk aksi ini.', 403);
        }
        return $user;
    }
}
