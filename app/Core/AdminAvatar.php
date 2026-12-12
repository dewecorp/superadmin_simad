<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class AdminAvatar
{
    public const MAX_BYTES = 2_097_152;
    private const MAX_DIMENSION = 2048;
    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public static function url(?array $admin): ?string
    {
        if (!$admin || empty($admin['avatar_path'])) {
            return null;
        }
        $path = self::absolute((string) $admin['avatar_path']);
        if ($path === '' || !is_file($path)) {
            return null;
        }
        return url('/admin-avatar/' . (int) $admin['id'] . '?v=' . (string) filemtime($path) . '-' . (string) filesize($path));
    }

    public static function store(?array $file, ?string $previousPath = null): string
    {
        if (!$file || !isset($file['error']) || is_array($file['error'])) {
            throw new RuntimeException('Pilih foto profil yang valid.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload foto gagal (kode ' . $file['error'] . ').');
        }
        if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > self::MAX_BYTES) {
            throw new RuntimeException('Ukuran foto maksimal 2 MB.');
        }
        if (!is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw new RuntimeException('Sumber foto tidak valid.');
        }

        $info = @getimagesize($file['tmp_name']);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!$info || !in_array($mime, self::MIMES, true)) {
            throw new RuntimeException('Foto harus berupa JPG, PNG, atau WEBP.');
        }
        if (($info[0] ?? 0) > self::MAX_DIMENSION || ($info[1] ?? 0) > self::MAX_DIMENSION) {
            throw new RuntimeException('Dimensi foto maksimal 2048 × 2048 piksel.');
        }

        $directory = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'admin-avatars';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Folder foto profil tidak dapat dibuat.');
        }
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $name = bin2hex(random_bytes(20)) . '.' . $extension;
        $destination = $directory . DIRECTORY_SEPARATOR . $name;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new RuntimeException('Foto profil gagal disimpan.');
        }
        @chmod($destination, 0640);

        if ($previousPath !== null && $previousPath !== '') {
            self::delete($previousPath);
        }
        return 'admin-avatars/' . $name;
    }

    public static function delete(?string $relative): void
    {
        if (!$relative || !preg_match('/^admin-avatars\/[a-f0-9]{40}\.(?:jpg|png|webp)$/', $relative)) {
            return;
        }
        $file = self::absolute($relative);
        if ($file !== '' && is_file($file)) {
            @unlink($file);
        }
    }

    public static function serve(string $id): never
    {
        $admin = Database::fetch('SELECT avatar_path FROM admins WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$admin || empty($admin['avatar_path'])) {
            throw new HttpException(404, 'Foto profil tidak ditemukan.');
        }
        $file = self::absolute((string) $admin['avatar_path']);
        if ($file === '' || !is_file($file)) {
            throw new HttpException(404, 'Foto profil tidak ditemukan.');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        if (!in_array($mime, self::MIMES, true)) {
            throw new HttpException(404, 'Foto profil tidak valid.');
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($file));
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="avatar.' . pathinfo($file, PATHINFO_EXTENSION) . '"');
        readfile($file);
        exit;
    }

    private static function absolute(string $relative): string
    {
        if (!preg_match('/^admin-avatars\/([a-f0-9]{40})\.(jpg|png|webp)$/', $relative, $matches)) {
            return '';
        }
        return SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'admin-avatars' . DIRECTORY_SEPARATOR . $matches[1] . '.' . $matches[2];
    }
}
