-- Feature registry and dynamic package configuration.
-- Feature identity is the permanent code, never the menu label or URL.

CREATE TABLE IF NOT EXISTS features (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(120) NOT NULL,
    name VARCHAR(180) NOT NULL,
    description TEXT NULL,
    category VARCHAR(80) NULL,
    module VARCHAR(120) NULL,
    version VARCHAR(30) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'unassigned' COMMENT 'unassigned|active|inactive',
    source VARCHAR(40) NOT NULL DEFAULT 'simad',
    first_seen_at DATETIME NULL,
    last_seen_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    UNIQUE KEY uq_features_code (code),
    INDEX idx_features_status (status),
    INDEX idx_features_category (category),
    INDEX idx_features_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE package_features
    ADD COLUMN feature_id INT UNSIGNED NULL AFTER package_id,
    MODIFY COLUMN feature VARCHAR(191) NULL,
    ADD UNIQUE KEY uq_package_feature (package_id, feature_id),
    ADD CONSTRAINT fk_package_features_feature FOREIGN KEY (feature_id) REFERENCES features(id) ON DELETE CASCADE;

ALTER TABLE packages
    ADD COLUMN is_internal TINYINT(1) NOT NULL DEFAULT 0 AFTER storage_limit_gb,
    ADD COLUMN is_trial TINYINT(1) NOT NULL DEFAULT 0 AFTER is_internal;

CREATE TABLE IF NOT EXISTS feature_sync_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    installation_id INT UNSIGNED NOT NULL,
    license_id INT UNSIGNED NULL,
    manifest_version VARCHAR(40) NULL,
    received_count INT NOT NULL DEFAULT 0,
    created_count INT NOT NULL DEFAULT 0,
    updated_count INT NOT NULL DEFAULT 0,
    payload_hash CHAR(64) NOT NULL,
    ip_address VARCHAR(45) NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_feature_sync_installation (installation_id),
    CONSTRAINT fk_feature_sync_installation FOREIGN KEY (installation_id) REFERENCES installations(id) ON DELETE CASCADE,
    CONSTRAINT fk_feature_sync_license FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS package_config_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    version INT UNSIGNED NOT NULL,
    checksum CHAR(64) NOT NULL,
    snapshot LONGTEXT NOT NULL,
    reason VARCHAR(191) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_package_config_version (version),
    CONSTRAINT fk_package_config_admin FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE installations
    ADD COLUMN feature_config_version INT UNSIGNED NULL AFTER api_secret_rotated_at,
    ADD COLUMN feature_sync_requested_at DATETIME NULL AFTER feature_config_version;
