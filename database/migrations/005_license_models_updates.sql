-- Model lisensi komersial, token perpetual, kebijakan update, dan metadata rilis bertanda tangan.
-- Kolom licenses.type tetap dipakai untuk tipe hosting (cloud|self_hosted).

ALTER TABLE licenses
    ADD COLUMN license_type VARCHAR(20) NOT NULL DEFAULT 'subscription' AFTER type,
    ADD COLUMN update_entitlement VARCHAR(20) NOT NULL DEFAULT 'included' AFTER license_type,
    ADD COLUMN perpetual_token TEXT NULL AFTER update_entitlement,
    ADD COLUMN perpetual_issued_at DATETIME NULL AFTER perpetual_token,
    ADD COLUMN perpetual_payload_hash CHAR(64) NULL AFTER perpetual_issued_at,
    ADD COLUMN update_entitlement_updated_at DATETIME NULL AFTER perpetual_payload_hash,
    ADD INDEX idx_licenses_model (license_type),
    ADD INDEX idx_licenses_update_entitlement (update_entitlement);

ALTER TABLE packages
    ADD COLUMN perpetual_price DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER regular_price,
    ADD COLUMN update_upgrade_price DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER perpetual_price;

ALTER TABLE installations
    ADD COLUMN update_policy VARCHAR(30) NOT NULL DEFAULT 'APPROVAL_REQUIRED' AFTER fingerprint,
    ADD COLUMN pinned_version VARCHAR(30) NULL AFTER update_policy,
    ADD COLUMN update_channel VARCHAR(20) NOT NULL DEFAULT 'stable' AFTER pinned_version,
    ADD COLUMN current_release_id INT UNSIGNED NULL AFTER update_channel,
    ADD COLUMN last_update_check_at DATETIME NULL AFTER current_release_id,
    ADD COLUMN maintenance_mode TINYINT(1) NOT NULL DEFAULT 0 AFTER last_update_check_at,
    ADD INDEX idx_installations_update_policy (update_policy);

ALTER TABLE software_releases
    ADD COLUMN db_schema_version VARCHAR(30) NULL AFTER database_changes,
    ADD COLUMN min_php_version VARCHAR(30) NULL AFTER min_version,
    ADD COLUMN dependencies TEXT NULL AFTER min_php_version,
    ADD COLUMN target_package_codes TEXT NULL AFTER dependencies,
    ADD COLUMN signature VARCHAR(255) NULL AFTER target_package_codes,
    ADD COLUMN signature_algorithm VARCHAR(30) NOT NULL DEFAULT 'ed25519' AFTER signature,
    ADD COLUMN signing_key_id VARCHAR(40) NULL AFTER signature_algorithm,
    ADD COLUMN signed_at DATETIME NULL AFTER signing_key_id,
    ADD COLUMN archive_path VARCHAR(255) NULL AFTER signed_at;

ALTER TABLE release_files
    ADD COLUMN signature VARCHAR(255) NULL AFTER checksum_sha256,
    ADD COLUMN signature_algorithm VARCHAR(30) NOT NULL DEFAULT 'ed25519' AFTER signature,
    ADD COLUMN signing_key_id VARCHAR(40) NULL AFTER signature_algorithm,
    ADD COLUMN signed_at DATETIME NULL AFTER signing_key_id;

ALTER TABLE update_deployments
    ADD COLUMN from_version VARCHAR(30) NULL AFTER target_version,
    ADD COLUMN signature_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER from_version,
    ADD COLUMN backup_path VARCHAR(255) NULL AFTER error_message,
    ADD COLUMN backup_db_path VARCHAR(255) NULL AFTER backup_path,
    ADD COLUMN health_status VARCHAR(30) NULL AFTER backup_db_path,
    ADD COLUMN rolled_back_at DATETIME NULL AFTER health_status,
    ADD COLUMN policy_snapshot TEXT NULL AFTER rolled_back_at;

ALTER TABLE invoices
    ADD COLUMN upgrade_purchase_id INT UNSIGNED NULL AFTER subscription_id;

