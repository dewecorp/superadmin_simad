<?php
/**
 * CLI test: canonical Ed25519 signing keys are pinned and shared by all
 * Superadmin deployments so any SIMAD installation can verify releases.
 *
 * Run: php tests/signing_keys_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Services\SigningService;

$passed = 0;
$failed = 0;
$assert = static function (string $label, bool $condition) use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "  OK   {$label}\n";
    } else {
        $failed++;
        echo "  FAIL {$label}\n";
    }
};

$pinRelease = SigningService::pinnedPublicKey(SigningService::RELEASE);
$pinLicense = SigningService::pinnedPublicKey(SigningService::LICENSE);
$assert('release public key pinned', is_string($pinRelease) && strlen($pinRelease) > 20);
$assert('license public key pinned', is_string($pinLicense) && strlen($pinLicense) > 20);

$releasePair = SigningService::keyPair(SigningService::RELEASE, false);
$licensePair = SigningService::keyPair(SigningService::LICENSE, false);
$assert('stored release private key matches pin', SigningService::keyPairMatchesPin($releasePair, SigningService::RELEASE));
$assert('stored license private key matches pin', SigningService::keyPairMatchesPin($licensePair, SigningService::LICENSE));

$publicFile = include SigningService::publicKeysFile();
$assert('published release key equals pin', ($publicFile['simad-release-v1'] ?? null) === $pinRelease);
$assert('published license key equals pin', ($publicFile['simad-license-v1'] ?? null) === $pinLicense);

$checksum = hash('sha256', 'canonical-release-' . bin2hex(random_bytes(8)));
$signature = SigningService::sign($checksum, SigningService::RELEASE);
$assert('release signature verifies with canonical pin', SigningService::verify($checksum, $signature, SigningService::RELEASE));
$assert('tampered checksum rejected', !SigningService::verify(hash('sha256', 'tampered'), $signature, SigningService::RELEASE));

// A newly generated keypair (like the random per-host keys that broke
// signature verification before) must never satisfy the canonical pin.
$random = sodium_crypto_sign_keypair();
$foreignPair = [
    'key_id' => 'simad-release-v1',
    'public' => base64_encode(sodium_crypto_sign_publickey($random)),
    'secret' => base64_encode(sodium_crypto_sign_secretkey($random)),
];
$assert('foreign generated release key rejected by pin', !SigningService::keyPairMatchesPin($foreignPair, SigningService::RELEASE));

// The release archive's config/signing_public_keys.php must match the pin.
$simadKeysFile = 'D:/laragon/www/simad/config/signing_public_keys.php';
if (is_file($simadKeysFile)) {
    $simadKeys = include $simadKeysFile;
    $assert('SIMAD client release key matches Superadmin pin', ($simadKeys['simad-release-v1'] ?? null) === $pinRelease);
    $assert('SIMAD client license key matches Superadmin pin', ($simadKeys['simad-license-v1'] ?? null) === $pinLicense);
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
