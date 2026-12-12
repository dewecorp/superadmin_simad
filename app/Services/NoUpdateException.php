<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Tidak ada pembaruan baru. Dipisahkan dari kegagalan agar UI dapat
 * menampilkan informasi "sudah versi terbaru" tanpa warna error.
 */
final class NoUpdateException extends SystemUpdateException
{
}
