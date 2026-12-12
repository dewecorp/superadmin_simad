-- Paket add-on: paket berisi fitur tambahan/custom yang dipasang ke lisensi
-- pelanggan tertentu, bukan ke seluruh pelanggan pemakai paket utama.
-- Fitur add-on hanya diekspor untuk lisensi yang memasangnya.

ALTER TABLE packages
    ADD COLUMN is_addon TINYINT(1) NOT NULL DEFAULT 0 AFTER is_trial,
    ADD INDEX idx_packages_is_addon (is_addon);

CREATE TABLE IF NOT EXISTS license_addons (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    license_id INT UNSIGNED NOT NULL,
    package_id INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    notes VARCHAR(255) NULL,
    added_by INT UNSIGNED NULL,
    revoked_by INT UNSIGNED NULL,
    activated_at DATETIME NULL,
    revoked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_license_addon (license_id, package_id),
    INDEX idx_license_addons_license (license_id, status),
    INDEX idx_license_addons_package (package_id, status),
    CONSTRAINT fk_license_addons_license FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE,
    CONSTRAINT fk_license_addons_package FOREIGN KEY (package_id) REFERENCES packages(id) ON DELETE RESTRICT,
    CONSTRAINT fk_license_addons_added_by FOREIGN KEY (added_by) REFERENCES admins(id) ON DELETE SET NULL,
    CONSTRAINT fk_license_addons_revoked_by FOREIGN KEY (revoked_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
