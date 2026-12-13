<?php
/**
 * Sumber rilis aplikasi pelanggan (SIMAD).
 *
 * Halaman "Rilis & Update" tidak lagi meminta unggahan ZIP manual. Rilis
 * dikenali dari repositori resmi yang dikunci di sini, divalidasi checksum dan
 * tanda tangannya, lalu dibuka untuk pembaruan daring SIMAD.
 *
 * Nilai konfigurasi ini tidak boleh berasal dari input pengguna. Jika hendak
 * mengganti sumber, ubah file ini dan (bila perlu) kunci publik penandatangan
 * agar instalasi pelanggan tetap dapat memverifikasi rilis.
 */
return [
    'repository' => 'dewecorp/absensi_siswa',
    'branch' => 'main',
    'allowed_authors' => ['dewecorp'],
    'allowed_author_emails' => ['ibnuhasan3@gmail.com'],
    'api_base' => 'https://api.github.com',
    'archive_base' => 'https://codeload.github.com',
    // Feed web publik, dipakai hanya saat API kena rate limit.
    'web_base' => 'https://github.com',
    'allowed_hosts' => ['api.github.com', 'codeload.github.com', 'github.com'],
    // Token tidak ditulis di file ini (jangan commit rahasia). Isi lewat
    // environment server, mis. SIMAD_GITHUB_TOKEN=ghp_xxx (fine-grained: read-only Contents).
    // Tanpa token batas 60 request/jam per IP; dengan token 5.000/jam.
    'token_env' => ['SIMAD_GITHUB_TOKEN', 'GITHUB_TOKEN'],
    'max_archive_bytes' => 100 * 1024 * 1024,
    'max_files' => 6000,
    // Berkas inti yang wajib ada di setiap arsip rilis SIMAD.
    // Catatan: admin/update_center.php dan features/update_client.php sudah
    // dihapus dari repositori SIMAD (commit "update sistem") dan digantikan
    // admin/perbarui_aplikasi.php. Jangan menambahkan berkas yang sudah tidak ada.
    'required_entries' => [
        'index.php',
        'login.php',
        'admin/perbarui_aplikasi.php',
        'features/license.php',
        'features/gate.php',
        'features/client.php',
        'config/database.php',
        'config/functions.php',
    ],
];
