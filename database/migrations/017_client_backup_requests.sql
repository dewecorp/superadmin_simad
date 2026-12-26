-- Antrean permintaan backup database client yang dipicu dari Superadmin.
-- Client mengambil permintaan lewat heartbeat, membuat backup lokal, lalu
-- melaporkan status/metadata saja. Isi database tidak disimpan di Superadmin.

CREATE TABLE IF NOT EXISTS installation_backup_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    installation_id INT UNSIGNED NOT NULL,
    requested_by INT UNSIGNED NULL,
    reason VARCHAR(255) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    backup_file VARCHAR(191) NULL,
    backup_size_mb DECIMAL(12,2) NULL,
    backup_duration_ms INT UNSIGNED NULL,
    backup_method VARCHAR(30) NULL,
    backup_count INT UNSIGNED NULL,
    error_message VARCHAR(1000) NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivered_at DATETIME NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ibr_installation_status (installation_id, status),
    INDEX idx_ibr_status_requested (status, requested_at),
    CONSTRAINT fk_ibr_installation FOREIGN KEY (installation_id) REFERENCES installations(id) ON DELETE CASCADE,
    CONSTRAINT fk_ibr_admin FOREIGN KEY (requested_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
