-- Diagnosa keamanan per instalasi SIMAD (laporan dari agen client bertanda tangan).
-- Metadata keamanan saja; tidak menyimpan konten madrasah.

ALTER TABLE installations
    ADD COLUMN security_last_scan_at DATETIME NULL AFTER last_seen_at,
    ADD COLUMN security_risk_level VARCHAR(20) NULL AFTER security_last_scan_at,
    ADD COLUMN security_score TINYINT UNSIGNED NULL AFTER security_risk_level,
    ADD COLUMN security_open_findings INT UNSIGNED NOT NULL DEFAULT 0 AFTER security_score,
    ADD COLUMN security_agent_version VARCHAR(30) NULL AFTER security_open_findings,
    ADD INDEX idx_installations_security_risk (security_risk_level);

CREATE TABLE IF NOT EXISTS security_scans (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    installation_id INT UNSIGNED NOT NULL,
    license_id INT UNSIGNED NULL,
    agent_version VARCHAR(30) NULL,
    app_version VARCHAR(30) NULL,
    php_version VARCHAR(30) NULL,
    risk_level VARCHAR(20) NOT NULL DEFAULT 'clean',
    score TINYINT UNSIGNED NOT NULL DEFAULT 100,
    findings_count INT UNSIGNED NOT NULL DEFAULT 0,
    counts_json TEXT NULL,
    meta_json TEXT NULL,
    scan_started_at DATETIME NULL,
    scan_finished_at DATETIME NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45) NULL,
    report_hash CHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_security_scans_installation (installation_id, received_at),
    CONSTRAINT fk_security_scans_installation FOREIGN KEY (installation_id) REFERENCES installations(id) ON DELETE CASCADE,
    CONSTRAINT fk_security_scans_license FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS security_findings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    installation_id INT UNSIGNED NOT NULL,
    scan_id BIGINT UNSIGNED NULL,
    category VARCHAR(30) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'medium',
    status VARCHAR(20) NOT NULL DEFAULT 'open',
    fingerprint CHAR(64) NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    evidence TEXT NULL,
    location VARCHAR(500) NULL,
    ip_address VARCHAR(45) NULL,
    actor VARCHAR(150) NULL,
    occurred_at DATETIME NULL,
    first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    occurrences INT UNSIGNED NOT NULL DEFAULT 1,
    acknowledged_by INT UNSIGNED NULL,
    acknowledged_at DATETIME NULL,
    resolved_at DATETIME NULL,
    resolution_note VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_security_finding_installation_fingerprint (installation_id, fingerprint),
    INDEX idx_security_findings_status (installation_id, status),
    INDEX idx_security_findings_category (installation_id, category),
    INDEX idx_security_findings_severity (installation_id, severity),
    INDEX idx_security_findings_last_seen (installation_id, last_seen_at),
    CONSTRAINT fk_security_findings_installation FOREIGN KEY (installation_id) REFERENCES installations(id) ON DELETE CASCADE,
    CONSTRAINT fk_security_findings_scan FOREIGN KEY (scan_id) REFERENCES security_scans(id) ON DELETE SET NULL,
    CONSTRAINT fk_security_findings_ack_admin FOREIGN KEY (acknowledged_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
