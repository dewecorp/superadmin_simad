# Pembaruan Sistem

Fitur ini memungkinkan server produksi menarik pembaruan kode dari repositori
resmi tanpa upload manual ke cPanel.

## Alur

1. Developer melakukan `git push` ke cabang `main`.
2. Super admin membuka menu pengguna di navbar, lalu menekan **Perbarui Sistem**
   (di bawah **Pengaturan**).
3. Sistem memeriksa commit terbaru, mengunduh arsip, memvalidasi, mencadangkan
   file yang akan ditimpa, menyalin file, dan menjalankan migrasi SQL lokal.
4. Setelah berhasil, versi dan build pada menu berubah dan halaman dimuat ulang.

Versi patch naik otomatis setiap commit yang dipasang. Jika `version.json` di
repositori dinaikkan ke versi yang lebih tinggi, versi tersebut yang dipakai.

## Yang ikut diperbarui

- `app/`, `config/` (kecuali `config/signing_public_keys.php`), `database/`,
  `docs/`, `public/`, `resources/`, `routes/`, `scripts/`, `tests/`
- `version.json`, `README.md`, `.env.example`, `.gitignore`

## Yang tidak pernah ditimpa

- `.env` dan seluruh kredensial lokal
- `storage/` (log, backup, kunci, file privat, cache)
- `config/signing_public_keys.php` (disinkronkan runtime dari pin kanonik
  `config/signing_keys.php`)
- `public/uploads/`, `public/cache/`, `.htaccess`
- `vendor/`, `node_modules/`, `.git/`

## Keamanan

- Repositori, cabang, host unduhan, dan identitas penulis dikunci di
  `config/system_update.php`.
- Hanya commit pada cabang resmi yang ditulis identitas yang diizinkan yang
  dapat dipasang.
- Pembaruan wajib fast-forward; versi tidak dapat diturunkan atau diarahkan ke
  riwayat lain.
- Arsip ditolak bila mengandung path traversal, symlink, file di luar folder
  yang diizinkan, `.env`, kunci tanda tangan, atau file sistem.
- Setiap file yang ditimpa dicadangkan ke
  `storage/backups/system-update-YYYYmmdd-HHMMSS/`. Bila proses gagal, file
  dikembalikan otomatis.
- Proses memakai lock agar dua pembaruan tidak berjalan bersamaan.
- Hanya role `super-admin` yang dapat memeriksa dan memasang pembaruan.
- Seluruh tindakan dicatat di audit log.

## Catatan deploy

- Pastikan `database/migrations/*.sql` ikut di-commit. File SQL skema sudah
  dikecualikan dari `.gitignore`; dump database tetap diabaikan.
- Jangan mengubah `.env` produksi dari repositori.
- Jika migrasi DDL gagal di tengah proses, file kode dikembalikan tetapi
  perubahan database yang sudah terlanjur dieksekusi perlu diperiksa manual
  (MySQL tidak mendukung rollback DDL transaksional).
