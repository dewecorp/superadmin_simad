<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;

final class NotificationController extends Controller
{
    public function index(): void
    {
        $adminId = (int) Auth::id();
        $filter = (string) $this->request->query('filter', 'all');
        $page = max(1, (int) $this->request->query('page', 1));
        $where = ['admin_id = ?'];
        $params = [$adminId];
        if ($filter === 'unread') {
            $where[] = 'read_at IS NULL';
        } elseif ($filter === 'read') {
            $where[] = 'read_at IS NOT NULL';
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM notifications WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 25);
        $notifications = Database::fetchAll(
            "SELECT * FROM notifications WHERE {$whereSql} ORDER BY created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $unread = (int) Database::value('SELECT COUNT(*) FROM notifications WHERE admin_id = ? AND read_at IS NULL', [$adminId]);
        $this->view('notifications/index', [
            'title' => 'Notifikasi',
            'notifications' => $notifications,
            'meta' => $meta,
            'filter' => $filter,
            'unread' => $unread,
            'breadcrumbs' => [['label' => 'Notifikasi']],
        ]);
    }

    public function readAll(): void
    {
        Database::query('UPDATE notifications SET read_at = ? WHERE admin_id = ? AND read_at IS NULL', [date('Y-m-d H:i:s'), (int) Auth::id()]);
        flash('success', 'Notifikasi Dibaca', 'Semua notifikasi ditandai sudah dibaca.');
        redirect('/notifications');
    }

    public function open(string $id): void
    {
        $notification = Database::fetch('SELECT * FROM notifications WHERE id = ? AND admin_id = ?', [(int) $id, (int) Auth::id()]);
        if (!$notification) $this->abort(404, 'Notifikasi tidak ditemukan.');
        if (empty($notification['read_at'])) {
            Database::update('notifications', ['read_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $notification['id']]);
        }
        $link = (string) ($notification['link'] ?? '');
        if ($link === '' || !str_starts_with($link, '/') || str_starts_with($link, '//')) {
            redirect('/notifications');
        }
        redirect($link);
    }
}
