# SIMAD Business Management (Super Admin)

Aplikasi internal terpisah untuk mengelola pelanggan SIMAD, yayasan/madrasah,
produk/paket, lisensi, langganan, invoice/pembayaran, tiket, permintaan fitur,
rilis/update, monitoring, promo/referral, laporan, pengaturan, administrator, dan audit log.

- PHP native modular MVC, tanpa framework berat
- MySQL/MariaDB, PDO prepared statement
- Tailwind CSS, SweetAlert2, Chart.js, Lucide
- API License Server bertanda tangan HMAC-SHA256
- Registry fitur & paket dinamis yang terhubung ke SIMAD Madrasah lewat API bertanda tangan

## Kebutuhan

- PHP 8.1+ (diuji PHP 8.4.27) dengan ekstensi `pdo_mysql`, `openssl`, `fileinfo`, `zip`, `curl`, `sodium`, `mbstring`, `gd`
- MySQL 8.0+ / MariaDB 10.6+
- Apache `mod_rewrite` atau web server dengan rewrite ke `public/index.php`
- HTTPS untuk produksi

## Instalasi (tanpa terminal)

1. Upload dan ekstrak aplikasi ke folder hosting (misalnya `public_html/superadmin`).
2. Di cPanel buka **MySQL® Databases**, buat database dan user, lalu tambahkan user ke database dengan **ALL PRIVILEGES**.
3. Buka URL aplikasi di browser, misalnya `https://superadmin.example.com`.
4. Isi formulir instalasi: data database dan akun pemilik. Klik **Pasang sekarang**.
5. Selesai. Aplikasi otomatis membuat `.env`, tabel, data awal, akun super admin, dan kunci lisensi. Masuk dengan akun tersebut.

Jika password pemilik hilang, buka `/recover`, masukkan username/password database dari cPanel, lalu tentukan password baru. Tidak perlu terminal.

Tidak perlu membuat `.env`, menjalankan migrasi, atau mengedit file konfigurasi manual.

Persyaratan folder: `storage/`, `config/signing_public_keys.php`, `public/uploads/`, dan `public/cache/` dapat ditulis web server. Halaman instalasi memeriksa ini otomatis.

Alternatif CLI (opsional):

```bash
php scripts/migrate.php
php scripts/seed.php
php scripts/create_admin.php "Nama Owner" owner@example.com owner "KataSandiKuat123!"
```

Setelah masuk, lengkapi **Pengaturan** (identitas bisnis, rekening, invoice, lisensi,
notifikasi), lalu buat produk/paket, harga, dan pelanggan.

> Paket hasil seed berstatus `draft` dengan harga `0` dan wajib dikonfigurasi.
> Tidak ada harga atau data produksi palsu.

## Struktur

```
app/Core          router, database, auth, CSRF, validator, upload, API guard
app/Controllers   controller web dan App\Controllers\Api
app/Services      lisensi, invoice, langganan, dashboard, notifikasi, nomor urut
resources/views   layout, komponen, halaman per modul
routes/web.php    route panel admin
routes/api.php    License Server API
database/         migrasi SQL
storage/private   upload dan backup, tidak dapat diakses langsung
docs/             arsitektur, ERD, roadmap, dokumentasi API
```

## Modul

- Dashboard, pencarian global, notifikasi
- Pelanggan, kontak, aktivitas, ekspor CSV
- Yayasan dan madrasah, aturan satu yayasan, riwayat perpindahan
- Produk, paket, harga, pemilihan fitur dari katalog
- Katalog fitur: manifest SIMAD, status belum ditetapkan/aktif/nonaktif, riwayat konfigurasi
- Pengaturan sinkronisasi SIMAD: kebijakan permintaan manifest, toleransi cache offline,
  status setiap instalasi hosting, dan permintaan sinkronisasi per instalasi
- Lisensi: aktivasi, token sekali pakai, validasi, perpanjangan, transfer domain, rotasi secret
- Model lisensi: langganan, perpetual/lifetime, internal Owner, trial; token perpetual Ed25519
  yang dapat diverifikasi offline; hak update terpisah dan riwayat perubahannya
- Upgrade perpetual berbayar: invoice, verifikasi pembayaran, pembaruan hak update, riwayat
- Langganan: perpanjangan, ganti paket, berhenti, riwayat
- Invoice, item, pembayaran transfer manual, verifikasi, piutang, pendapatan, cetak
- Tiket: percakapan, lampiran, internal note, status, PIC, rating
- Permintaan fitur: pipeline, penawaran, estimasi, catatan pengembang
- Rilis: unggah ZIP, checksum SHA-256, tanda tangan Ed25519, skema DB, dependensi,
  paket target, publikasi, distribusi, status deployment, arsip lama
