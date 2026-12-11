<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

final class RateLimiter
{
    public static function tooMany(string $key, int $max, int $windowSeconds): bool
    {
        try {
            $count = (int) Database::value(
                'SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND successful = 0 AND attempted_at > (NOW() - INTERVAL ? SECOND)',
                [$key, $windowSeconds]
            );
            return $count >= $max;
        } catch (Throwable) {
            return false;
        }
    }

    public static function hit(string $key, ?string $username, bool $successful): void
    {
        try {
            Database::insert('login_attempts', [
                'ip_address' => substr($key, 0, 45),
                'username' => $username !== null ? substr($username, 0, 191) : null,
                'successful' => $successful ? 1 : 0,
                'attempted_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable) {
            // Never block login because audit storage failed.
        }
    }

    public static function clear(string $key): void
    {
        try {
            Database::delete('login_attempts', 'ip_address = ? AND successful = 0', [$key]);
        } catch (Throwable) {
        }
    }

    public static function api(string $key, int $max, int $windowSeconds = 60): bool
    {
        try {
            $window = date('Y-m-d H:i:s', (int) (floor(time() / $windowSeconds) * $windowSeconds));
            $exists = Database::fetch('SELECT hits FROM api_rate_limits WHERE rate_key = ? AND window_start = ?', [$key, $window]);
            if ($exists) {
                if ((int) $exists['hits'] >= $max) {
                    return false;
                }
                Database::query('UPDATE api_rate_limits SET hits = hits + 1 WHERE rate_key = ? AND window_start = ?', [$key, $window]);
            } else {
                Database::insert('api_rate_limits', ['rate_key' => $key, 'window_start' => $window, 'hits' => 1]);
            }
            if (random_int(1, 50) === 1) {
                Database::query('DELETE FROM api_rate_limits WHERE window_start < (NOW() - INTERVAL 1 DAY)');
            }
            return true;
        } catch (Throwable) {
            return true;
        }
    }
}
