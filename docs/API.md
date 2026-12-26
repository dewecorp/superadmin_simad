# SIMAD Business Management — API Lisensi & Update

API ini dipakai instalasi SIMAD Madrasah untuk aktivasi lisensi, validasi berkala,
heartbeat metadata, daftar paket, dan distribusi rilis berbasis tarik (pull).

Base URL mengikuti `APP_URL`, contoh:

```
https://business.simad.example/api/v1
```

## Prinsip keamanan

- Semua endpoint selain `health` dan `activate` wajib memakai HMAC-SHA256.
- Secret API dibuat saat aktivasi/rotasi dan **hanya ditampilkan sekali**. Simpan di konfigurasi server instalasi, jangan di frontend.
- Server menyimpan secret terenkripsi AES-256-GCM (kunci `APP_KEY`), bukan plaintext.
- Timestamp wajib dalam toleransi `API_TIMESTAMP_TOLERANCE` (default 300 detik).
- Nonce unik per request; nonce yang dipakai ulang ditolak `409`.
- Rate limit default 120 request/menit per instalasi + path.
- Respons JSON ditandatangani dengan header `X-Signature-Response`.
- Semua koneksi produksi wajib HTTPS.

## Header request bertanda tangan

```
X-Installation-Id: INS-2026-XXXXXXXX
X-Timestamp: 1765000000
X-Nonce: 2f8a...ac91
X-Signature: <hex HMAC-SHA256>
Content-Type: application/json
```

String kanonik:

```
installationId + "|" + timestamp + "|" + nonce + "|" + sha256(rawBody)
```

Contoh PHP:

```php
$timestamp = (string) time();
$nonce = bin2hex(random_bytes(16));
$body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$canonical = $installationId . '|' . $timestamp . '|' . $nonce . '|' . hash('sha256', $body);
$signature = hash_hmac('sha256', $canonical, $apiSecret);
```

Untuk GET, `rawBody` adalah string kosong.

Verifikasi respons:

```php
$expected = hash_hmac('sha256', $rawResponseBody, $apiSecret);
hash_equals($expected, $responseHeader['X-Signature-Response']);
```

## Format respons

Sukses:

```json
{
  "success": true,
  "code": "valid",
  "message": "Lisensi valid.",
  "data": {}
}
```

Gagal:

```json
{
  "success": false,
  "code": "invalid_token",
  "message": "Token aktivasi tidak valid."
}
```

## Endpoint

### `GET /api/v1/health` — publik

Cek ketersediaan server. Tidak bertanda tangan.

```json
{
  "success": true,
  "service": "SIMAD License Server",
  "status": "ok",
  "time": "2026-12-11T18:00:00+07:00",
  "version": "1.0.0"
}
```

### `POST /api/v1/license/activate` — publik dengan token aktivasi

Body:

```json
{
  "installation_id": "INS-2026-XXXXXXXX",
  "activation_token": "token-sekali-pakai",
  "domain": "simad.madrasah.sch.id",
  "fingerprint": "sha256-mesin-opsional",
  "version": "1.0.0"
}
```

Sukses `200` mengembalikan `api_secret` di `data`. Respons ditandatangani memakai secret baru.
Secret tidak dikembalikan lagi pada pemanggilan berikutnya. Respons juga memuat
`license_type`, `update_entitlement`, `update_policy`, dan `perpetual_token`
(khusus lisensi perpetual/internal) agar instalasi dapat memverifikasi lisensi offline.

Kode gagal: `license_not_found`, `license_inactive`, `already_activated`,
`token_expired`, `invalid_token`, `domain_mismatch`, `fingerprint_mismatch`.

### `POST /api/v1/license/validate` — bertanda tangan

Body opsional:

```json
{
  "app_version": "1.0.1",
  "domain": "simad.madrasah.sch.id"
}
```

Respons:

```json
{
  "success": true,
  "code": "valid",
  "message": "Lisensi valid.",
  "data": {
    "valid": true,
    "status": "active",
    "license_number": "LIC-2026-00001",
    "license_type": "perpetual",
    "update_entitlement": "paid_upgrade",
    "package": "cloud-professional",
    "package_name": "Cloud Professional",
    "starts_at": "2026-01-01",
    "ends_at": "9999-12-31",
    "offline_grace_days": 30,
    "validation_interval_hours": 24,
    "server_time": "2026-12-11T18:00:00+07:00",
    "perpetual_token": "{\"payload\":\"...\",\"signature\":\"...\"}",
    "update_policy": {
      "name": "APPROVAL_REQUIRED",
      "entitlement": "paid_upgrade",
      "allowed": false,
      "reason": "approval_required",
      "pinned_version": null,
      "channel": "stable"
    },
    "policy": {
      "cache_response": true,
      "grace_days": 30,
      "delete_data_on_expiry": false
    }
  }
}
```

