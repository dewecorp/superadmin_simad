<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Ed25519 signing for release packages and perpetual license tokens.
 *
 * Private keys never leave storage/keys and are never sent to clients.
 * Public keys are published in config/signing_public_keys.php so both the
 * Superadmin and every SIMAD installation can verify offline.
 */
final class SigningService
{
    public const RELEASE = 'release';
    public const LICENSE = 'license';

    private static array $cache = [];

    public static function purposeKeyId(string $purpose): string
    {
        return $purpose === self::LICENSE ? 'simad-license-v1' : 'simad-release-v1';
    }

    public static function keyDirectory(): string
    {
        return SBM_STORAGE . DIRECTORY_SEPARATOR . 'keys';
    }

    public static function privateKeyPath(string $purpose): string
    {
        return self::keyDirectory() . DIRECTORY_SEPARATOR . ($purpose === self::LICENSE ? 'license' : 'release') . '_ed25519.json';
    }

    public static function isConfigured(string $purpose): bool
    {
        $path = self::privateKeyPath($purpose);
        if (!is_file($path)) {
            return false;
        }
        $data = json_decode((string) @file_get_contents($path), true);
        return is_array($data) && !empty($data['public']) && !empty($data['secret']);
    }

    public static function publicKeysFile(): string
    {
        return SBM_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'signing_public_keys.php';
    }

    /**
     * @return array{key_id:string,public:string,secret:string}
     */
    public static function keyPair(string $purpose, bool $create = true): array
    {
        if (isset(self::$cache[$purpose])) {
            return self::$cache[$purpose];
        }
        $path = self::privateKeyPath($purpose);
        if (is_file($path)) {
            $data = json_decode((string) file_get_contents($path), true);
            if (is_array($data) && !empty($data['public']) && !empty($data['secret'])) {
                return self::$cache[$purpose] = [
                    'key_id' => (string) ($data['key_id'] ?? self::purposeKeyId($purpose)),
                    'public' => (string) $data['public'],
                    'secret' => (string) $data['secret'],
                ];
            }
        }
        if (!$create) {
            throw new \RuntimeException('Kunci penandatangan ' . $purpose . ' belum tersedia. Jalankan: php scripts/generate_signing_keys.php');
        }
        return self::$cache[$purpose] = self::generateKeyPair($purpose);
    }

    /**
     * @return array{key_id:string,public:string,secret:string}
     */
    public static function generateKeyPair(string $purpose): array
    {
        if (!function_exists('sodium_crypto_sign_keypair')) {
            throw new \RuntimeException('Ekstensi sodium wajib aktif untuk penandatanganan Ed25519.');
        }
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        $keyId = self::purposeKeyId($purpose);
        $payload = [
            'key_id' => $keyId,
            'purpose' => $purpose,
            'public' => base64_encode($public),
            'secret' => base64_encode($secret),
            'created_at' => date(DATE_ATOM),
        ];
        $dir = self::keyDirectory();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Tidak dapat membuat direktori kunci: ' . $dir);
        }
        file_put_contents(self::privateKeyPath($purpose), json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @chmod(self::privateKeyPath($purpose), 0600);
        self::publishPublicKey($keyId, base64_encode($public));
        self::$cache[$purpose] = ['key_id' => $keyId, 'public' => base64_encode($public), 'secret' => base64_encode($secret)];
        return self::$cache[$purpose];
    }

    public static function publishPublicKey(string $keyId, string $publicBase64): void
    {
        $file = self::publicKeysFile();
        $keys = is_file($file) ? (include $file) : [];
        if (!is_array($keys)) {
            $keys = [];
        }
        $keys[$keyId] = $publicBase64;
        $export = "<?php\n\n// Public keys for offline signature verification. Safe to distribute.\nreturn " . var_export($keys, true) . ";\n";
        file_put_contents($file, $export);
    }

    public static function publicKey(string $purpose): string
    {
        return self::keyPair($purpose)['public'];
    }

    public static function keyId(string $purpose): string
    {
        return self::keyPair($purpose)['key_id'];
    }

    public static function sign(string $payload, string $purpose, string $keyId = ''): string
    {
        $pair = self::keyPair($purpose);
        $secret = base64_decode($pair['secret'], true);
        if ($secret === false) {
            throw new \RuntimeException('Kunci privat tidak valid.');
        }
        return base64_encode(sodium_crypto_sign_detached($payload, $secret));
    }

    public static function signFile(string $path, string $purpose): string
    {
        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            throw new \RuntimeException('Gagal menghitung checksum file rilis.');
        }
        return self::sign($hash, $purpose);
    }

    public static function verify(string $payload, string $signature, string $purpose, ?string $keyId = null): bool
    {
        $publicBase64 = self::resolvePublicKey($purpose, $keyId);
        if ($publicBase64 === null) {
            return false;
        }
        $public = base64_decode($publicBase64, true);
        $signatureBytes = base64_decode($signature, true);
        if ($public === false || $signatureBytes === false || strlen($signatureBytes) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }
        return sodium_crypto_sign_verify_detached($signatureBytes, $payload, $public);
    }

    public static function verifyFile(string $path, string $signature, string $purpose, ?string $keyId = null): bool
    {
        $hash = hash_file('sha256', $path);
        return $hash !== false && self::verify($hash, $signature, $purpose, $keyId);
    }

    public static function resolvePublicKey(string $purpose, ?string $keyId = null): ?string
    {
        $file = self::publicKeysFile();
        $keys = is_file($file) ? (include $file) : [];
        if (!is_array($keys)) {
            $keys = [];
        }
        $keyId = $keyId ?: self::purposeKeyId($purpose);
        if (!empty($keys[$keyId])) {
            return (string) $keys[$keyId];
        }
        // Local fallback: derive the public key from our own private key.
        $path = self::privateKeyPath($purpose);
        if (is_file($path)) {
            $data = json_decode((string) file_get_contents($path), true);
            if (is_array($data) && !empty($data['public'])) {
                return (string) $data['public'];
            }
        }
        return null;
    }

    public static function canonical(array $payload): string
    {
        $normalize = static function ($value) use (&$normalize) {
            if (is_array($value)) {
                $isList = array_is_list($value);
                if (!$isList) {
                    ksort($value);
                }
                $value = array_map($normalize, $value);
                return $isList ? array_values($value) : $value;
            }
            if (is_bool($value)) {
                return $value ? 'true' : 'false';
            }
            if ($value === null) {
                return 'null';
            }
            return is_scalar($value) ? (string) $value : $value;
        };
        return json_encode($normalize($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }
}
