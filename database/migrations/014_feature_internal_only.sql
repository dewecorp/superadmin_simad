-- Fitur khusus proyek utama/paket internal. Tidak boleh masuk paket pelanggan.
ALTER TABLE features
    ADD COLUMN internal_only TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
