<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Ed25519 signing for release packages and perpetual license tokens.
 *
 * Private keys never leave storage/keys and are never sent to clients.
 * Public keys are published in config/signing_public_keys.php so both the
 * Superadmin and every SIMAD installation can verify offline.
 *
 * All Superadmin deployments must use the same canonical keypair. The public
 * halves are pinned in config/signing_keys.php and updates/config are protected
 * from accidental key rotation.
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

    public static function pinnedKeysFile(): string
    {
        return SBM_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'signing_keys.php';
    }

    /**
     * @return array<string,string>
     */
    public static function pinnedPublicKeys(): array
    {
        $file = self::pinnedKeysFile();
        $keys = is_file($file) ? include $file : [];
        return is_array($keys) ? $keys : [];
    }

    public static function pinnedPublicKey(string $purpose): ?string
    {
        $keys = self::pinnedPublicKeys();
        $keyId = self::purposeKeyId($purpose);
        $value = isset($keys[$keyId]) ? trim((string) $keys[$keyId]) : '';
        return $value !== '' ? $value : null;
    }

    public static function isConfigured(string $purpose): bool
    {
        try {
            $pair = self::keyPair($purpose, false);
            return !empty($pair['public']) && !empty($pair['secret']);
        } catch (\Throwable $e) {
            return false;
        }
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

        self::syncPublishedPublicKeys();

        $pinned = self::pinnedPublicKey($purpose);
        $stored = self::loadStoredKeyPair($purpose);
        if ($stored !== null) {
            if (!self::keyPairMatchesPin($stored, $purpose)) {
                throw new \RuntimeException(self::pinMismatchMessage($purpose));
            }
            return self::$cache[$purpose] = $stored;
        }

        if ($pinned !== null) {
            throw new \RuntimeException(
                'Kunci privat kanonik ' . $purpose . ' belum tersedia di ' . self::privateKeyPath($purpose)
                . '. Salin file kunci kanonik dari instalasi Superadmin utama; kunci tidak boleh dibuat ulang.'
            );
        }

        if (!$create) {
            throw new \RuntimeException('Kunci penandatangan ' . $purpose . ' belum tersedia. Jalankan: php scripts/generate_signing_keys.php');
        }
        return self::$cache[$purpose] = self::generateKeyPair($purpose);
    }

    /**
     * @param array{key_id?:string,public?:string,secret?:string} $pair
     */
    public static function keyPairMatchesPin(array $pair, string $purpose): bool
    {
        $pinned = self::pinnedPublicKey($purpose);
        if ($pinned === null) {
            return true;
        }
        $pinnedBytes = base64_decode($pinned, true);
        $pairBytes = base64_decode((string) ($pair['public'] ?? ''), true);
        if ($pinnedBytes === false || $pairBytes === false || strlen($pinnedBytes) !== 32 || strlen($pairBytes) !== 32) {
            return false;
        }
        return hash_equals($pinnedBytes, $pairBytes);
    }

    private static function pinMismatchMessage(string $purpose): string
    {
        return 'Kunci privat ' . $purpose . ' di ' . self::privateKeyPath($purpose)
            . ' tidak cocok dengan kunci publik kanonik di ' . self::pinnedKeysFile()
            . '. Salin file kunci kanonik dari instalasi Superadmin utama; jangan buat kunci baru.';
    }

    /**
     * @return array{key_id:string,public:string,secret:string}|null
     */
    private static function loadStoredKeyPair(string $purpose): ?array
    {
        $expectedKeyId = self::purposeKeyId($purpose);
        $path = self::privateKeyPath($purpose);
        $data = null;

        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }

        if ($data === null) {
            $envName = $purpose === self::LICENSE ? 'SBM_SIGNING_LICENSE_KEY' : 'SBM_SIGNING_RELEASE_KEY';
            $value = getenv($envName);
            if (!is_string($value) || trim($value) === '') {
                return null;
            }
            $value = trim($value);
            if (str_starts_with($value, '{')) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $data = $decoded;
                }
            }
            if ($data === null) {
                $data = [
                    'key_id' => $expectedKeyId,
                    'purpose' => $purpose,
                    'secret' => $value,
                ];
            }
        }

        if (!is_array($data) || empty($data['secret'])) {
            throw new \RuntimeException('File kunci privat ' . $purpose . ' tidak valid: ' . $path);
        }

        $secretBytes = base64_decode(trim((string) $data['secret']), true);
        if ($secretBytes === false || strlen($secretBytes) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new \RuntimeException('Secret key ' . $purpose . ' tidak valid: ' . $path);
        }
        $derivedPublic = function_exists('sodium_crypto_sign_publickey_from_secretkey')
            ? sodium_crypto_sign_publickey_from_secretkey($secretBytes)
            : substr($secretBytes, SODIUM_CRYPTO_SIGN_SEEDBYTES, SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);
        $derivedPublicBase64 = base64_encode($derivedPublic);

        $storedPublic = isset($data['public']) ? trim((string) $data['public']) : '';
        if ($storedPublic !== '' && !hash_equals($storedPublic, $derivedPublicBase64)) {
            throw new \RuntimeException('Public key di file kunci privat ' . $purpose . ' tidak sesuai dengan secret key: ' . $path);
        }

        $keyId = isset($data['key_id']) ? trim((string) $data['key_id']) : $expectedKeyId;
        if ($keyId === '') {
            $keyId = $expectedKeyId;
        }
        if ($keyId !== $expectedKeyId) {
            throw new \RuntimeException('Key ID pada file kunci ' . $purpose . ' tidak valid: ' . $path);
        }

        return [
            'key_id' => $keyId,
            'public' => $derivedPublicBase64,
            'secret' => base64_encode($secretBytes),
        ];
    }

    /**
     * @return array{key_id:string,public:string,secret:string}
     */
    public static function generateKeyPair(string $purpose): array
    {
        if (self::pinnedPublicKey($purpose) !== null) {
            throw new \RuntimeException(
                'Kunci publik ' . $purpose . ' sudah dipatok di ' . self::pinnedKeysFile()
                . '. Pembuatan kunci baru dinonaktifkan agar semua instalasi SIMAD tetap sinkron.'
            );
        }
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
        self::storePinnedPublicKey($keyId, base64_encode($public));
        self::$cache[$purpose] = ['key_id' => $keyId, 'public' => base64_encode($public), 'secret' => base64_encode($secret)];
        return self::$cache[$purpose];
    }

    public static function publishPublicKey(string $keyId, string $publicBase64): void
    {
        $pins = self::pinnedPublicKeys();
        if (isset($pins[$keyId]) && !hash_equals((string) $pins[$keyId], $publicBase64)) {
            throw new \RuntimeException('Kunci publik ' . $keyId . ' tidak cocok dengan pin kanonik di ' . self::pinnedKeysFile() . '.');
        }
        $file = self::publicKeysFile();
        $keys = is_file($file) ? (include $file) : [];
        if (!is_array($keys)) {
            $keys = [];
        }
        $keys[$keyId] = $publicBase64;
        self::writePublicKeysFile($keys);
    }

    private static function storePinnedPublicKey(string $keyId, string $publicBase64): void
    {
        $pins = self::pinnedPublicKeys();
        if (isset($pins[$keyId])) {
            return;
        }
        $pins[$keyId] = $publicBase64;
        $export = "<?php\n\n// Canonical public keys shared by every Superadmin deployment and SIMAD\n// installation. Private keys stay in storage/keys (never committed).\nreturn " . var_export($pins, true) . ";\n";
        @file_put_contents(self::pinnedKeysFile(), $export, LOCK_EX);
    }

    private static function writePublicKeysFile(array $keys): void
    {
        $export = "<?php\n\n// Public keys for offline signature verification. Safe to distribute.\nreturn " . var_export($keys, true) . ";\n";
        @file_put_contents(self::publicKeysFile(), $export, LOCK_EX);
    }

    /**
     * Keep config/signing_public_keys.php aligned with the canonical pins.
     * Older deployments may still carry a locally generated key there.
     */
    private static function syncPublishedPublicKeys(): void
    {
        $pins = self::pinnedPublicKeys();
        if ($pins === []) {
            return;
        }
        $file = self::publicKeysFile();
        $existing = is_file($file) ? (include $file) : [];
        if (!is_array($existing)) {
            $existing = [];
        }
        $merged = $existing;
        foreach ($pins as $keyId => $public) {
            $merged[$keyId] = $public;
        }
        if (!is_file($file) || $merged !== $existing) {
            self::writePublicKeysFile($merged);
        }
    }

    public static function publicKey(string $purpose): string
    {
        return self::keyPair($purpose)['public'];
    }

    public static function keyId(string $purpose): string
    {
        try {
            return self::keyPair($purpose)['key_id'];
        } catch (\Throwable $e) {
            return self::purposeKeyId($purpose);
        }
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
        self::syncPublishedPublicKeys();
        $file = self::publicKeysFile();
        $keys = is_file($file) ? (include $file) : [];
        if (!is_array($keys)) {
            $keys = [];
        }
        foreach (self::pinnedPublicKeys() as $id => $public) {
            $keys[$id] = $public;
        }
        $keyId = $keyId ?: self::purposeKeyId($purpose);
        if (!empty($keys[$keyId])) {
            return (string) $keys[$keyId];
        }
        // Local fallback: derive the public key from our own private key, but
        // only when it matches the canonical pin (if one is configured).
        try {
            $pair = self::keyPair($purpose, false);
            if (self::keyPairMatchesPin($pair, $purpose)) {
                return $pair['public'];
            }
        } catch (\Throwable $e) {
            return null;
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
