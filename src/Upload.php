<?php
declare(strict_types=1);

/**
 * Penanganan upload gambar menu dan add-on secara aman.
 */
final class Upload
{
    private const MAX_BYTES = 2 * 1024 * 1024; // 2 MB
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    public static function saveImage(?array $file, string $prefix = 'item_'): ?string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Upload gambar gagal (kode ' . (int) $file['error'] . ').');
        }

        if (($file['size'] ?? 0) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Ukuran gambar maksimal 2 MB.');
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new InvalidArgumentException('File upload tidak valid.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        if (!isset(self::ALLOWED_MIMES[$mime])) {
            throw new InvalidArgumentException('Format gambar harus JPG, PNG, WebP, atau GIF.');
        }

        $ext = self::ALLOWED_MIMES[$mime];
        $dir = __DIR__ . '/../assets/uploads';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Gagal membuat folder uploads.');
        }

        $safePrefix = preg_replace('/[^a-zA-Z0-9_]/', '', $prefix) ?: 'item_';
        $filename = $safePrefix . bin2hex(random_bytes(8)) . '.' . $ext;
        $target = $dir . '/' . $filename;
        if (!move_uploaded_file($tmp, $target)) {
            throw new RuntimeException('Gagal menyimpan gambar.');
        }

        return 'assets/uploads/' . $filename;
    }

    public static function deleteImage(?string $relativePath): void
    {
        if (!$relativePath || !str_starts_with($relativePath, 'assets/uploads/')) {
            return;
        }
        $fullPath = realpath(__DIR__ . '/../' . $relativePath);
        $uploadsRoot = realpath(__DIR__ . '/../assets/uploads');
        if ($fullPath && $uploadsRoot && str_starts_with($fullPath, $uploadsRoot) && is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
