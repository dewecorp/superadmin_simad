<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Services\NoUpdateException;
use App\Services\SystemUpdateException;
use App\Services\SystemUpdateService;
use Throwable;

/**
 * Pembaruan sistem dari sumber resmi. Hanya pemilik (super admin) yang boleh
 * menjalankan pembaruan, dan permintaan selalu melewati CSRF web.
 */
final class SystemUpdateController extends Controller
{
    public function status(): void
    {
        $this->authorize('settings.manage');
        if (!Auth::isSuperAdmin()) {
            $this->abort(403, 'Hanya pemilik sistem yang dapat memeriksa pembaruan.');
        }
        try {
            $check = SystemUpdateService::check();
            $this->json([
                'ok' => true,
                'available' => $check['available'],
                'current' => $check['label'],
                'latest' => $check['latest_label'],
            ]);
        } catch (SystemUpdateException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 503);
        } catch (Throwable $e) {
            error_log('System update status failed: ' . $e->getMessage());
            $this->json(['ok' => false, 'message' => 'Status pembaruan tidak dapat diperiksa.'], 500);
        }
    }

    public function apply(): void
    {
        $this->authorize('settings.manage');
        if (!Auth::isSuperAdmin()) {
            $this->abort(403, 'Hanya pemilik sistem yang dapat memasang pembaruan.');
        }

        try {
            $result = SystemUpdateService::apply(Auth::id());
            $this->audit('system.updated', 'system', null, 'Pembaruan sistem dipasang', [
                'from' => $result['from'],
                'to' => $result['to'],
                'version' => $result['version'],
                'migrations' => $result['migrations'],
                'backup' => $result['backup'],
            ]);
            $this->json([
                'ok' => true,
                'updated' => true,
                'title' => 'Pembaruan Berhasil',
                'message' => 'Sistem kini menggunakan versi ' . $result['label'] . '. Halaman akan dimuat ulang.',
                'version' => $result['label'],
            ]);
        } catch (NoUpdateException $e) {
            $this->json([
                'ok' => true,
                'updated' => false,
                'title' => 'Sudah Versi Terbaru',
                'message' => $e->getMessage(),
                'version' => SystemUpdateService::currentLabel(),
            ]);
        } catch (SystemUpdateException $e) {
            $this->audit('system.update_failed', 'system', null, $e->getMessage());
            $this->json([
                'ok' => false,
                'updated' => false,
                'title' => 'Pembaruan Gagal',
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            error_log('System update controller failed: ' . $e->getMessage());
            $this->audit('system.update_failed', 'system', null, 'Kesalahan internal saat pembaruan');
            $this->json([
                'ok' => false,
                'updated' => false,
                'title' => 'Pembaruan Gagal',
                'message' => 'Pembaruan gagal dipasang. Silakan coba lagi atau hubungi pengembang.',
            ], 500);
        }
    }
}
