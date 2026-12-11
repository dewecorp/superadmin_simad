<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

final class Settings
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        try {
            $rows = Database::fetchAll('SELECT setting_key, setting_value FROM system_settings');
            self::$cache = [];
            foreach ($rows as $row) {
                self::$cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable) {
            self::$cache = [];
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function set(string $key, ?string $value, ?int $adminId = null): void
    {
        $exists = Database::fetch('SELECT setting_key FROM system_settings WHERE setting_key = ?', [$key]);
        if ($exists) {
            Database::update('system_settings', [
                'setting_value' => $value,
                'updated_by' => $adminId,
            ], 'setting_key = ?', [$key]);
        } else {
            Database::insert('system_settings', [
                'setting_key' => $key,
                'setting_value' => $value,
                'setting_group' => 'general',
                'setting_type' => 'text',
                'label' => $key,
                'updated_by' => $adminId,
            ]);
        }
        self::$cache = null;
    }

    public static function forget(): void
    {
        self::$cache = null;
    }
}