- Kebijakan update per instalasi: `LATEST_ALLOWED`, `APPROVAL_REQUIRED`, `PINNED_VERSION`,
  channel, versi pin, dan riwayat perubahan
- Monitoring: daftar instalasi, heartbeat, metadata dengan persetujuan, rotasi secret,
  kebijakan update, dan peristiwa update client
- Promo dan referral
- Laporan: periode, KPI, chart, CSV, print/PDF
- Pengaturan, audit log, backup database
- Administrator, peran, status akun, profil

## Keamanan

- Izin diperiksa server-side pada setiap aksi, bukan hanya menyembunyikan menu.
- CSRF pada semua POST web; API memakai HMAC, timestamp, nonce, dan rate limit.
- Password Argon2id (fallback bcrypt); sesi diregenerasi saat login.
- Upload disimpan di `storage/private` dan disajikan lewat controller berizin.
- Secret API disimpan terenkripsi AES-256-GCM memakai `APP_KEY`.
- Backup SQL dan bukti pembayaran tidak dapat diakses langsung dari web.
- Verifikasi pembayaran manual adalah satu-satunya jalur yang mengaktifkan/memperpanjang lisensi.
  Unggah bukti pembayaran saja tidak mengaktifkan lisensi.
- Lisensi kedaluwarsa tidak menghapus data madrasah secara otomatis.
- Kunci privat Ed25519 hanya di `storage/keys` (tidak di-commit). Public key kanonik
  dipatok di `config/signing_keys.php`, dipublikasikan di `config/signing_public_keys.php`,
  dan disalin ke SIMAD untuk verifikasi offline. Semua deployment Superadmin wajib memakai
  pasangan kunci yang sama; instance tidak boleh membuat keypair baru sendiri.
- Upgrade perpetual berbayar membuat invoice terlebih dahulu; hak update berubah hanya
  setelah pembayaran diverifikasi finance.
- Update client memverifikasi hak update, kebijakan, kompatibilitas, SHA-256, dan tanda
  tangan sebelum memasang. Backup file dan database dibuat; config, unggahan, dan data
  pelanggan tidak ditimpa atau dihapus.

## API

Dokumentasi lengkap: [`docs/API.md`](docs/API.md).

Endpoint:

```
GET  /api/v1/health
POST /api/v1/license/activate
POST /api/v1/license/validate
POST /api/v1/installation/heartbeat
GET  /api/v1/packages
POST /api/v1/features/sync
GET  /api/v1/package/config
GET  /api/v1/license/token
GET  /api/v1/update/policy
GET  /api/v1/release/latest
GET  /api/v1/release/download/{id}
POST /api/v1/update/report
```

## Integrasi registry fitur ke SIMAD

Superadmin adalah sumber kebenaran untuk fitur yang dijual dan susunan paket.

1. Di SIMAD, isi environment server:

```env
SIMAD_FEATURE_SUPERADMIN=https://business.example.com
SIMAD_FEATURE_INSTALLATION_ID=INS-...
SIMAD_FEATURE_API_SECRET=<secret hasil aktivasi>
SIMAD_FEATURE_CACHE_MAX_AGE_DAYS=30
```

2. Jalankan sinkronisasi pertama:

```bash
php /path/simad/scripts/sync_features.php
```

Atau buka `admin/feature_registry.php` di SIMAD dan tekan **Sinkronisasi sekarang**.
Cron harian disarankan:

```cron
15 2 * * * /usr/bin/php /path/simad/scripts/sync_features.php >> /path/simad/cache/feature_sync.log 2>&1
```

3. Di Superadmin, buka **Pengaturan → Sinkronisasi SIMAD** untuk mengatur jeda permintaan
   manifest, permintaan otomatis saat konfigurasi berubah, dan toleransi cache offline.
   Halaman ini juga menampilkan seluruh instalasi hosting, versi konfigurasi yang sudah
   ditarik, manifest terakhir, dan tombol permintaan sinkronisasi per instalasi.

4. Di Superadmin, buka **Katalog Fitur**. Fitur baru berstatus **Belum Ditetapkan**.
   Owner mengaktifkan fitur, lalu mencentangnya pada paket. Paket Internal otomatis
   menerima seluruh fitur aktif tanpa tagihan langganan: membuat/memperpanjang langganan
   Internal langsung aktif tanpa invoice, sedangkan paket berbayar tetap menunggu
   pembayaran yang diverifikasi.

5. SIMAD memakai cache bertanda tangan. Jika API Superadmin sementara tidak tersedia,
   konfigurasi terakhir tetap dipakai sampai batas toleransi offline. Fitur yang tidak
   termasuk paket diblokir di server, termasuk akses langsung URL/API, dan menampilkan
   halaman pemberitahuan upgrade. Data tidak dihapus.

