<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\SigningService;

use PDOException;

final class ApiGuard
{
    /**
     * Authenticate signed API request and return installation + decrypted secret.
     * Signature = HMAC-SHA256(secret, installationId|timestamp|nonce|sha256(rawBody))
     */
    public static function authenticate(Request $request): array
    {
        $installationPublicId = (string) ($request->header('X-Installation-Id') ?? '');
        $timestamp = (string) ($request->header('X-Timestamp') ?? '');
        $nonce = (string) ($request->header('X-Nonce') ?? '');
        $signature = (string) ($request->header('X-Signature') ?? '');

        if ($installationPublicId === '' || $timestamp === '' || $nonce === '' || $signature === '') {
            throw new HttpException(401, 'Header autentikasi tidak lengkap.');
        }
        if (!RateLimiter::api('api:' . $installationPublicId . ':' . $request->path(), (int) config('security.api_rate_limit', 120))) {
            throw new HttpException(429, 'Terlalu banyak permintaan. Coba lagi nanti.');
        }
        if (!ctype_digit($timestamp)) {
            throw new HttpException(401, 'Timestamp tidak valid.');
        }
        $tolerance = (int) config('security.api_timestamp_tolerance', 300);
        if (abs(time() - (int) $timestamp) > $tolerance) {
            throw new HttpException(401, 'Timestamp kedaluwarsa.');
        }
        if (!preg_match('/^[A-Za-z0-9_-]{16,100}$/', $nonce)) {
            throw new HttpException(401, 'Nonce tidak valid.');
        }
        $installation = Database::fetch('SELECT * FROM installations WHERE installation_id = ? AND deleted_at IS NULL AND status = ?', [$installationPublicId, 'active']);
        if (!$installation) {
            throw new HttpException(401, 'Instalasi tidak dikenali.');
        }
        $secret = $installation['api_secret_encrypted'] ? Crypto::decrypt((string) $installation['api_secret_encrypted']) : null;
        if (!$secret) {
            throw new HttpException(401, 'Instalasi belum diaktivasi.');
        }
        $canonical = $installationPublicId . '|' . $timestamp . '|' . $nonce . '|' . hash('sha256', $request->rawBody());
        $expected = hash_hmac('sha256', $canonical, $secret);
        if (!hash_equals($expected, $signature)) {
            throw new HttpException(401, 'Signature tidak valid.');
        }
        try {
            Database::insert('api_nonces', [
                'nonce' => $nonce,
                'installation_id' => $installationPublicId,
                'expires_at' => date('Y-m-d H:i:s', time() + 600),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (PDOException) {
            throw new HttpException(409, 'Nonce sudah digunakan (replay terdeteksi).');
        }
        if (random_int(1, 30) === 1) {
            Database::query('DELETE FROM api_nonces WHERE expires_at < NOW()');
        }
        $license = Database::fetch(
            'SELECT * FROM licenses WHERE installation_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1',
            [(int) $installation['id']]
        );
        return ['installation' => $installation, 'license' => $license, 'secret' => $secret];
    }

    public static function signedJson(array $data, string $secret, int $status = 200): never
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $signature = hash_hmac('sha256', $body, $secret);
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Signature-Response: ' . $signature);
        // Ed25519 signature allows clients to verify before they know the HMAC secret (e.g. activation).
        if (SigningService::isConfigured(SigningService::LICENSE)) {
            header('X-Signature-Ed25519: ' . SigningService::sign($body, SigningService::LICENSE));
            header('X-Signature-Key-Id: ' . SigningService::keyId(SigningService::LICENSE));
            header('X-Signature-Algorithm: ed25519');
        }
        header('X-Content-Type-Options: nosniff');
        echo $body;
        exit;
    }

    public static function rotateSecret(int $installationId): string
    {
        $secret = bin2hex(random_bytes(32));
        Database::update('installations', [
            'api_secret_encrypted' => Crypto::encrypt($secret),
            'api_secret_rotated_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$installationId]);
        return $secret;
    }
}