CREATE TABLE IF NOT EXISTS release_target_packages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    release_id INT UNSIGNED NOT NULL,
    package_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_release_target_package (release_id, package_id),
    CONSTRAINT fk_rtp_release FOREIGN KEY (release_id) REFERENCES software_releases(id) ON DELETE CASCADE,
    CONSTRAINT fk_rtp_package FOREIGN KEY (package_id) REFERENCES packages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS license_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    license_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    key_id VARCHAR(40) NOT NULL,
    purpose VARCHAR(30) NOT NULL DEFAULT 'perpetual',
    issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at DATETIME NULL,
    INDEX idx_license_tokens_license (license_id, issued_at),
    CONSTRAINT fk_license_tokens_license FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS update_entitlement_histories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    license_id INT UNSIGNED NOT NULL,
    old_entitlement VARCHAR(20) NULL,
    new_entitlement VARCHAR(20) NOT NULL,
    source VARCHAR(40) NOT NULL DEFAULT 'manual',
    notes VARCHAR(255) NULL,
    admin_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ueh_license (license_id, created_at),
    CONSTRAINT fk_ueh_license FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE,
    CONSTRAINT fk_ueh_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS perpetual_upgrade_purchases (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purchase_number VARCHAR(40) NOT NULL UNIQUE,
    customer_id INT UNSIGNED NOT NULL,
    license_id INT UNSIGNED NOT NULL,
    package_id INT UNSIGNED NOT NULL,
    from_version VARCHAR(30) NULL,
    to_version VARCHAR(30) NOT NULL,
    amount DECIMAL(15,2) NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    invoice_id INT UNSIGNED NULL,
    payment_id BIGINT UNSIGNED NULL,
    notes TEXT NULL,
    requested_by INT UNSIGNED NULL,
    applied_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pup_customer (customer_id),
    INDEX idx_pup_license (license_id),
    INDEX idx_pup_status (status),
    CONSTRAINT fk_pup_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_pup_license FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE,
    CONSTRAINT fk_pup_package FOREIGN KEY (package_id) REFERENCES packages(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pup_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL,
    CONSTRAINT fk_pup_admin FOREIGN KEY (requested_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS installation_update_policy_histories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    installation_id INT UNSIGNED NOT NULL,
    old_policy VARCHAR(30) NULL,
    new_policy VARCHAR(30) NOT NULL,
    old_pinned_version VARCHAR(30) NULL,
    new_pinned_version VARCHAR(30) NULL,
    admin_id INT UNSIGNED NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_iuph_installation (installation_id, created_at),
    CONSTRAINT fk_iuph_installation FOREIGN KEY (installation_id) REFERENCES installations(id) ON DELETE CASCADE,
    CONSTRAINT fk_iuph_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS simad_update_clients (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    installation_id INT UNSIGNED NOT NULL,
    license_id INT UNSIGNED NULL,
    release_id INT UNSIGNED NULL,
    action VARCHAR(30) NOT NULL,
    status VARCHAR(30) NOT NULL,
    from_version VARCHAR(30) NULL,
    to_version VARCHAR(30) NULL,
    signature_verified TINYINT(1) NOT NULL DEFAULT 0,
    checksum_verified TINYINT(1) NOT NULL DEFAULT 0,
    backup_path VARCHAR(255) NULL,
    backup_db_path VARCHAR(255) NULL,
    health_status VARCHAR(30) NULL,
    message TEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_suc_installation (installation_id, created_at),
    CONSTRAINT fk_suc_installation FOREIGN KEY (installation_id) REFERENCES installations(id) ON DELETE CASCADE,
    CONSTRAINT fk_suc_license FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE SET NULL,
    CONSTRAINT fk_suc_release FOREIGN KEY (release_id) REFERENCES software_releases(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO system_settings (setting_key, setting_value, setting_group, setting_type, label) VALUES
('update_default_policy', 'APPROVAL_REQUIRED', 'license', 'text', 'Kebijakan update default untuk instalasi baru'),
('update_require_signature', '1', 'license', 'boolean', 'Wajibkan tanda tangan digital pada setiap rilis'),
('update_allow_rollback', '1', 'license', 'boolean', 'Izinkan rollback update dari sisi instalasi'),
('update_retain_archives', '1', 'license', 'boolean', 'Simpan arsip rilis lama untuk rollback')
ON DUPLICATE KEY UPDATE label = VALUES(label);
