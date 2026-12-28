<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use InvalidArgumentException;
use Throwable;

final class SecurityDiagnosticsService
{
    public const CATEGORIES = [
        'visitor' => 'Pengunjung mencurigakan',
        'activity' => 'Aktivitas mencurigakan',
        'vulnerability' => 'Kerentanan',
        'backdoor' => 'Backdoor / Webshell',
        'malware' => 'Malware / Virus',
        'integrity' => 'Integritas file',
        'config' => 'Konfigurasi keamanan',
        'other' => 'Lainnya',
    ];

    public const SEVERITIES = [
        'critical' => 'Kritis',
        'high' => 'Tinggi',
        'medium' => 'Sedang',
        'low' => 'Rendah',
        'info' => 'Info',
    ];

    public const STATUSES = [
        'open' => 'Terbuka',
        'acknowledged' => 'Diketahui',
        'resolved' => 'Selesai',
        'false_positive' => 'False positive',
    ];

    public const RISK_LEVELS = [
        'critical' => 'Kritis',
        'high' => 'Tinggi',
        'medium' => 'Sedang',
        'low' => 'Rendah',
        'clean' => 'Bersih',
    ];

    // Temuan berbasis kondisi file/konfigurasi bisa otomatis ditutup saat scan
    // berikutnya menyatakan kategori tersebut sudah diperiksa dan bersih.
    public const PERSISTENT_CATEGORIES = [
        'vulnerability',
        'backdoor',
        'malware',
        'integrity',
        'config',
    ];