## Integrasi update daring ke SIMAD

1. Pastikan semua deployment Superadmin memakai kunci kanonik yang sama:
   salin `storage/keys/release_ed25519.json` dan `storage/keys/license_ed25519.json`
   dari instalasi Superadmin utama ke `storage/keys/` deployment lain. Public key
   dipatok di `config/signing_keys.php` dan disalin ke SIMAD
   (`php scripts/generate_signing_keys.php --simad D:/laragon/www/simad/config`).
   Jangan membuat keypair baru per hosting; tanda tangan rilis harus valid di semua
   instalasi SIMAD.
2. Atur kebijakan update per instalasi di **Monitoring → detail instalasi**:
   `LATEST_ALLOWED`, `APPROVAL_REQUIRED`, atau `PINNED_VERSION`; pilih channel dan
   versi pin bila perlu. Setiap perubahan masuk riwayat.
3. Buat rilis di **Rilis & Update**: unggah ZIP, isi versi minimum, skema DB, PHP
   minimum, dependensi, kode paket target, lalu publikasikan. Rilis wajib memiliki
   checksum SHA-256 dan tanda tangan Ed25519.
4. Di SIMAD buka **Update Center** (`admin/update_center.php`), tekan
   **Periksa Pembaruan**, lalu **Pasang Pembaruan**. Atau lewat CLI:

```bash
php /path/simad/scripts/update.php check
php /path/simad/scripts/update.php apply
php /path/simad/scripts/update.php rollback
php /path/simad/scripts/update.php history
```

Update client membuat backup file dan database, masuk maintenance mode, menjalankan
migrasi bertahap, menyalin hanya file aplikasi, lalu health check. `config`, `uploads`,
sesi, dan data pelanggan tidak ditimpa. Jika migrasi, copy, atau health check gagal,
file dan database dipulihkan dari backup. Riwayat tersimpan di `simad_update_history`
dan dilaporkan ke Superadmin (`simad_update_clients`).

## Pemeriksaan

Lint semua PHP:

```bash
php -l app/Core/Database.php
```

Health check:

```bash
curl http://localhost/superadmin_simad/api/v1/health
```

Smoke test yang sudah dijalankan pada build ini:

- Login, dashboard, seluruh halaman daftar modul, halaman pengaturan, audit, backup.
- Pembuatan pelanggan dan administrator, perubahan peran/status/profil.
- Pembuatan backup SQL dan pengunduhan terotorisasi.
- API health, aktivasi, validasi, heartbeat, daftar paket, rilis terbaru,
  proteksi replay nonce, dan penolakan nonce ganda (`409`).
- Registry fitur: manifest sync, rename mempertahankan kode, status belum ditetapkan,
  aktivasi Owner, checksum/versioning konfigurasi paket.
- API fitur: sync manifest bertanda tangan, replay nonce `409`, konfigurasi paket
  bertanda tangan berisi kode fitur, penolakan request tanpa tanda tangan.
- UI: halaman katalog, riwayat konfigurasi, checkbox fitur pada form paket, toggle status,
  dan langganan paket Internal yang aktif tanpa invoice.
- Pengaturan sinkronisasi: simpan kebijakan, validasi batas nilai, permintaan manifest per
  instalasi, jeda minimal, tampilan versi config, dan penolakan RBAC untuk role tanpa izin.
- SIMAD gate: fitur diizinkan/ditolak, paket Internal, cache tamper, cache kedaluwarsa,
  pemetaan URL/API langsung, dan fail-closed saat cache hilang.
- Lisensi/update: 17 skenario model lisensi, token perpetual offline, hak update,
  kebijakan `LATEST_ALLOWED`/`APPROVAL_REQUIRED`/`PINNED_VERSION`, kompatibilitas,
  tanda tangan wajib, paket target, riwayat kebijakan, dan peristiwa client.
- Tanda tangan update client: public key tersedia, checksum valid diterima, checksum,
  tanda tangan, dan key id yang diubah ditolak.
- Seluruh route memiliki controller/action yang valid.

Perintah tes:

```bash
php tests/feature_registry_test.php
php tests/feature_api_client.php http://127.0.0.1:8099   # server harus berjalan
php tests/feature_ui_client.php http://127.0.0.1:8099    # server harus berjalan
php tests/sync_settings_test.php http://127.0.0.1:8099   # server harus berjalan
php tests/license_update_scenarios_test.php
php tests/update_client_signature_test.php
php /path/simad/features/tests/gate_test.php
php /path/simad/features/tests/registry_test.php
```

## Dokumen

- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md)
- [`docs/ERD.md`](docs/ERD.md)
- [`docs/ROADMAP.md`](docs/ROADMAP.md)
- [`docs/API.md`](docs/API.md)
