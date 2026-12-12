<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Kesalahan pembaruan yang aman ditampilkan ke pengguna.
 *
 * Pesan pada exception ini tidak boleh memuat token, path server, atau isi
 * respons jaringan. Detail teknis tetap dicatat melalui error_log.
 */
class SystemUpdateException extends RuntimeException
{
}
