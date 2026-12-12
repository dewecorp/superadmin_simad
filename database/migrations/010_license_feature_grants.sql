-- Fitur khusus pelanggan.
-- Fitur hasil pengembangan atas permintaan pelanggan hanya diberikan kepada
-- lisensi pelanggan yang mengajukan, bukan kepada seluruh pemakai paket.
-- Pemberian melekat pada lisensi sehingga tetap berlaku saat pelanggan
-- berganti paket utama.

CREATE TABLE IF NOT EXISTS license_features (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    license_id INT UNSIGNED NOT NULL,
    feature_id INT UNSIGNED NOT NULL,
    feature_request_id INT UNSIGNED NULL,
    source VARCHAR(40) NOT NULL DEFAULT 'feature_request',
    status VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active|revoked',
    notes VARCHAR(255) NULL,
    granted_by INT UNSIGNED NULL,
    granted_at DATETIME NULL,
    revoked_by INT UNSIGNED NULL,
    revoked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_license_feature (license_id, feature_id),
    INDEX idx_license_features_license (license_id, status),
    INDEX idx_license_features_feature (feature_id, status),
    INDEX idx_license_features_request (feature_request_id),
    CONSTRAINT fk_license_features_license FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE,
    CONSTRAINT fk_license_features_feature FOREIGN KEY (feature_id) REFERENCES features(id) ON DELETE CASCADE,
    CONSTRAINT fk_license_features_request FOREIGN KEY (feature_request_id) REFERENCES feature_requests(id) ON DELETE SET NULL,
    CONSTRAINT fk_license_features_granted_by FOREIGN KEY (granted_by) REFERENCES admins(id) ON DELETE SET NULL,
    CONSTRAINT fk_license_features_revoked_by FOREIGN KEY (revoked_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
