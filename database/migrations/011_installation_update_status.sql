-- Simpan status update terakhir yang dilaporkan instalasi SIMAD agar
-- Superadmin dapat membacanya tanpa bergantung pada consent monitoring.
ALTER TABLE installations
    ADD COLUMN last_update_status VARCHAR(30) NULL AFTER last_update_check_at;
