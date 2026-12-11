<?php

declare(strict_types=1);

namespace App\Core;

final class Crypto
{
    private static function key(): string
    {
        $configured = (string) config('app.key', '');
        if ($configured === '') {
            throw new \RuntimeException('APP_KEY belum diatur di .env.');
        }
        return hash('sha256', $configured, true);
    }

    public static function encrypt(string $plaintext): string
    {
        $cipher = 'aes-256-gcm';
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, $cipher, self::key(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ciphertext === false) {
            throw new \RuntimeException('Enkripsi gagal.');
        }
        return base64_encode($iv . $tag . $ciphertext);
    }

    public static function decrypt(string $payload): ?string
    {
        $raw = base64_decode($payload, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);
        $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? null : $plain;
    }
}
