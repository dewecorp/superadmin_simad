-- Sumber rilis aplikasi pelanggan (SIMAD) yang dikenali otomatis.
-- Halaman Rilis & Update tidak lagi memakai unggahan ZIP manual.

ALTER TABLE software_releases
    ADD COLUMN source_repository VARCHAR(150) NULL AFTER archive_path,
    ADD COLUMN source_branch VARCHAR(100) NULL AFTER source_repository,
    ADD COLUMN source_commit CHAR(40) NULL AFTER source_branch,
    ADD UNIQUE KEY uq_releases_source_commit (source_commit);
