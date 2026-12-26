-- Metadata backup database lokal SIMAD (status saja; isi database tidak dikirim).

ALTER TABLE installations
    ADD COLUMN backup_last_at DATETIME NULL AFTER backup_status,
    ADD COLUMN backup_last_size_mb DECIMAL(12,2) NULL AFTER backup_last_at,
    ADD COLUMN backup_count INT UNSIGNED NULL AFTER backup_last_size_mb,
    ADD COLUMN backup_auto_enabled TINYINT(1) NULL AFTER backup_count;

ALTER TABLE installation_heartbeats
    ADD COLUMN backup_last_at DATETIME NULL AFTER backup_status,
    ADD COLUMN backup_last_size_mb DECIMAL(12,2) NULL AFTER backup_last_at,
    ADD COLUMN backup_count INT UNSIGNED NULL AFTER backup_last_size_mb,
    ADD COLUMN backup_auto_enabled TINYINT(1) NULL AFTER backup_count;