Status: `active`, `renewal_due`, `grace`, `expired`, `suspended`, `cancelled`, `pending`.
Hanya `active`, `renewal_due`, dan `grace` yang bernilai `valid: true`.
Data madrasah tidak boleh dihapus otomatis saat lisensi kedaluwarsa.

### `POST /api/v1/installation/heartbeat` — bertanda tangan

Body metadata operasional saja:

```json
{
  "app_version": "1.0.1",
  "php_version": "8.4.27",
  "storage_used_mb": 1280.5,
  "storage_limit_mb": 10240,
  "backup_status": "ok",
  "backup_last_at": "2026-12-26 02:00:00",
  "backup_last_size_mb": 42.75,
  "backup_count": 7,
  "backup_auto_enabled": true,
  "update_status": "idle",
  "domain": "simad.madrasah.sch.id",
  "monitoring_consent": true
}
```

`monitoring_consent` opsional dan dikirim oleh pelanggan dari halaman Lisensi. Bila ada,
nilainya memperbarui persetujuan instalasi. `last_seen_at` instalasi selalu diperbarui.
Riwayat `installation_heartbeats` hanya disimpan jika `monitoring_consent = 1`. Tidak ada
konten madrasah (nilai rapor, data siswa, dokumen) yang boleh dikirim.

`backup_status`: `ok|failed|unknown`. Field opsional `backup_last_at` (waktu backup sukses
terakhir), `backup_last_size_mb`, `backup_count`, dan `backup_auto_enabled` hanya berisi
metadata backup lokal SIMAD (bukan isi database). Field yang tidak dikirim tidak menimpa
nilai sebelumnya. Backup berjalan dua arah: client membuat backup lokal otomatis, dan
Superadmin dapat meminta backup tambahan dari halaman monitoring.

Bila ada permintaan backup aktif dari Superadmin, respons heartbeat menyertakan
`data.backup_request` (satu permintaan per heartbeat). Client kemudian membuat backup
lokal dan wajib melapor ke `POST /api/v1/installation/backup-report`.

### `POST /api/v1/installation/backup-report` - bertanda tangan

Menerima status/metadata hasil permintaan backup Superadmin. Alias lama:
`POST /api/v1/installations/backup-report`.

```json
{
  "request_id": 12,
  "status": "completed",
  "file": "simad-db-20261226-101500-a1b2c3.sql",
  "size_mb": 42.75,
  "duration_ms": 1830,
  "method": "mysqldump",
  "backup_count": 8,
  "auto_enabled": true,
  "backup_at": "2026-12-26 10:15:00",
  "message": "Backup diminta Superadmin berhasil dibuat."
}
```

- `status` hanya `completed` atau `failed`.
- `request_id` wajib milik instalasi yang terautentikasi.
- Server hanya menyimpan metadata (nama file, ukuran, metode, durasi, jumlah file);
  isi database tidak boleh diunggah dan tidak disimpan di Superadmin.
- Status `completed` memperbarui metadata backup instalasi. `failed` menyimpan
  `error_message` dan menandai `backup_status = failed` tanpa menghapus metadata
  backup sukses sebelumnya.
- Laporan duplikat bersifat idempoten; permintaan `cancelled`/`expired` ditolak `422`.

### `POST /api/v1/security/report` - bertanda tangan

Menerima laporan diagnosa keamanan dari agen lokal SIMAD. Alias lama:
`POST /api/v1/installation/security-report`.

Syarat:

- Request wajib bertanda tangan HMAC seperti endpoint lain.
- Instalasi harus berstatus `active` dan **`monitoring_consent = 1`** di server.
  Tanpa persetujuan, server menolak dengan `403 monitoring_consent_required`.
- Hanya metadata keamanan yang dikirim: kategori, tingkat, judul, lokasi
  file/IP, aktor, waktu, dan ringkasan hitungan. Jangan pernah mengirim isi
  dokumen, nilai rapor, data siswa, atau potongan query string sensitif.
- Maksimal 300 temuan per laporan; teks dipotong server-side.

```json
{
  "agent_version": "1.0.0",
  "app_version": "1.8.0",
  "php_version": "8.4.27",
  "scan_started_at": "2026-12-26 10:00:00",
  "scan_finished_at": "2026-12-26 10:00:04",
  "checked_categories": ["vulnerability", "backdoor", "malware", "integrity", "config"],
  "meta": {"scanned_files": 640, "log_lines": 0, "baseline_files": 640},
  "findings": [
    {
      "fingerprint": "<sha256 opsional>",
      "category": "backdoor",
      "severity": "critical",
      "title": "File executable ditemukan di folder uploads",
      "description": "Folder uploads hanya boleh berisi media/dokumen.",
      "location": "uploads/shell.php",
      "evidence": "Cocok pola: webshell",
      "ip_address": "203.0.113.10",
      "actor": "admin",
      "occurred_at": "2026-12-26 09:55:00"
    }
  ]
}
```

