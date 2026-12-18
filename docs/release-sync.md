# Sinkronisasi Rilis Otomatis

`scripts/sync_release.php` menjalankan sinkronisasi rilis SIMAD tanpa klik manual:

1. memeriksa commit resmi terbaru (`dewecorp/absensi_siswa`, cabang `main`);
2. mengunduh arsip commit, memvalidasi path dan berkas wajib;
3. menghitung checksum SHA-256 dan menandatangani paket dengan Ed25519;
4. menerbitkan rilis (`published`) dan membuka deployment untuk semua instalasi aktif;
5. memastikan instalasi aktif yang baru dibuat juga mendapat deployment rilis terbaru.

Script memakai lock `storage/private/client_release_sync.lock` agar tidak berjalan ganda,
menulis ringkasan ke `storage/logs/release-sync.log`, dan aman dijalankan berulang.
Jika sumber resmi sedang gangguan atau kena rate limit, script keluar dengan status gagal
tanpa mengubah rilis yang sudah ada.

## Cron Superadmin

Pasang cron tiap 5 menit di server Superadmin:

```cron
*/5 * * * * /usr/bin/php /path/ke/superadmin/scripts/sync_release.php >> /path/ke/superadmin/storage/logs/release-sync.log 2>&1
```

Uji manual sekali:

```bash
php scripts/sync_release.php
```

Hasil `action` yang mungkin: `imported`, `up_to_date`, `skipped`, `check_failed`,
`import_failed`, `invalid_sha`, atau `import_error`.

## Sisi SIMAD

Setelah rilis diterbitkan, instalasi aktif melihat popup pembaruan melalui Update Center
(`admin/perbarui_aplikasi.php`) dan menarik paket bertanda tangan dari API Superadmin.
Tidak ada upload manual atau reinstall aplikasi.
