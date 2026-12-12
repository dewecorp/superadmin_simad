<?php
/**
 * API integration test: SIMAD -> Superadmin support inbox.
 * Requires the Superadmin server to be running.
 * Run: php tests/support_api_test.php http://127.0.0.1:8099
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Database;

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$suffix = strtoupper(bin2hex(random_bytes(4)));
$secret = 'test-support-secret-' . strtolower($suffix);
$installationPublic = 'SUP-TEST-' . $suffix;

$passed = 0;
$failed = 0;
$assert = static function (string $label, bool $condition, string $extra = '') use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "  OK   {$label}\n";
    } else {
        $failed++;
        echo "  FAIL {$label}" . ($extra !== '' ? " ({$extra})" : '') . "\n";
    }
};

$customerId = Database::insert('customers', [
    'customer_number' => 'SUP-TEST-' . $suffix,
    'name' => 'Support Test Customer ' . $suffix,
    'type' => 'institution',
    'email' => 'support-test-' . strtolower($suffix) . '@example.invalid',
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$installationId = Database::insert('installations', [
    'installation_id' => $installationPublic,
    'customer_id' => $customerId,
    'name' => 'Support Test Installation ' . $suffix,
    'hosting_type' => 'self_hosted',
    'domain' => 'support-test-' . strtolower($suffix) . '.example.invalid',
    'status' => 'active',
    'api_secret_encrypted' => Crypto::encrypt($secret),
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$adminId = Database::insert('admins', [
    'name' => 'Support Test Admin',
    'username' => 'supporttest' . strtolower($suffix),
    'email' => 'supporttest-' . strtolower($suffix) . '@example.invalid',
    'password_hash' => Auth::hash('TestPass!' . $suffix),
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$roleId = (int) Database::value("SELECT id FROM roles WHERE slug = 'super-admin' LIMIT 1");
if ($roleId > 0) {
    Database::insert('admin_role_assignments', ['admin_id' => $adminId, 'role_id' => $roleId]);
}
$packageId = (int) Database::value('SELECT id FROM packages ORDER BY id LIMIT 1');
$activationToken = 'ACT-TEST-' . $suffix;
$activationLicenseId = 0;
if ($packageId > 0) {
    $activationLicenseId = Database::insert('licenses', [
        'license_number' => 'SUP-TEST-LIC-' . $suffix,
        'customer_id' => $customerId,
        'installation_id' => $installationId,
        'package_id' => $packageId,
        'type' => 'cloud',
        'domain' => 'support-test-' . strtolower($suffix) . '.example.invalid',
        'activation_token_hash' => hash('sha256', $activationToken),
        'activation_expires_at' => date('Y-m-d H:i:s', time() + 3600),
        'starts_at' => date('Y-m-d'),
        'ends_at' => date('Y-m-d', time() + 30 * 86400),
        'status' => 'pending',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
}

$request = static function (string $method, string $path, string $body, array $headers) use ($baseUrl): array {
    $headerLines = [];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'content' => $method === 'GET' ? '' : $body,
            'timeout' => 20,
            'ignore_errors' => true,
            'follow_location' => 0,
        ],
    ]);
    $responseBody = @file_get_contents($baseUrl . $path, false, $context);
    $responseHeaders = [];
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
            $responseHeaders = [];
            continue;
        }
        $pos = strpos($line, ':');
        if ($pos !== false) {
            $responseHeaders[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
        }
    }
    return ['status' => $status, 'body' => is_string($responseBody) ? $responseBody : '', 'headers' => $responseHeaders];
};
$signedHeaders = static function (string $body, ?string $nonce = null) use ($installationPublic, $secret): array {
    $timestamp = (string) time();
    $nonce = $nonce ?? bin2hex(random_bytes(16));
    return [
        'X-Installation-Id' => $installationPublic,
        'X-Timestamp' => $timestamp,
        'X-Nonce' => $nonce,
        'X-Signature' => hash_hmac('sha256', $installationPublic . '|' . $timestamp . '|' . $nonce . '|' . hash('sha256', $body), $secret),
        'Accept' => 'application/json',
        'Content-Type' => 'application/json',
    ];
};
$verify = static function (array $response) use ($secret): bool {
    $signature = $response['headers']['x-signature-response'] ?? '';
    return $signature !== '' && hash_equals(hash_hmac('sha256', $response['body'], $secret), $signature);
};

try {
    $ticketPayload = json_encode([
        'subject' => 'Tiket uji dari SIMAD ' . $suffix,
        'description' => 'Deskripsi tiket uji integrasi.',
        'category' => 'technical',
        'priority' => 'high',
        'reported_by' => 'Admin SIMAD Test',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $ticketRes = $request('POST', '/api/v1/support/tickets', $ticketPayload, $signedHeaders($ticketPayload));
    $ticketDecoded = json_decode($ticketRes['body'], true);
    $ticket = Database::fetch('SELECT * FROM tickets WHERE installation_id = ? ORDER BY id DESC LIMIT 1', [$installationId]);
    $assert('ticket endpoint returns 200', $ticketRes['status'] === 200, 'status=' . $ticketRes['status']);
    $assert('ticket response is signed', $verify($ticketRes));
    $assert('ticket is accepted', !empty($ticketDecoded['success']));
    $assert('ticket stored for installation', $ticket && (int) $ticket['installation_id'] === $installationId);
    $assert('ticket source is simad', $ticket && $ticket['source'] === 'simad');
    $assert('ticket links to customer', $ticket && (int) $ticket['customer_id'] === $customerId);
    $assert('ticket creates customer message', $ticket && (int) Database::value('SELECT COUNT(*) FROM ticket_messages WHERE ticket_id = ? AND sender_type = ?', [(int) $ticket['id'], 'customer']) === 1);
    $assert('ticket notifies admins', $ticket && (int) Database::value('SELECT COUNT(*) FROM notifications WHERE admin_id = ? AND type = ? AND link = ?', [$adminId, 'ticket', '/support/tickets/' . (int) $ticket['id']]) === 1);

    if ($ticket) {
        $replyText = 'Balasan admin uji ' . $suffix;
        Database::insert('ticket_messages', [
            'ticket_id' => (int) $ticket['id'],
            'admin_id' => $adminId,
            'sender_type' => 'admin',
            'message' => $replyText,
            'is_internal' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        Database::insert('ticket_messages', [
            'ticket_id' => (int) $ticket['id'],
            'admin_id' => $adminId,
            'sender_type' => 'admin',
            'message' => 'Catatan internal rahasia ' . $suffix,
            'is_internal' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $threadRes = $request('GET', '/api/v1/support/tickets/' . (int) $ticket['id'], '', $signedHeaders(''));
        $threadDecoded = json_decode($threadRes['body'], true);
        $threadText = json_encode($threadDecoded, JSON_UNESCAPED_UNICODE) ?: '';
        $assert('ticket thread returns 200', $threadRes['status'] === 200, 'status=' . $threadRes['status']);
        $assert('ticket thread is signed', $verify($threadRes));
        $assert('ticket thread contains admin reply', str_contains($threadText, $replyText));
        $assert('ticket thread hides internal notes', !str_contains($threadText, 'Catatan internal rahasia ' . $suffix));
        $assert('ticket list counts admin replies', (int) Database::value(
            'SELECT COUNT(*) FROM ticket_messages WHERE ticket_id = ? AND sender_type = ? AND is_internal = 0',
            [(int) $ticket['id'], 'admin']
        ) >= 1);
        $missingThread = $request('GET', '/api/v1/support/tickets/999999999', '', $signedHeaders(''));
        $assert('ticket thread rejects unknown ticket', $missingThread['status'] === 404, 'status=' . $missingThread['status']);
    }

    $featurePayload = json_encode([
        'title' => 'Permintaan fitur uji ' . $suffix,
        'description' => 'Deskripsi permintaan fitur uji.',
        'module' => 'Akademik',
        'reason' => 'Efisiensi kerja madrasah.',
        'urgency' => 'normal',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $featureRes = $request('POST', '/api/v1/support/feature-requests', $featurePayload, $signedHeaders($featurePayload));
    $featureDecoded = json_decode($featureRes['body'], true);
    $feature = Database::fetch('SELECT * FROM feature_requests WHERE installation_id = ? ORDER BY id DESC LIMIT 1', [$installationId]);
    $assert('feature request endpoint returns 200', $featureRes['status'] === 200, 'status=' . $featureRes['status']);
    $assert('feature response is signed', $verify($featureRes));
    $assert('feature request is accepted', !empty($featureDecoded['success']));
    $assert('feature request stored for installation', $feature && (int) $feature['installation_id'] === $installationId);
    $assert('feature request source is simad', $feature && $feature['source'] === 'simad');
    $assert('feature request notifies admins', $feature && (int) Database::value('SELECT COUNT(*) FROM notifications WHERE admin_id = ? AND type = ? AND link = ?', [$adminId, 'feature_request', '/features/' . (int) $feature['id']]) === 1);

    $ticketList = $request('GET', '/api/v1/support/tickets', '', $signedHeaders(''));
    $ticketListDecoded = json_decode($ticketList['body'], true);
    $assert('ticket list returns 200', $ticketList['status'] === 200, 'status=' . $ticketList['status']);
    $assert('ticket list is signed', $verify($ticketList));
    $assert('ticket list contains submitted ticket', !empty($ticketListDecoded['data']['tickets']) && (int) $ticketListDecoded['data']['tickets'][0]['id'] === (int) $ticket['id']);

    $featureList = $request('GET', '/api/v1/support/feature-requests', '', $signedHeaders(''));
    $featureListDecoded = json_decode($featureList['body'], true);
    $assert('feature list returns 200', $featureList['status'] === 200, 'status=' . $featureList['status']);
    $assert('feature list is signed', $verify($featureList));
    $assert('feature list contains submitted request', !empty($featureListDecoded['data']['feature_requests']) && (int) $featureListDecoded['data']['feature_requests'][0]['id'] === (int) $feature['id']);

    $invalidPayload = json_encode(['subject' => 'Tanpa deskripsi'], JSON_UNESCAPED_UNICODE) ?: '{}';
    $invalid = $request('POST', '/api/v1/support/tickets', $invalidPayload, $signedHeaders($invalidPayload));
    $assert('invalid ticket rejected with 422', $invalid['status'] === 422, 'status=' . $invalid['status']);

    // Activation rotates the installation secret, so keep it last.
    if ($activationLicenseId > 0) {
        $activationBody = json_encode([
            'installation_id' => $installationPublic,
            'activation_token' => $activationToken,
            'domain' => 'support-test-' . strtolower($suffix) . '.example.invalid',
            'version' => '1.0.0',
        ], JSON_UNESCAPED_UNICODE) ?: '{}';
        $activation = $request('POST', '/api/v1/license/activate', $activationBody, ['Content-Type' => 'application/json', 'Accept' => 'application/json']);
        $assert('activation endpoint returns 200', $activation['status'] === 200, 'status=' . $activation['status']);
        $assert('activation notifies admins', (int) Database::value('SELECT COUNT(*) FROM notifications WHERE admin_id = ? AND type = ? AND link = ?', [$adminId, 'license_activation', '/licenses/' . $activationLicenseId]) === 1);
    }
} finally {
    $ticketIds = array_column(Database::fetchAll('SELECT id FROM tickets WHERE installation_id = ?', [$installationId]), 'id');
    $featureIds = array_column(Database::fetchAll('SELECT id FROM feature_requests WHERE installation_id = ?', [$installationId]), 'id');
    foreach ($ticketIds as $id) {
        Database::delete('ticket_messages', 'ticket_id = ?', [(int) $id]);
        Database::delete('ticket_attachments', 'ticket_id = ?', [(int) $id]);
        Database::delete('ticket_status_histories', 'ticket_id = ?', [(int) $id]);
        Database::delete('notifications', 'link = ?', ['/support/tickets/' . (int) $id]);
        Database::delete('tickets', 'id = ?', [(int) $id]);
    }
    foreach ($featureIds as $id) {
        Database::delete('feature_request_histories', 'feature_request_id = ?', [(int) $id]);
        Database::delete('notifications', 'link = ?', ['/features/' . (int) $id]);
        Database::delete('feature_requests', 'id = ?', [(int) $id]);
    }
    if ($activationLicenseId > 0) {
        Database::delete('notifications', 'link = ?', ['/licenses/' . $activationLicenseId]);
        Database::delete('license_validations', 'license_id = ?', [$activationLicenseId]);
        Database::delete('licenses', 'id = ?', [$activationLicenseId]);
    }
    Database::delete('notifications', 'message LIKE ?', ['%' . $suffix . '%']);
    Database::delete('api_nonces', 'installation_id = ?', [$installationPublic]);
    Database::delete('admin_role_assignments', 'admin_id = ?', [$adminId]);
    Database::delete('admins', 'id = ?', [$adminId]);
    Database::delete('installations', 'id = ?', [$installationId]);
    Database::delete('customers', 'id = ?', [$customerId]);
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