Kategori: `visitor`, `activity`, `vulnerability`, `backdoor`, `malware`,
`integrity`, `config`, `other`. Tingkat: `critical`, `high`, `medium`, `low`, `info`.

Aturan server:

- Temuan di-dedupe per `(installation_id, fingerprint)`. Fingerprint dihitung
  dari kategori, judul, lokasi, aktor, IP, dan kunci tambahan bila klien tidak
  mengirim `fingerprint`.
- Temuan berulang memperbarui `last_seen_at`, `occurrences`, dan severity.
  Temuan yang sudah `resolved` otomatis dibuka lagi bila muncul kembali.
- Untuk kategori kondisi (`vulnerability`, `backdoor`, `malware`, `integrity`,
  `config`) yang tercantum di `checked_categories`, temuan `open`/`acknowledged`
  yang tidak lagi ada di laporan ditandai `resolved`.
- `risk_level` (`critical|high|medium|low|clean`) dan `score` (0–100) dihitung
  dari temuan laporan. Ringkasan terbaru disimpan di `installations` dan detail
  di `security_scans` + `security_findings`.
- Temuan baru `critical`/`high` membuat notifikasi admin dengan izin
  `monitoring.view`.
- Admin dengan `monitoring.manage` dapat mengubah status temuan menjadi
  `open|acknowledged|resolved|false_positive` dari halaman detail monitoring.

Respons `200` berisi ringkasan `scan_id`, `risk_level`, `score`, `counts`,
`findings_new`, `findings_updated`, `findings_resolved`, dan `open_findings`.

### `GET /api/v1/packages` — bertanda tangan

Mengembalikan paket aktif beserta harga, batas, dan fitur. Paket draf tidak pernah
dikirim. Harga `0` berarti konfigurasi belum selesai, bukan gratis.

Fitur katalog dikirim sebagai kode permanen pada `features`; label manusia ada pada
`feature_names` untuk tampilan. Fitur teks lama tetap ada di `feature_names` sampai
dimigrasikan ke katalog.

### `POST /api/v1/features/sync` — bertanda tangan

Menerima manifest registry fitur dari instalasi SIMAD.

```json
{
  "manifest_version": "020f4676a1ee3e4b",
  "features": [
    {
      "code": "core.students",
      "name": "Data Siswa",
      "description": "Data induk siswa",
      "category": "Inti",
      "module": "Kesiswaan",
      "version": "1.0.0",
      "status": "active"
    }
  ]
}
```

Aturan server:

- `code` unik dan permanen (`^[a-z0-9][a-z0-9._-]{1,119}$`).
- Fitur baru masuk katalog dengan status `unassigned` (belum ditetapkan).
- Nama/label boleh berubah; identitas kode tidak pernah dihapus karena rename.
- Manifest tidak pernah mengaktifkan fitur pada paket pelanggan. Hanya Owner yang
  dapat mengubah status `unassigned|active|inactive` dan mencentang fitur pada paket.
- Setiap manifest dicatat di `feature_sync_logs` (hash payload, jumlah baru/diperbarui, IP).
- Respons bertanda tangan berisi `received`, `created`, `updated`, `manifest_version`.

### `GET /api/v1/package/config` — bertanda tangan

Mengembalikan konfigurasi paket bertanda tangan untuk lisensi instalasi, plus versi
konfigurasi. Semua respons memakai `X-Signature-Response`.

```json
{
  "success": true,
  "data": {
    "config_version": 7,
    "checksum": "<sha256 snapshot>",
    "generated_at": "2026-12-11 19:00:00",
    "package": {
      "id": 3,
      "code": "cloud-professional",
      "name": "Cloud Professional",
      "is_internal": false,
      "is_trial": false,
      "features": ["academic.grades", "core.students"]
    },
    "features": ["academic.grades", "core.students"],
    "sync_manifest": false,
    "policy": {
      "source_of_truth": "superadmin",
      "auto_enable_new_features": false,
      "cache_locally": true,
      "offline_tolerance_days": 30,
      "manifest_sync_interval_hours": 24
    }
  }
}
```

- `sync_manifest: true` berarti instalasi harus mengirim manifest pada kesempatan berikutnya.
- `manifest_sync_interval_hours` dan `offline_tolerance_days` berasal dari
  **Pengaturan → Sinkronisasi SIMAD**. Nilai offline khusus lisensi tetap diutamakan.
