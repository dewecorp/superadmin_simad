<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class BrandingLogo
{
    private const KEY = 'business_logo';
    private const DIRECTORY = 'branding';
    private const MAX_BYTES = 2_097_152;
    private const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/x-icon', 'image/vnd.microsoft.icon'];

    public static function url(): ?string
    {
        $path = (string) Settings::get(self::KEY, '');
        if ($path === '') {
            return null;
        }
        $file = self::absolutePath($path);
        if (!is_file($file)) {
            return null;
        }
        return url('/branding-logo?v=' . (string) filemtime($file) . '-' . (string) filesize($file));
    }

    public static function displayUrl(): string
    {
        return self::url() ?? asset('images/logo-512.png');
    }

    public static function replace(?array $file, ?int $adminId): void
    {
        if (!$file || !isset($file['error']) || is_array($file['error'])) {
            throw new RuntimeException('Pilih file logo yang valid.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload logo gagal (kode ' . $file['error'] . ').');
        }
        if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > self::MAX_BYTES) {
            throw new RuntimeException('Ukuran logo maksimal 2 MB.');
        }
        if (!is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw new RuntimeException('Sumber file logo tidak valid.');
        }

        $info = @getimagesize($file['tmp_name']);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!$info || !in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new RuntimeException('Logo harus berupa gambar PNG, JPG, WEBP, atau ICO.');
        }
        if (($info[0] ?? 0) > 4096 || ($info[1] ?? 0) > 4096) {
            throw new RuntimeException('Dimensi logo maksimal 4096 × 4096 piksel.');
        }

        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/x-icon' => 'ico',
            'image/vnd.microsoft.icon' => 'ico',
        ];
        $extension = $extensions[$mime];
        $relative = self::DIRECTORY . '/logo.' . $extension;
        $directory = SBM_ROOT . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . self::DIRECTORY;
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Folder logo tidak dapat dibuat.');
        }
        $destination = $directory . DIRECTORY_SEPARATOR . 'logo.' . $extension;
        $pendingName = 'pending_' . bin2hex(random_bytes(8)) . '.' . $extension;
        $pending = $directory . DIRECTORY_SEPARATOR . $pendingName;
        $relativePending = self::DIRECTORY . '/' . $pendingName;
        if (!move_uploaded_file($file['tmp_name'], $pending)) {
            throw new RuntimeException('Logo gagal disimpan.');
        }
        @chmod($pending, 0644);

        $previous = (string) Settings::get(self::KEY, '');
        try {
            Settings::set(self::KEY, $relativePending, $adminId);
        } catch (\Throwable $e) {
            @unlink($pending);
            throw $e;
        }
        if (DIRECTORY_SEPARATOR === '\\' && is_file($destination)) {
            @unlink($destination);
        }
        if (!@rename($pending, $destination)) {
            Settings::set(self::KEY, $relativePending, $adminId);
            throw new RuntimeException('Logo gagal diterapkan.');
        }
        Settings::set(self::KEY, $relative, $adminId);
        @unlink($pending);
        if ($previous !== '' && $previous !== $relative) {
            $old = self::absolutePath($previous);
            if (is_file($old)) {
                @unlink($old);
            }
        }
    }

    public static function remove(?int $adminId): void
    {
        $previous = (string) Settings::get(self::KEY, '');
        Settings::set(self::KEY, null, $adminId);
        if ($previous !== '') {
            $old = self::absolutePath($previous);
            if (is_file($old)) {
                @unlink($old);
            }
        }
    }

    public static function serve(): never
    {
        $path = (string) Settings::get(self::KEY, '');
        if ($path === '') {
            throw new HttpException(404, 'Logo belum diunggah.');
        }
        $file = self::absolutePath($path);
        if (!is_file($file)) {
            throw new HttpException(404, 'File logo tidak ditemukan.');
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        if (!in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new HttpException(404, 'File logo tidak valid.');
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($file));
        header('Cache-Control: public, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="logo.' . pathinfo($file, PATHINFO_EXTENSION) . '"');
        readfile($file);
        exit;
    }

    private static function absolutePath(string $relative): string
    {
        $name = basename(str_replace('\\', '/', $relative));
        if (!in_array($name, ['logo.jpg', 'logo.png', 'logo.webp', 'logo.ico'], true)) {
            return '';
        }
        return SBM_ROOT . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . self::DIRECTORY . DIRECTORY_SEPARATOR . $name;
    }
}
