<?php

declare(strict_types=1);

namespace App\Core;

final class Flash
{
    public static function set(string $type, string $title, string $message = '', array $extra = []): void
    {
        $_SESSION['_flash'][] = array_merge([
            'type' => $type,
            'title' => $title,
            'message' => $message,
        ], $extra);
    }

    public static function pull(): array
    {
        $messages = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $messages;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]) && $_SESSION[$key] !== [];
    }
}
