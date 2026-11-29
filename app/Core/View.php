<?php
declare(strict_types=1);
namespace App\Core;

use RuntimeException;

final class View
{
    private static array $stacks = [];
    private static array $open = [];
    private static array $shared = [];

    public static function share(string $key, mixed $value): void { self::$shared[$key] = $value; }

    public static function partial(string $template, array $data = []): string
    {
        return self::capture($template, $data);
    }

    public static function render(string $template, array $data = [], ?string $layout = 'layouts/main'): string
    {
        $content = self::capture($template, $data);
        if ($layout === null) { return $content; }
        return self::capture($layout, array_merge($data, ['content' => $content]));
    }

    private static function capture(string $template, array $data): string
    {
        $file = BASE_PATH . '/resources/views/' . $template . '.php';
        if (!is_file($file)) { throw new RuntimeException("Không tìm thấy view: $template"); }
        $data = array_merge(self::$shared, $data);
        return (static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try { include $__file; } catch (\Throwable $t) { ob_end_clean(); throw $t; }
            return (string) ob_get_clean();
        })($file, $data);
    }

    /** Cho phép view con đẩy HTML (script/style) lên layout: View::push('scripts') ... View::end() */
    public static function push(string $name): void { self::$open[] = $name; ob_start(); }
    public static function end(): void
    {
        $name = array_pop(self::$open);
        self::$stacks[$name][] = (string) ob_get_clean();
    }
    public static function stack(string $name): string { return implode("\n", self::$stacks[$name] ?? []); }
}
