<?php

declare(strict_types=1);

namespace App\Core;

final class Url
{
    public static function to(string $path = ''): string
    {
        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }
        $iterator = explode('?', $path, 2);
        $clean = ltrim($iterator[0], '/');
        $url = SBM_BASE_URL . ($clean !== '' ? '/' . $clean : '/');
        if (isset($iterator[1])) {
            $url .= '?' . $iterator[1];
        }
        return $url;
    }

    public static function current(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        return $uri;
    }

    public static function pathIs(string $prefix): bool
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if (SBM_BASE_PATH !== '' && str_starts_with($path, SBM_BASE_PATH)) {
            $path = substr($path, strlen(SBM_BASE_PATH));
        }
        $path = '/' . trim($path, '/');
        return $path === $prefix || str_starts_with($path, rtrim($prefix, '/') . '/');
    }
}
