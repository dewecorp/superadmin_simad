<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiGuard;
use App\Core\Controller;
use App\Core\Database;
use App\Services\NotificationService;
use App\Services\SequenceService;

final class SupportApiController extends Controller
{
    private const TICKET_CATEGORIES = ['technical', 'billing', 'training', 'feature', 'other'];
    private const PRIORITIES = ['low', 'normal', 'high', 'urgent'];
    private const URGENCIES = ['low', 'normal', 'high', 'urgent'];

    /**
     * Create a support ticket submitted from a SIMAD installation.
     * POST /api/v1/support/tickets
     */
    public function createTicket(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $installation = $auth['installation'];
        $secret = $auth['secret'];

        $subject = mb_substr(trim((string) $this->request->input('subject', '')), 0, 191);
        $description = trim((string) $this->request->input('description', ''));
        $category = strtolower(trim((string) $this->request->input('category', 'technical')));
        $priority = strtolower(trim((string) $this->request->input('priority', 'normal')));
        $reportedBy = mb_substr(trim((string) $this->request->input('reported_by', '')), 0, 150);

        if ($subject === '' || $description === '') {
            ApiGuard::signedJson(['success' => false, 'code' => 'invalid_request', 'message' => 'subject dan description wajib diisi.'], $secret, 422);
        }
        if (!in_array($category, self::TICKET_CATEGORIES, true)) {
            $category = 'other';
        }
        if (!in_array($priority, self::PRIORITIES, true)) {
            $priority = 'normal';
        }

        $now = date('Y-m-d H:i:s');
        $customerId = (int) $installation['customer_id'];
        $ticketId = Database::transaction(function () use ($installation, $customerId, $subject, $description, $category, $priority, $reportedBy, $now): int {
            $ticketId = Database::insert('tickets', [
                'ticket_number' => SequenceService::next('TKT', 'tickets', 'ticket_number'),
                'customer_id' => $customerId,
                'installation_id' => (int) $installation['id'],
                'category' => $category,
                'subject' => $subject,
                'description' => $description,
                'priority' => $priority,
                'status' => 'new',
                'reported_by' => $reportedBy !== '' ? $reportedBy : null,
                'source' => 'simad',
                'last_reply_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            Database::insert('ticket_messages', [
                'ticket_id' => $ticketId,
                'admin_id' => null,
                'sender_type' => 'customer',
                'message' => $description,
                'is_internal' => 0,
                'created_at' => $now,
            ]);
            Database::insert('ticket_status_histories', [
                'ticket_id' => $ticketId,
                'from_status' => null,
                'to_status' => 'new',
                'note' => 'Tiket dikirim dari SIMAD (' . $installation['installation_id'] . ').',
                'admin_id' => null,
                'created_at' => $now,
            ]);
            return $ticketId;
        });

        $ticket = Database::fetch('SELECT ticket_number FROM tickets WHERE id = ?', [$ticketId]);
        NotificationService::admins(
            'ticket',
            'Tiket baru dari SIMAD',
            $installation['name'] . ' · ' . ($ticket['ticket_number'] ?? '') . ' · ' . $subject,
            '/support/tickets/' . $ticketId
        );

        ApiGuard::signedJson([
            'success' => true,
            'code' => 'ticket_created',
            'message' => 'Tiket diterima Superadmin.',
            'data' => [
                'ticket_id' => $ticketId,
                'ticket_number' => $ticket['ticket_number'] ?? null,
                'status' => 'new',
                'received_at' => $now,
            ],
        ], $secret);
    }

