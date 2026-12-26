<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiGuard;
use App\Core\Controller;
use App\Core\Database;
use App\Services\SecurityDiagnosticsService;
use InvalidArgumentException;

final class SecurityApiController extends Controller
{
    public function report(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $installation = Database::fetch('SELECT * FROM installations WHERE id = ? AND deleted_at IS NULL', [(int) $auth['installation']['id']]);
        if (!$installation) {
            ApiGuard::signedJson(['success' => false, 'code' => 'installation_not_found', 'message' => 'Instalasi tidak ditemukan.'], $auth['secret'], 404);
        }
        if ((int) ($installation['monitoring_consent'] ?? 0) !== 1) {
            ApiGuard::signedJson([
                'success' => false,
                'code' => 'monitoring_consent_required',
                'message' => 'Persetujuan monitoring operasional belum aktif. Aktifkan persetujuan di SIMAD terlebih dahulu.',
            ], $auth['secret'], 403);
        }
        try {
            $result = SecurityDiagnosticsService::ingest(
                $installation,
                $auth['license'],
                $this->request->all(),
                $this->request->ip()
            );
        } catch (InvalidArgumentException $e) {
            ApiGuard::signedJson([
                'success' => false,
                'code' => 'invalid_report',
                'message' => $e->getMessage(),
            ], $auth['secret'], 422);
        } catch (\Throwable $e) {
            error_log('Security report failed: ' . $e->getMessage());
            ApiGuard::signedJson([
                'success' => false,
                'code' => 'report_failed',
                'message' => 'Laporan diagnosa keamanan gagal diproses.',
            ], $auth['secret'], 500);
        }
        ApiGuard::signedJson([
            'success' => true,
            'code' => 'received',
            'message' => 'Laporan diagnosa keamanan diterima.',
            'data' => $result,
        ], $auth['secret']);
    }
}
