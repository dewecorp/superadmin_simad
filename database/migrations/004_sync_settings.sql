-- Pengaturan sinkronisasi fitur dengan instalasi SIMAD yang berjalan di hosting.
INSERT INTO system_settings (setting_key, setting_value, setting_group, setting_type, label) VALUES
('sync_auto_request', '1', 'sync', 'boolean', 'Minta manifest otomatis setelah konfigurasi paket berubah'),
('sync_request_interval_hours', '24', 'sync', 'number', 'Jeda minimal permintaan sinkronisasi per instalasi (jam)'),
('sync_offline_tolerance_days', '30', 'sync', 'number', 'Toleransi cache offline SIMAD (hari)')
ON DUPLICATE KEY UPDATE label = VALUES(label);
