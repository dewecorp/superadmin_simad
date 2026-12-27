-- Laporan status lisensi dari sisi instalasi SIMAD (hasil penegakan lokal).
-- Dipakai Monitoring untuk melihat instalasi yang sudah grace/terkunci dan
-- memastikan penegakan di klien berjalan. Tidak ada konten madrasah.

ALTER TABLE installations
    ADD COLUMN license_client_status VARCHAR(30) NULL AFTER last_update_status,
    ADD COLUMN license_client_ends_at DATETIME NULL AFTER license_client_status,
    ADD COLUMN license_client_days_overdue INT UNSIGNED NULL AFTER license_client_ends_at,
    ADD COLUMN license_client_read_only TINYINT(1) NULL AFTER license_client_days_overdue,
    ADD COLUMN license_client_lockdown TINYINT(1) NULL AFTER license_client_read_only,
    ADD COLUMN license_reported_at DATETIME NULL AFTER license_client_lockdown,
    ADD INDEX idx_installations_license_client (license_client_status, license_client_lockdown);

ALTER TABLE installation_heartbeats
    ADD COLUMN license_ends_at DATETIME NULL AFTER license_status,
    ADD COLUMN license_days_overdue INT UNSIGNED NULL AFTER license_ends_at,
    ADD COLUMN license_read_only TINYINT(1) NULL AFTER license_days_overdue,
    ADD COLUMN license_lockdown TINYINT(1) NULL AFTER license_read_only,
    ADD COLUMN license_grace_days INT UNSIGNED NULL AFTER license_lockdown;
