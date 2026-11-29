<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

final class SettingRepository
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = array_column(Database::select('SELECT setting_key, setting_value FROM settings'), 'setting_value', 'setting_key');
        }
        return self::$cache;
    }

    public static function get(string $key, string $default = ''): string { return self::all()[$key] ?? $default; }
}
