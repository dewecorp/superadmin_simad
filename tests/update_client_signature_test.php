<?php
/**
 * CLI test: SIMAD update client verifies Superadmin release signatures
 * offline with the published Ed25519 public key.
 *
 * Run: php tests/update_client_signature_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Services\SigningService;

$simadClient = 'D:/laragon/www/simad/features/update_client.php';
if (!is_file($simadClient)) {
    fwrite(STDERR, "SIMAD update client tidak ditemukan: {$simadClient}\n");
    exit(1);
}
require_once $simadClient;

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

$checksum = hash('sha256', 'simad-release-fixture-' . bin2hex(random_bytes(8)));
$signature = SigningService::sign($checksum, SigningService::RELEASE);
$keyId = SigningService::keyId(SigningService::RELEASE);

$assert('public key available in SIMAD config', !empty(simad_update_public_keys()[$keyId]));
$assert('valid release checksum signature verifies', simad_update_verify_checksum_signature($checksum, $signature, $keyId));
$assert('tampered checksum rejected', !simad_update_verify_checksum_signature(hash('sha256', 'tampered'), $signature, $keyId));
$tamperedSignature = base64_encode(str_repeat("\0", SODIUM_CRYPTO_SIGN_BYTES));
$assert('tampered signature rejected', !simad_update_verify_checksum_signature($checksum, $tamperedSignature, $keyId));
$assert('unknown key id rejected', !simad_update_verify_checksum_signature($checksum, $signature, 'unknown-key'));

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
