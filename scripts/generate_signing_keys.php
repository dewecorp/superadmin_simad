<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Services\SigningService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

try {
    $pins = SigningService::pinnedPublicKeys();
    $release = $pins ? SigningService::keyPair(SigningService::RELEASE, false) : SigningService::generateKeyPair(SigningService::RELEASE);
    $license = $pins ? SigningService::keyPair(SigningService::LICENSE, false) : SigningService::generateKeyPair(SigningService::LICENSE);
    echo "Kunci rilis  : {$release['key_id']} -> " . SigningService::privateKeyPath(SigningService::RELEASE) . "\n";
    echo "Kunci lisensi: {$license['key_id']} -> " . SigningService::privateKeyPath(SigningService::LICENSE) . "\n";
    echo "Public key   : " . SigningService::publicKeysFile() . "\n";
    echo "Pin kanonik  : " . SigningService::pinnedKeysFile() . "\n";

    $target = null;
    foreach ($argv as $index => $arg) {
        if ($arg === '--simad' && isset($argv[$index + 1])) {
            $target = $argv[$index + 1];
        }
    }
    if ($target === null && is_dir('D:/laragon/www/simad/config')) {
        $target = 'D:/laragon/www/simad/config';
    }
    if ($target !== null) {
        if (!is_dir($target) && !mkdir($target, 0755, true) && !is_dir($target)) {
            throw new RuntimeException('Direktori SIMAD tidak ditemukan: ' . $target);
        }
        $dest = rtrim($target, '/\\') . DIRECTORY_SEPARATOR . 'signing_public_keys.php';
        copy(SigningService::publicKeysFile(), $dest);
        echo "Disalin ke  : {$dest}\n";
    }
    echo "Selesai. Jangan commit file kunci privat di storage/keys.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Gagal: ' . $e->getMessage() . "\n");
    exit(1);
}
