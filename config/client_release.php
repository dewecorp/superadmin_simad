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
    'allowed_hosts' => ['api.github.com', 'codeload.github.com'],
    'max_archive_bytes' => 100 * 1024 * 1024,
    'max_files' => 6000,
    'required_entries' => [
        'index.php',
        'login.php',
        'admin/update_center.php',
        'features/update_client.php',
        'features/license.php',
    ],
];
