<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class SequenceService
{
    public static function next(string $prefix, string $table, string $column): string
    {
        $year = date('Y');
        $base = $prefix . '-' . $year . '-';
        $last = Database::value(
            "SELECT `" . str_replace('`', '', $column) . "` FROM `" . str_replace('`', '', $table) . "` WHERE `" . str_replace('`', '', $column) . "` LIKE ? ORDER BY id DESC LIMIT 1",
            [$base . '%']
        );
        $sequence = 1;
        if ($last) {
            $parts = explode('-', (string) $last);
            $sequence = ((int) end($parts)) + 1;
        }
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $candidate = $base . str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
            if (!Database::fetch("SELECT 1 FROM `" . str_replace('`', '', $table) . "` WHERE `" . str_replace('`', '', $column) . "` = ? LIMIT 1", [$candidate])) {
                return $candidate;
            }
            $sequence++;
        }
        throw new \RuntimeException('Gagal membuat nomor unik untuk ' . $table);
    }
}
