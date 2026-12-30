<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\UploadService;
use App\Services\SequenceService;

final class TicketController extends Controller
{
    public function index(): void
    {
        $this->authorize('tickets.view');
        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $priority = (string) $this->request->query('priority', '');
        $category = (string) $this->request->query('category', '');
        $assigned = (int) $this->request->query('assigned', 0);
        $page = max(1, (int) $this->request->query('page', 1));

        $where = ['t.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(t.ticket_number LIKE ? OR t.subject LIKE ? OR c.name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if (in_array($status, ['new', 'in_progress', 'waiting_customer', 'done', 'closed'], true)) {
            $where[] = 't.status = ?';
            $params[] = $status;
        }
        if (in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
            $where[] = 't.priority = ?';
            $params[] = $priority;
        }
        if (in_array($category, ['technical', 'billing', 'training', 'feature', 'other'], true)) {
            $where[] = 't.category = ?';
            $params[] = $category;
        }
        if ($assigned > 0) {
            $where[] = 't.assigned_to = ?';
            $params[] = $assigned;
        }
        $whereSql = implode(' AND ', $where);
        $join = 'FROM tickets t JOIN customers c ON c.id = t.customer_id LEFT JOIN admins a ON a.id = t.assigned_to';
        $total = (int) Database::value("SELECT COUNT(*) {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 20);
        $tickets = Database::fetchAll(
            "SELECT t.*, c.name AS customer_name, c.customer_number, a.name AS assignee_name,
                    (SELECT COUNT(*) FROM ticket_messages tm WHERE tm.ticket_id = t.id) AS message_count
             {$join} WHERE {$whereSql} ORDER BY FIELD(t.priority, 'urgent','high','normal','low'), t.created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $customers = Database::fetchAll('SELECT id, name, customer_number FROM customers WHERE deleted_at IS NULL ORDER BY name');
        $admins = Database::fetchAll("SELECT id, name FROM admins WHERE deleted_at IS NULL AND status = 'active' ORDER BY name");
        $counts = [
            'open' => (int) Database::value("SELECT COUNT(*) FROM tickets WHERE deleted_at IS NULL AND status NOT IN ('done','closed')"),
            'new' => (int) Database::value("SELECT COUNT(*) FROM tickets WHERE deleted_at IS NULL AND status = 'new'"),
            'urgent' => (int) Database::value("SELECT COUNT(*) FROM tickets WHERE deleted_at IS NULL AND status NOT IN ('done','closed') AND priority IN ('high','urgent')"),
            'done' => (int) Database::value("SELECT COUNT(*) FROM tickets WHERE deleted_at IS NULL AND status IN ('done','closed')"),
        ];

        $this->view('tickets/index', [
            'title' => 'Tiket Bantuan',
            'tickets' => $tickets,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'priority' => $priority,
            'category' => $category,
            'assignedFilter' => $assigned,
            'customers' => $customers,
            'admins' => $admins,
            'counts' => $counts,
            'breadcrumbs' => [['label' => 'Tiket Bantuan']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('tickets.manage');
        $data = $this->validateOrBack([
            'customer_id' => 'required|integer|exists:customers,id',
            'category' => 'required|in:technical,billing,training,feature,other',
            'subject' => 'required|max:191',
            'description' => 'required',
            'priority' => 'required|in:low,normal,high,urgent',
            'reported_by' => 'nullable|max:150',
        ], '/support/tickets');
        $customer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $data['customer_id']]);
        if (!$customer) {
            flash('error', 'Pelanggan Tidak Ditemukan', 'Pilih pelanggan yang valid.');
            redirect('/support/tickets');
        }
        try {
            $ticketId = Database::transaction(function () use ($data, $customer): int {
                $now = date('Y-m-d H:i:s');
                $ticketId = Database::insert('tickets', [
                    'ticket_number' => SequenceService::next('TKT', 'tickets', 'ticket_number'),
                    'customer_id' => (int) $customer['id'],
                    'category' => $data['category'],
                    'subject' => $data['subject'],
                    'description' => $data['description'],
                    'priority' => $data['priority'],
                    'status' => 'new',
                    'reported_by' => $data['reported_by'] ?: null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $messageId = Database::insert('ticket_messages', [
                    'ticket_id' => $ticketId,
                    'admin_id' => Auth::id(),
                    'sender_type' => 'admin',
                    'message' => $data['description'],
                    'is_internal' => 0,
                    'created_at' => $now,
                ]);
                Database::insert('ticket_status_histories', [
                    'ticket_id' => $ticketId,
                    'from_status' => null,
                    'to_status' => 'new',
                    'note' => 'Tiket dibuat.',
                    'admin_id' => Auth::id(),
                    'created_at' => $now,
                ]);
                $file = $this->request->file('attachment');
                if ($file && !empty($file['name'])) {
                    $stored = UploadService::store($file, 'tickets', (array) config('uploads.attachment_mimes'), (int) config('uploads.max_bytes'));
                    Database::insert('ticket_attachments', array_merge($stored, [
                        'ticket_id' => $ticketId,
                        'ticket_message_id' => $messageId,
                        'uploaded_by' => Auth::id(),
                        'created_at' => $now,
                    ]));
                }
                return $ticketId;
            });
        } catch (\Throwable $e) {
            flash('error', 'Tiket Gagal Dibuat', $e->getMessage());
            redirect('/support/tickets');
        }
        $this->audit('ticket.created', 'ticket', (string) $ticketId, 'Tiket dibuat untuk ' . $customer['name']);
        flash('success', 'Tiket Dibuat', 'Tiket bantuan berhasil dicatat.');
        redirect('/support/tickets/' . $ticketId);
    }

    public function show(string $id): void
    {
        $this->authorize('tickets.view');
        $ticket = Database::fetch(
            'SELECT t.*, c.name AS customer_name, c.customer_number, c.phone, c.email, a.name AS assignee_name
             FROM tickets t JOIN customers c ON c.id = t.customer_id LEFT JOIN admins a ON a.id = t.assigned_to
             WHERE t.id = ? AND t.deleted_at IS NULL',
            [(int) $id]
        );
        if (!$ticket) $this->abort(404, 'Tiket tidak ditemukan.');
        $messages = Database::fetchAll('SELECT tm.*, a.name AS admin_name FROM ticket_messages tm LEFT JOIN admins a ON a.id = tm.admin_id WHERE tm.ticket_id = ? ORDER BY tm.id ASC', [(int) $id]);
        $attachments = [];
        foreach (Database::fetchAll('SELECT * FROM ticket_attachments WHERE ticket_id = ? ORDER BY id', [(int) $id]) as $attachment) {
            $attachments[(int) ($attachment['ticket_message_id'] ?? 0)][] = $attachment;
        }
        $history = Database::fetchAll('SELECT h.*, a.name AS admin_name FROM ticket_status_histories h LEFT JOIN admins a ON a.id = h.admin_id WHERE h.ticket_id = ? ORDER BY h.id DESC', [(int) $id]);
        $admins = Database::fetchAll("SELECT id, name FROM admins WHERE deleted_at IS NULL AND status = 'active' ORDER BY name");
        $statuses = ['new' => 'Baru', 'in_progress' => 'Diproses', 'waiting_customer' => 'Menunggu Pelanggan', 'done' => 'Selesai', 'closed' => 'Ditutup'];

        $this->view('tickets/show', [
            'title' => $ticket['ticket_number'],
            'ticket' => $ticket,
            'messages' => $messages,
            'attachments' => $attachments,
            'history' => $history,
            'admins' => $admins,
            'statuses' => $statuses,
            'breadcrumbs' => [['label' => 'Tiket Bantuan', 'url' => url('/support/tickets')], ['label' => $ticket['ticket_number']]],
        ]);
    }

    public function reply(string $id): void
    {
        $this->authorize('tickets.manage');
        $ticket = Database::fetch('SELECT * FROM tickets WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$ticket) $this->abort(404, 'Tiket tidak ditemukan.');
        $message = trim((string) $this->request->input('message', ''));
        if ($message === '') {
            flash('error', 'Pesan Kosong', 'Tulis pesan balasan terlebih dahulu.');
            redirect('/support/tickets/' . $id);
        }
        try {
            Database::transaction(function () use ($ticket, $message): void {
                $now = date('Y-m-d H:i:s');
                $messageId = Database::insert('ticket_messages', [
                    'ticket_id' => (int) $ticket['id'],
                    'admin_id' => Auth::id(),
                    'sender_type' => 'admin',
                    'message' => $message,
                    'is_internal' => $this->request->boolean('is_internal') ? 1 : 0,
                    'created_at' => $now,
                ]);
                $file = $this->request->file('attachment');
                if ($file && !empty($file['name'])) {
                    $stored = UploadService::store($file, 'tickets', (array) config('uploads.attachment_mimes'), (int) config('uploads.max_bytes'));
                    Database::insert('ticket_attachments', array_merge($stored, [
                        'ticket_id' => (int) $ticket['id'],
                        'ticket_message_id' => $messageId,
                        'uploaded_by' => Auth::id(),
                        'created_at' => $now,
                    ]));
                }
                $newStatus = $ticket['status'];
                if (in_array($ticket['status'], ['new'], true) && !$this->request->boolean('is_internal')) {
                    $newStatus = 'in_progress';
                    Database::insert('ticket_status_histories', [
                        'ticket_id' => (int) $ticket['id'],
                        'from_status' => $ticket['status'],
                        'to_status' => $newStatus,
                        'note' => 'Balasan pertama admin.',
                        'admin_id' => Auth::id(),
                        'created_at' => $now,
                    ]);
                }
                Database::update('tickets', ['status' => $newStatus, 'last_reply_at' => $now, 'updated_at' => $now], 'id = ?', [(int) $ticket['id']]);
            });
        } catch (\Throwable $e) {
            flash('error', 'Balasan Gagal', $e->getMessage());
            redirect('/support/tickets/' . $id);
        }
        $this->audit('ticket.replied', 'ticket', $id, 'Balasan ditambahkan');
        flash('success', 'Balasan Terkirim', 'Pesan berhasil disimpan.');
        redirect('/support/tickets/' . $id);
    }

    public function changeStatus(string $id): void
    {
        $this->authorize('tickets.manage');
        $ticket = Database::fetch('SELECT * FROM tickets WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$ticket) $this->abort(404, 'Tiket tidak ditemukan.');
        $status = (string) $this->request->input('status', '');
        if (!in_array($status, ['new', 'in_progress', 'waiting_customer', 'done', 'closed'], true)) {
            flash('error', 'Status Tidak Valid', 'Status tiket tidak dikenali.');
            redirect('/support/tickets/' . $id);
        }
        $note = trim((string) $this->request->input('note', ''));
        Database::transaction(function () use ($ticket, $status, $note): void {
            $now = date('Y-m-d H:i:s');
            Database::update('tickets', [
                'status' => $status,
                'resolved_at' => $status === 'done' ? $now : ($status === 'closed' ? ($ticket['resolved_at'] ?: $now) : null),
                'closed_at' => $status === 'closed' ? $now : null,
                'updated_at' => $now,
            ], 'id = ?', [(int) $ticket['id']]);
            Database::insert('ticket_status_histories', [
                'ticket_id' => (int) $ticket['id'],
                'from_status' => $ticket['status'],
                'to_status' => $status,
                'note' => $note !== '' ? mb_substr($note, 0, 255) : 'Status diubah.',
                'admin_id' => Auth::id(),
                'created_at' => $now,
            ]);
        });
        $this->audit('ticket.status_changed', 'ticket', $id, 'Status tiket menjadi ' . $status);
        flash('success', 'Status Diubah', 'Tiket sekarang ' . status_label($status) . '.');
        redirect('/support/tickets/' . $id);
    }

    public function assign(string $id): void
    {
        $this->authorize('tickets.manage');
        $ticket = Database::fetch('SELECT * FROM tickets WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$ticket) $this->abort(404, 'Tiket tidak ditemukan.');
        $adminId = (int) $this->request->input('assigned_to', 0);
        if ($adminId > 0) {
            $admin = Database::fetch("SELECT * FROM admins WHERE id = ? AND status = 'active' AND deleted_at IS NULL", [$adminId]);
            if (!$admin) {
                flash('error', 'Admin Tidak Valid', 'Pilih administrator aktif.');
                redirect('/support/tickets/' . $id);
            }
        }
        Database::update('tickets', ['assigned_to' => $adminId > 0 ? $adminId : null, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $id]);
        $this->audit('ticket.assigned', 'ticket', $id, $adminId > 0 ? 'Tiket ditugaskan' : 'Penugasan dilepas', ['assigned_to' => $adminId ?: null]);
        flash('success', 'Penugasan Disimpan', 'PIC tiket diperbarui.');
        redirect('/support/tickets/' . $id);
    }

    public function rate(string $id): void
    {
        $this->authorize('tickets.manage');
        $ticket = Database::fetch('SELECT * FROM tickets WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$ticket) $this->abort(404, 'Tiket tidak ditemukan.');
        $rating = (int) $this->request->input('satisfaction_rating', 0);
        if ($rating < 1 || $rating > 5) {
            flash('error', 'Rating Tidak Valid', 'Pilih rating 1 sampai 5.');
            redirect('/support/tickets/' . $id);
        }
        Database::update('tickets', ['satisfaction_rating' => $rating, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $id]);
        $this->audit('ticket.rated', 'ticket', $id, 'Rating kepuasan: ' . $rating);
        flash('success', 'Rating Disimpan', 'Rating kepuasan pelanggan dicatat.');
        redirect('/support/tickets/' . $id);
    }

    public function destroy(string $id): void
    {
        $this->authorize('tickets.manage');
        $ticket = Database::fetch('SELECT * FROM tickets WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$ticket) $this->abort(404, 'Tiket tidak ditemukan.');
        Database::update('tickets', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $ticket['id']]);
        $this->audit('ticket.deleted', 'ticket', (string) $ticket['id'], 'Tiket dihapus: ' . $ticket['ticket_number']);
        flash('success', 'Tiket Dihapus', 'Tiket ' . $ticket['ticket_number'] . ' dihapus.');
        redirect('/support/tickets');
    }

    public function serveAttachment(string $id): void
    {
        $this->authorize('tickets.view');
        $attachment = Database::fetch('SELECT * FROM ticket_attachments WHERE id = ?', [(int) $id]);
        if (!$attachment) $this->abort(404, 'Lampiran tidak ditemukan.');
        UploadService::serve((string) $attachment['file_path'], (string) $attachment['original_name'], (string) $attachment['mime_type']);
    }
}