- Paket Internal menerima seluruh fitur yang sudah diaktifkan Owner tanpa tagihan langganan.
  Lisensi harus berstatus `active` dan belum kedaluwarsa; lisensi `pending`, nonaktif,
  atau kedaluwarsa menerima daftar fitur kosong sampai pembayaran diverifikasi.
- SIMAD wajib memverifikasi tanda tangan respons dan menyimpan cache lokal. Jika API
  sementara tidak tersedia, cache terakhir dipakai sampai batas toleransi offline.
- Fitur baru tidak pernah otomatis masuk paket pelanggan.

### `GET /api/v1/release/latest` — bertanda tangan

Mengembalikan rilis yang boleh dipasang menurut **hak update lisensi** dan
**kebijakan update per instalasi** (`LATEST_ALLOWED`, `APPROVAL_REQUIRED`,
`PINNED_VERSION`). Jika tidak ada rilis yang diizinkan: `data: null` dengan
`policy.reason` yang menjelaskan alasan.

Field penting: `version`, `min_version`, `min_php_version`, `db_schema_version`,
`dependencies`, `target_packages`, `is_mandatory`, `database_changes`,
`signature`, `signing_key_id`, `file.checksum_sha256`, `file.signature`,
`file.download_path`.

Blok `policy` berisi `name`, `entitlement`, `allowed`, `reason`,
`pinned_version`, `channel`, `require_signature`, dan `allow_rollback`.
Instalasi wajib memverifikasi SHA-256 **dan** tanda tangan Ed25519 sebelum
menerapkan paket. Distribusi bersifat pull-based; server tidak menimpa file
secara paksa.

### `GET /api/v1/update/policy` — bertanda tangan

Mengembalikan kebijakan update efektif untuk instalasi: `policy`,
`pinned_version`, `channel`, `entitlement`, `license_type`, `allowed`, `reason`,
`latest_allowed_version`, `require_signature`, `allow_rollback`, dan
`retain_archives`. Endpoint ini tidak mengunduh paket.

### `GET /api/v1/license/token` — bertanda tangan

Menerbitkan token lisensi perpetual/internal yang ditandatangani Ed25519.
Hanya tersedia untuk lisensi perpetual atau internal yang tidak dibatalkan.
Token dapat diverifikasi offline memakai public key `simad-license-v1`.
Lisensi langganan/trial menerima `code: not_perpetual`.

### `GET /api/v1/release/download/{id}` — bertanda tangan

Mengunduh paket ZIP rilis terpublikasi. Server memeriksa ulang hak update,
kebijakan instalasi, kompatibilitas versi, paket target, dan kewajiban tanda
tangan sebelum menyajikan file. Header tambahan:

```
X-Checksum-Sha256: <checksum>
X-Release-Version: <version>
X-Signature: <ed25519 signature over checksum>
X-Signature-Algorithm: ed25519
X-Signing-Key-Id: simad-release-v1
```

Verifikasi checksum dan tanda tangan setelah unduhan. File tidak disajikan dari
direktori publik. Setiap unduhan dicatat pada `simad_update_clients`.

### `POST /api/v1/update/report` — bertanda tangan

Body:

```json
{
  "release_id": 12,
  "version": "1.2.0",
  "status": "installed",
  "signature_verified": 1,
  "checksum_verified": 1,
  "health_status": "ok",
  "backup_path": "files-20261212-101500.zip",
  "backup_db_path": "db-20261212-101500.sql",
  "error_message": ""
}
```

Status: `verified`, `downloading`, `installed`, `failed`, `rolled_back`.
Hanya deployment yang memang ditugaskan atau diizinkan kebijakan yang dapat
diperbarui. Status `installed` memperbarui `installations.app_version`,
`current_release_id`, dan mematikan maintenance mode. Semua peristiwa masuk
`simad_update_clients`; kegagalan menyimpan pesan untuk diagnosis.

## Alur aktivasi yang disarankan

1. Admin membuat lisensi di panel; token aktivasi ditampilkan sekali.
2. Instalasi memanggil `activate` melalui HTTPS dengan token dan domain yang sama.
3. Instalasi menyimpan `api_secret` di file konfigurasi server yang tidak dapat diakses web.
4. Instalasi menjalankan validasi sesuai `validation_interval_hours` dan menyimpan cache respons.
5. Saat offline atau server tidak terjangkau, gunakan cache hingga `offline_grace_days`.
6. Setelah masa tenggang, batasi fitur sesuai kebijakan; jangan hapus data madrasah.

## Rotasi secret

Admin dapat merotasi secret dari halaman Monitoring. Secret lama langsung tidak berlaku.
Instalasi harus memperbarui konfigurasi sebelum validasi berikutnya. Jika secret hilang,
rotasi ulang dari panel dan salin secret baru saat ditampilkan.
