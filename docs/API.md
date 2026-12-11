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
Secret tidak dikembalikan lagi pada pemanggilan berikutnya.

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
    "package": "cloud-professional",
    "package_name": "Cloud Professional",
    "starts_at": "2026-01-01",
    "ends_at": "2027-01-01",
    "offline_grace_days": 30,
    "validation_interval_hours": 24,
    "server_time": "2026-12-11T18:00:00+07:00",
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
  "update_status": "idle",
  "domain": "simad.madrasah.sch.id"
}
```

`last_seen_at` instalasi selalu diperbarui. Riwayat `installation_heartbeats` hanya
disimpan jika pelanggan memberi `monitoring_consent = 1`. Tidak ada konten madrasah
(nilai rapor, data siswa, dokumen) yang boleh dikirim.

`backup_status`: `ok|failed|unknown`.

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

Mengembalikan rilis yang ditugaskan ke instalasi (status `pending`/`downloading`),
atau rilis `stable`/`security` terbaru. Jika tidak ada: `data: null`.

Field penting: `version`, `min_version`, `is_mandatory`, `database_changes`,
`file.checksum_sha256`, `file.download_path`.

Instalasi wajib memverifikasi SHA-256 sebelum menerapkan paket. Distribusi bersifat
pull-based; server tidak menimpa file secara paksa.

### `GET /api/v1/release/download/{id}` — bertanda tangan

Mengunduh paket ZIP rilis terpublikasi. Header tambahan:

```
X-Checksum-Sha256: <checksum>
X-Release-Version: <version>
```

Verifikasi checksum setelah unduhan. File tidak disajikan dari direktori publik.

### `POST /api/v1/update/report` — bertanda tangan

Body:

```json
{
  "release_id": 12,
  "version": "1.2.0",
  "status": "installed",
  "error_message": ""
}
```

Status: `downloading`, `installed`, `failed`, `rolled_back`.
Hanya deployment yang memang ditugaskan ke instalasi tersebut yang dapat diperbarui.
Status `installed` memperbarui `installations.app_version`.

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