    /**
     * Simpan satu laporan diagnosa keamanan dari instalasi SIMAD.
     *
     * @return array<string,mixed>
     */
    public static function ingest(array $installation, ?array $license, array $payload, string $ip): array
    {
        $installationId = (int) ($installation['id'] ?? 0);
        if ($installationId <= 0) {
            throw new InvalidArgumentException('Instalasi tidak valid.');
        }
        $rawFindings = $payload['findings'] ?? [];
        if (!is_array($rawFindings)) {
            throw new InvalidArgumentException('Field findings harus berupa array.');
        }
        if (count($rawFindings) > 300) {
            throw new InvalidArgumentException('Terlalu banyak temuan dalam satu laporan (maksimal 300).');
        }

        $now = date('Y-m-d H:i:s');
        $findings = [];
        foreach ($rawFindings as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $normalized = self::normalizeFinding($raw, $ip);
            if ($normalized === null) {
                continue;
            }
            $fp = $normalized['fingerprint'];
            if (!isset($findings[$fp]) || self::severityRank($normalized['severity']) > self::severityRank($findings[$fp]['severity'])) {
                $findings[$fp] = $normalized;
            }
        }
        $findings = array_values($findings);

        $checked = [];
        foreach ((array) ($payload['checked_categories'] ?? []) as $category) {
            if (is_string($category) && in_array($category, self::PERSISTENT_CATEGORIES, true)) {
                $checked[$category] = true;
            }
        }
        $checked = array_keys($checked);

        $counts = self::countFindings($findings);
        $riskLevel = self::riskLevelFromFindings($findings);
        $score = self::scoreFromFindings($findings);
        $agentVersion = self::cleanString($payload['agent_version'] ?? null, 30);
        $appVersion = self::cleanString($payload['app_version'] ?? null, 30);
        $phpVersion = self::cleanString($payload['php_version'] ?? null, 30);
        $startedAt = self::normalizeDate($payload['scan_started_at'] ?? null);
        $finishedAt = self::normalizeDate($payload['scan_finished_at'] ?? null);
        $metaJson = self::safeJson(is_array($payload['meta'] ?? null) ? $payload['meta'] : [], 20000);
        $reportHash = hash('sha256', json_encode([
            'findings' => $findings,
            'checked' => $checked,
            'meta' => $metaJson,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');

        $result = Database::transaction(function () use (
            $installationId,
            $license,
            $now,
            $findings,
            $checked,
            $counts,
            $riskLevel,
            $score,
            $agentVersion,
            $appVersion,
            $phpVersion,
            $startedAt,
            $finishedAt,
            $metaJson,
            $reportHash,
            $ip
        ): array {
            $scanId = Database::insert('security_scans', [
                'installation_id' => $installationId,
                'license_id' => $license ? (int) $license['id'] : null,
                'agent_version' => $agentVersion,
                'app_version' => $appVersion,
                'php_version' => $phpVersion,
                'risk_level' => $riskLevel,
                'score' => $score,
                'findings_count' => count($findings),
                'counts_json' => json_encode($counts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'meta_json' => $metaJson,
                'scan_started_at' => $startedAt,
                'scan_finished_at' => $finishedAt,
                'received_at' => $now,
                'ip_address' => $ip !== '' ? mb_substr($ip, 0, 45) : null,
                'report_hash' => $reportHash,
                'created_at' => $now,
            ]);

            $newCount = 0;
            $updatedCount = 0;
            $newSerious = 0;
            $seriousTitles = [];
            $seenFingerprints = [];
            foreach ($findings as $finding) {
                $fp = $finding['fingerprint'];
                $seenFingerprints[] = $fp;
                $existing = Database::fetch(
                    'SELECT * FROM security_findings WHERE installation_id = ? AND fingerprint = ? LIMIT 1',
                    [$installationId, $fp]
                );
                if ($existing) {
                    $status = (string) $existing['status'];
                    $resolvedAt = $existing['resolved_at'];
                    $resolutionNote = $existing['resolution_note'];
                    if ($status === 'resolved') {
                        $status = 'open';
                        $resolvedAt = null;
                        $resolutionNote = null;
                    }
                    Database::update('security_findings', [
                        'scan_id' => $scanId,
                        'severity' => $finding['severity'],
                        'status' => $status,
                        'title' => $finding['title'],
                        'description' => $finding['description'],
                        'evidence' => $finding['evidence'],
                        'location' => $finding['location'],
                        'ip_address' => $finding['ip_address'],
                        'actor' => $finding['actor'],
                        'occurred_at' => $finding['occurred_at'] ?? $existing['occurred_at'],
                        'last_seen_at' => $now,
                        'occurrences' => (int) $existing['occurrences'] + 1,
                        'resolved_at' => $resolvedAt,
                        'resolution_note' => $resolutionNote,
                        'updated_at' => $now,
                    ], 'id = ?', [(int) $existing['id']]);
                    $updatedCount++;
                } else {
                    $status = 'open';
                    Database::insert('security_findings', [
                        'installation_id' => $installationId,
                        'scan_id' => $scanId,
                        'category' => $finding['category'],
                        'severity' => $finding['severity'],
                        'status' => $status,
                        'fingerprint' => $fp,
                        'title' => $finding['title'],
                        'description' => $finding['description'],
                        'evidence' => $finding['evidence'],
                        'location' => $finding['location'],
                        'ip_address' => $finding['ip_address'],
                        'actor' => $finding['actor'],
                        'occurred_at' => $finding['occurred_at'],
                        'first_seen_at' => $now,
                        'last_seen_at' => $now,
                        'occurrences' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $newCount++;
                    if (in_array($finding['severity'], ['critical', 'high'], true)) {
                        $newSerious++;
                        if (count($seriousTitles) < 3) {
                            $seriousTitles[] = $finding['title'];
                        }
                    }
                }
            }

            $resolvedCount = 0;
            if ($checked !== []) {
                $placeholders = implode(',', array_fill(0, count($checked), '?'));
                $params = array_merge([$installationId], $checked);
                $notIn = '';
                if ($seenFingerprints !== []) {
                    $notIn = ' AND fingerprint NOT IN (' . implode(',', array_fill(0, count($seenFingerprints), '?')) . ')';
                    $params = array_merge($params, $seenFingerprints);
                }
                $resolvedCount = Database::update(
                    'security_findings',
                    [
                        'status' => 'resolved',
                        'resolved_at' => $now,
                        'resolution_note' => 'Tidak terdeteksi pada pemindaian terbaru.',
                        'updated_at' => $now,
                    ],
                    "installation_id = ? AND category IN ({$placeholders}) AND status IN ('open','acknowledged'){$notIn}",
                    $params
                );
            }

            $openTotal = (int) Database::value(
                "SELECT COUNT(*) FROM security_findings WHERE installation_id = ? AND status = 'open'",
                [$installationId]
            );
            Database::update('installations', [
                'security_last_scan_at' => $now,
                'security_risk_level' => $riskLevel,
                'security_score' => $score,
                'security_open_findings' => $openTotal,
                'security_agent_version' => $agentVersion,
                'last_seen_at' => $now,
                'updated_at' => $now,
            ], 'id = ?', [$installationId]);

            return [
                'scan_id' => $scanId,
                'risk_level' => $riskLevel,
                'score' => $score,
                'counts' => $counts,
                'findings_received' => count($findings),
                'findings_new' => $newCount,
                'findings_updated' => $updatedCount,
                'findings_resolved' => $resolvedCount,
                'open_findings' => $openTotal,
                'new_serious' => $newSerious,
                'serious_titles' => $seriousTitles,
                'received_at' => $now,
            ];
        });

        if ((int) ($result['new_serious'] ?? 0) > 0) {
            try {
                $names = implode('; ', array_map(static fn ($title) => mb_substr((string) $title, 0, 120), (array) ($result['serious_titles'] ?? [])));
                NotificationService::permission(
                    'monitoring.view',
                    'security_alert',
                    'Temuan keamanan baru: ' . (string) ($installation['name'] ?? 'Instalasi'),
                    $result['new_serious'] . ' temuan berisiko tinggi/kritis' . ($names !== '' ? ' — ' . $names : '') . '.',
                    '/monitoring/' . $installationId . '#keamanan'
                );
            } catch (Throwable $e) {
                error_log('Security notification failed: ' . $e->getMessage());
            }
        }
        unset($result['new_serious'], $result['serious_titles']);
        return $result;
    }

    public static function updateFindingStatus(int $installationId, int $findingId, string $status, ?string $note, ?int $adminId): array
    {
        if (!isset(self::STATUSES[$status])) {
            throw new InvalidArgumentException('Status temuan tidak valid.');
        }
        $finding = Database::fetch(
            'SELECT * FROM security_findings WHERE id = ? AND installation_id = ?',
            [$findingId, $installationId]
        );
        if (!$finding) {
            throw new InvalidArgumentException('Temuan keamanan tidak ditemukan.');
        }
        $now = date('Y-m-d H:i:s');
        $note = $note !== null ? (trim($note) === '' ? null : mb_substr(trim($note), 0, 500)) : null;
        $fields = [
            'status' => $status,
            'resolution_note' => $note,
            'updated_at' => $now,
        ];
        if ($status === 'open') {
            $fields['acknowledged_by'] = null;
            $fields['acknowledged_at'] = null;
            $fields['resolved_at'] = null;
        } elseif ($status === 'acknowledged') {
            $fields['acknowledged_by'] = $adminId;
            $fields['acknowledged_at'] = $now;
            $fields['resolved_at'] = null;
        } else {
            if (empty($finding['acknowledged_at'])) {
                $fields['acknowledged_by'] = $adminId;
                $fields['acknowledged_at'] = $now;
            }
            $fields['resolved_at'] = $now;
        }
        Database::update('security_findings', $fields, 'id = ?', [$findingId]);
        $openTotal = self::recountOpen($installationId);
        $updated = Database::fetch('SELECT * FROM security_findings WHERE id = ?', [$findingId]);
        return ['finding' => $updated, 'open_findings' => $openTotal];
    }

    public static function deleteFinding(int $installationId, int $findingId): void
    {
        $finding = Database::fetch(
            'SELECT id FROM security_findings WHERE id = ? AND installation_id = ?',
            [$findingId, $installationId]
        );
        if (!$finding) {
            throw new InvalidArgumentException('Temuan keamanan tidak ditemukan.');
        }
        Database::delete('security_findings', 'id = ?', [$findingId]);
        self::recountOpen($installationId);
    }

    public static function recountOpen(int $installationId): int
    {
        $openTotal = (int) Database::value(
            "SELECT COUNT(*) FROM security_findings WHERE installation_id = ? AND status = 'open'",
            [$installationId]
        );
        Database::update('installations', [
            'security_open_findings' => $openTotal,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$installationId]);
        return $openTotal;
    }

    public static function riskLevelFromFindings(array $findings): string
    {
        if ($findings === []) {
            return 'clean';
        }
        $max = 'info';
        foreach ($findings as $finding) {
            $severity = (string) ($finding['severity'] ?? 'low');
            if (self::severityRank($severity) > self::severityRank($max)) {
                $max = $severity;
            }
        }
        return match ($max) {
            'critical' => 'critical',
            'high' => 'high',
            'medium' => 'medium',
            default => 'low',
        };
    }

    public static function scoreFromFindings(array $findings): int
    {
        $penalties = ['critical' => 40, 'high' => 22, 'medium' => 10, 'low' => 3, 'info' => 1];
        $penalty = 0;
        foreach ($findings as $finding) {
            $penalty += $penalties[(string) ($finding['severity'] ?? 'low')] ?? 3;
        }
        return max(0, 100 - $penalty);
    }

    public static function countFindings(array $findings): array
    {
        $byCategory = array_fill_keys(array_keys(self::CATEGORIES), 0);
        $bySeverity = array_fill_keys(array_keys(self::SEVERITIES), 0);
        foreach ($findings as $finding) {
            $category = (string) ($finding['category'] ?? 'other');
            $severity = (string) ($finding['severity'] ?? 'low');
            if (!isset($byCategory[$category])) $byCategory[$category] = 0;
            if (!isset($bySeverity[$severity])) $bySeverity[$severity] = 0;
            $byCategory[$category]++;
            $bySeverity[$severity]++;
        }
        return [
            'total' => count($findings),
            'by_category' => $byCategory,
            'by_severity' => $bySeverity,
        ];
    }

    public static function severityRank(string $severity): int
    {
        return match ($severity) {
            'critical' => 5,
            'high' => 4,
            'medium' => 3,
            'low' => 2,
            'info' => 1,
            default => 0,
        };
    }

    private static function normalizeFinding(array $raw, string $fallbackIp): ?array
    {
        $title = self::cleanString($raw['title'] ?? null, 200);
        if ($title === null) {
            return null;
        }
        $category = strtolower(trim((string) ($raw['category'] ?? 'other')));
        if (!isset(self::CATEGORIES[$category])) {
            $category = 'other';
        }
        $severity = strtolower(trim((string) ($raw['severity'] ?? 'low')));
        if (!isset(self::SEVERITIES[$severity])) {
            $severity = 'low';
        }
        $description = self::cleanString($raw['description'] ?? null, 2000);
        $location = self::cleanString($raw['location'] ?? null, 500);
        $actor = self::cleanString($raw['actor'] ?? null, 150);
        $ip = self::cleanString($raw['ip_address'] ?? null, 45) ?? $fallbackIp;
        if ($ip !== null && filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $ip = filter_var($fallbackIp, FILTER_VALIDATE_IP) !== false ? $fallbackIp : null;
        }
        $evidence = self::flattenEvidence($raw['evidence'] ?? null, 2000);
        $occurredAt = self::normalizeDate($raw['occurred_at'] ?? null);
        $fingerprint = strtolower(trim((string) ($raw['fingerprint'] ?? '')));
        if (!preg_match('/^[a-f0-9]{64}$/', $fingerprint)) {
            $fingerprint = hash('sha256', implode('|', [
                $category,
                $title,
                $location ?? '',
                $actor ?? '',
                $ip ?? '',
                (string) ($raw['key'] ?? ''),
            ]));
        }
        return [
            'category' => $category,
            'severity' => $severity,
            'fingerprint' => $fingerprint,
            'title' => $title,
            'description' => $description,
            'evidence' => $evidence,
            'location' => $location,
            'ip_address' => $ip,
            'actor' => $actor,
            'occurred_at' => $occurredAt,
        ];
    }

    private static function cleanString(mixed $value, int $max): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        $value = str_replace("\0", '', trim((string) $value));
        if ($value === '') {
            return null;
        }
        return mb_substr($value, 0, $max);
    }

    private static function flattenEvidence(mixed $value, int $max): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_array($value) || is_object($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $value = is_string($encoded) ? $encoded : null;
        }
        return self::cleanString($value, $max);
    }

    private static function normalizeDate(mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }
        $year = (int) date('Y', $ts);
        if ($year < 2000 || $year > 2100) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
    }

    private static function safeJson(mixed $value, int $max): ?string
    {
        if (!is_array($value) || $value === []) {
            return null;
        }
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded) || $encoded === '{}' || $encoded === '[]') {
            return null;
        }
        return mb_substr($encoded, 0, $max);
    }
}