    /**
     * Create a feature request submitted from a SIMAD installation.
     * POST /api/v1/support/feature-requests
     */
    public function createFeatureRequest(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $installation = $auth['installation'];
        $secret = $auth['secret'];

        $title = mb_substr(trim((string) $this->request->input('title', '')), 0, 191);
        $description = trim((string) $this->request->input('description', ''));
        $module = mb_substr(trim((string) $this->request->input('module', '')), 0, 100);
        $reason = trim((string) $this->request->input('reason', ''));
        $urgency = strtolower(trim((string) $this->request->input('urgency', 'normal')));

        if ($title === '' || $description === '') {
            ApiGuard::signedJson(['success' => false, 'code' => 'invalid_request', 'message' => 'title dan description wajib diisi.'], $secret, 422);
        }
        if (!in_array($urgency, self::URGENCIES, true)) {
            $urgency = 'normal';
        }

        $now = date('Y-m-d H:i:s');
        $customerId = (int) $installation['customer_id'];
        $requestId = Database::transaction(function () use ($installation, $customerId, $title, $description, $module, $reason, $urgency, $now): int {
            $requestId = Database::insert('feature_requests', [
                'request_number' => SequenceService::next('FR', 'feature_requests', 'request_number'),
                'customer_id' => $customerId,
                'installation_id' => (int) $installation['id'],
                'module' => $module !== '' ? $module : null,
                'title' => $title,
                'description' => $description,
                'reason' => $reason !== '' ? $reason : null,
                'urgency' => $urgency,
                'status' => 'submitted',
                'quote_status' => 'none',
                'source' => 'simad',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            Database::insert('feature_request_histories', [
                'feature_request_id' => $requestId,
                'status' => 'submitted',
                'note' => 'Permintaan fitur dikirim dari SIMAD (' . $installation['installation_id'] . ').',
                'admin_id' => null,
                'created_at' => $now,
            ]);
            return $requestId;
        });

        $request = Database::fetch('SELECT request_number FROM feature_requests WHERE id = ?', [$requestId]);
        NotificationService::admins(
            'feature_request',
            'Permintaan fitur baru dari SIMAD',
            $installation['name'] . ' · ' . ($request['request_number'] ?? '') . ' · ' . $title,
            '/features/' . $requestId
        );

        ApiGuard::signedJson([
            'success' => true,
            'code' => 'feature_request_created',
            'message' => 'Permintaan fitur diterima Superadmin.',
            'data' => [
                'feature_request_id' => $requestId,
                'request_number' => $request['request_number'] ?? null,
                'status' => 'submitted',
                'received_at' => $now,
            ],
        ], $secret);
    }

    /**
     * List the latest tickets for the authenticated installation.
     * GET /api/v1/support/tickets
     */
    public function tickets(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $rows = Database::fetchAll(
            'SELECT t.id, t.ticket_number, t.category, t.subject, t.priority, t.status, t.created_at, t.updated_at, t.last_reply_at,
                    (SELECT COUNT(*) FROM ticket_messages tm WHERE tm.ticket_id = t.id AND tm.sender_type = \'admin\' AND tm.is_internal = 0) AS admin_reply_count,
                    (SELECT COUNT(*) FROM ticket_messages tm WHERE tm.ticket_id = t.id) AS message_count
             FROM tickets t WHERE t.installation_id = ? AND t.deleted_at IS NULL
             ORDER BY t.id DESC LIMIT 50',
            [(int) $auth['installation']['id']]
        );
        ApiGuard::signedJson(['success' => true, 'data' => ['tickets' => $rows]], $auth['secret']);
    }

    /**
     * Conversation for one ticket (customer-visible messages only).
     * GET /api/v1/support/tickets/{id}
     */
    public function ticketThread(string $id): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $installationId = (int) $auth['installation']['id'];
        $ticket = Database::fetch(
            'SELECT id, ticket_number, subject, description, category, priority, status, created_at, updated_at, last_reply_at
             FROM tickets WHERE id = ? AND installation_id = ? AND deleted_at IS NULL',
            [(int) $id, $installationId]
        );
        if (!$ticket) {
            ApiGuard::signedJson(['success' => false, 'code' => 'not_found', 'message' => 'Tiket tidak ditemukan.'], $auth['secret'], 404);
        }
        $messages = Database::fetchAll(
            "SELECT tm.id, tm.sender_type, tm.message, tm.created_at, a.name AS admin_name
             FROM ticket_messages tm LEFT JOIN admins a ON a.id = tm.admin_id
             WHERE tm.ticket_id = ? AND tm.is_internal = 0
             ORDER BY tm.id ASC",
            [(int) $id]
        );
        ApiGuard::signedJson([
            'success' => true,
            'data' => [
                'ticket' => $ticket,
                'messages' => $messages,
            ],
        ], $auth['secret']);
    }

    /**
     * List the latest feature requests for the authenticated installation.
     * GET /api/v1/support/feature-requests
     */
    public function featureRequests(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $rows = Database::fetchAll(
            'SELECT f.id, f.request_number, f.module, f.title, f.urgency, f.status, f.quote_status, f.created_at, f.updated_at
             FROM feature_requests f WHERE f.installation_id = ? AND f.deleted_at IS NULL
             ORDER BY f.id DESC LIMIT 50',
            [(int) $auth['installation']['id']]
        );
        ApiGuard::signedJson(['success' => true, 'data' => ['feature_requests' => $rows]], $auth['secret']);
    }
}
