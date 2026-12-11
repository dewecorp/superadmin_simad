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

- PHP 8.1+ (diuji PHP 8.4.27) dengan ekstensi `pdo_mysql`, `openssl`, `fileinfo`, `zip`, `mbstring`, `gd`
- MySQL 8.0+ / MariaDB 10.6+
- Apache `mod_rewrite` atau web server dengan rewrite ke `public/index.php`
- HTTPS untuk produksi

## Instalasi

1. Salin `.env.example` menjadi `.env` dan sesuaikan:

```env
APP_URL=http://localhost/superadmin_simad
APP_KEY=<32-byte-random-hex>
DB_DATABASE=simad_business
DB_USERNAME=root
DB_PASSWORD=
```

Buat kunci aplikasi:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

2. Buat database:

```sql
CREATE DATABASE simad_business CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

3. Jalankan migrasi dan seed:

```bash
php scripts/migrate.php
php scripts/seed.php
```

4. Pastikan folder berikut dapat ditulis web server:

```
storage/logs
storage/private
storage/private/backups
storage/private/releases
storage/private/payments
storage/private/tickets
```

5. Buka aplikasi:

```
http://localhost/superadmin_simad/setup
```

Halaman `/setup` hanya tersedia sebelum ada administrator. Alternatif CLI:

```bash
php scripts/create_admin.php "Nama Owner" owner@example.com owner "KataSandiKuat123!"
```

6. Setelah masuk, lengkapi **Pengaturan** (identitas bisnis, rekening, invoice, lisensi,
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
- Langganan: perpanjangan, ganti paket, berhenti, riwayat
- Invoice, item, pembayaran transfer manual, verifikasi, piutang, pendapatan, cetak
- Tiket: percakapan, lampiran, internal note, status, PIC, rating
- Permintaan fitur: pipeline, penawaran, estimasi, catatan pengembang
- Rilis: unggah ZIP, checksum SHA-256, publikasi, distribusi, status deployment
- Monitoring: daftar instalasi, heartbeat, metadata dengan persetujuan, rotasi secret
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
- Seluruh 127 route memiliki controller/action yang valid.

Perintah tes:

```bash
php tests/feature_registry_test.php
php tests/feature_api_client.php http://127.0.0.1:8099   # server harus berjalan
php tests/feature_ui_client.php http://127.0.0.1:8099    # server harus berjalan
php tests/sync_settings_test.php http://127.0.0.1:8099   # server harus berjalan
php /path/simad/features/tests/gate_test.php
```

## Dokumen

- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md)
- [`docs/ERD.md`](docs/ERD.md)
- [`docs/ROADMAP.md`](docs/ROADMAP.md)
- [`docs/API.md`](docs/API.md)
