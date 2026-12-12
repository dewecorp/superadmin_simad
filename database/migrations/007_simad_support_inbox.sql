-- Tiket dan permintaan fitur yang dikirim dari instalasi SIMAD.
ALTER TABLE tickets
    ADD COLUMN installation_id INT UNSIGNED NULL AFTER customer_id,
    ADD COLUMN source VARCHAR(20) NOT NULL DEFAULT 'superadmin' AFTER reported_by,
    ADD INDEX idx_tickets_installation (installation_id),
    ADD CONSTRAINT fk_tickets_installation FOREIGN KEY (installation_id) REFERENCES installations(id) ON DELETE SET NULL;

ALTER TABLE feature_requests
    ADD COLUMN installation_id INT UNSIGNED NULL AFTER customer_id,
    ADD COLUMN source VARCHAR(20) NOT NULL DEFAULT 'superadmin' AFTER quote_status,
    ADD INDEX idx_fr_installation (installation_id),
    ADD CONSTRAINT fk_fr_installation FOREIGN KEY (installation_id) REFERENCES installations(id) ON DELETE SET NULL;
