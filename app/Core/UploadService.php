<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class UploadService
{
    /**
     * Securely store an uploaded file under storage/private/<directory>.
     * Returns metadata for database storage.
     */
    public static function store(?array $file, string $directory, array $allowedMimes, ?int $maxBytes = null): array
    {
        if (!$file || !isset($file['error']) || is_array($file['error'])) {
            throw new RuntimeException('File upload tidak valid.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload gagal (kode ' . $file['error'] . ').');
        }
        $maxBytes ??= (int) config('uploads.max_bytes', 5 * 1024 * 1024);
        if ((int) $file['size'] <= 0 || (int) $file['size'] > $maxBytes) {
            throw new RuntimeException('Ukuran file melebihi batas ' . round($maxBytes / 1048576, 1) . ' MB.');
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Sumber file tidak valid.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($file['tmp_name']);
        if (!in_array($mime, $allowedMimes, true)) {
            throw new RuntimeException('Tipe file tidak diizinkan: ' . $mime);
        }
        $extensions = [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            'application/pdf' => 'pdf', 'application/zip' => 'zip',
            'application/x-zip-compressed' => 'zip', 'application/octet-stream' => 'zip',
            'text/plain' => 'txt',
        ];
        $extension = $extensions[$mime] ?? 'bin';
        $relativeDir = trim(str_replace(['..', '\\'], ['', '/'], $directory), '/');
        $absoluteDir = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
        if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) {
            throw new RuntimeException('Folder penyimpanan tidak dapat dibuat.');
        }
        $name = date('Ymd') . '_' . bin2hex(random_bytes(12)) . '.' . $extension;
        $absolute = $absoluteDir . DIRECTORY_SEPARATOR . $name;
        if (!move_uploaded_file($file['tmp_name'], $absolute)) {
            throw new RuntimeException('File gagal disimpan.');
        }
        @chmod($absolute, 0640);
        return [
            'file_path' => $relativeDir . '/' . $name,
            'original_name' => mb_substr((string) ($file['name'] ?? 'file'), 0, 255),
            'mime_type' => $mime,
            'size_bytes' => (int) $file['size'],
        ];
    }

    public static function delete(?string $relativePath): void
    {
        if (!$relativePath) return;
        $clean = str_replace(['..', '\\'], ['', '/'], $relativePath);
        $absolute = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (is_file($absolute)) {
            @unlink($absolute);
        }
    }

    public static function serve(string $relativePath, string $downloadName, string $mime): never
    {
        $clean = str_replace(['..', '\\'], ['', '/'], $relativePath);
        $absolute = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (!is_file($absolute)) {
            throw new HttpException(404, 'File tidak ditemukan.');
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($absolute));
        header('Content-Disposition: ' . (str_starts_with($mime, 'image/') || $mime === 'application/pdf' ? 'inline' : 'attachment') . '; filename="' . addslashes(basename($downloadName)) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($absolute);
        exit;
    }
}
