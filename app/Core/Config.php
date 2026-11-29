<?php
declare(strict_types=1);
namespace App\Core;

/** Config::get('database.name') -> đọc config/database.php, khóa 'name'. */
final class Config
{
    private static array $files = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        $parts = explode('.', $key);
        $file = array_shift($parts);
        if (!isset(self::$files[$file])) {
            $path = BASE_PATH . '/config/' . $file . '.php';
            self::$files[$file] = is_file($path) ? (require $path) : [];
        }
        $value = self::$files[$file];
        foreach ($parts as $p) {
            if (!is_array($value) || !array_key_exists($p, $value)) { return $default; }
            $value = $value[$p];
        }
        return $value;
    }
}
