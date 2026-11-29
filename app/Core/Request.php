<?php
declare(strict_types=1);
namespace App\Core;

final class Request
{
    private static ?Request $current = null;
    private array $json = [];
    private string $path;
    private string $method;

    public function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($this->method === 'POST' && !empty($_POST['_method'])) {
            $override = strtoupper((string) $_POST['_method']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) { $this->method = $override; }
        }
        $this->path = self::resolvePath();
        if (str_contains($this->header('Content-Type'), 'application/json')) {
            $decoded = json_decode(file_get_contents('php://input') ?: '', true);
            $this->json = is_array($decoded) ? $decoded : [];
        }
        self::$current = $this;
    }

    public static function current(): ?Request { return self::$current; }

    private static function resolvePath(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
        if ($base !== '' && ($uri === $base || str_starts_with($uri, $base . '/'))) {
            $uri = substr($uri, strlen($base)) ?: '/';
        }
        if ($uri === '/public' || str_starts_with($uri, '/public/')) { $uri = substr($uri, 7) ?: '/'; }
        $uri = '/' . trim(rawurldecode($uri), '/');
        return $uri === '' ? '/' : $uri;
    }

    public function method(): string { return $this->method; }
    public function path(): string { return $this->path; }
    public function isPost(): bool { return $this->method === 'POST'; }
    public function isMutating(): bool { return in_array($this->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true); }

    public function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if ($name === 'Content-Type') { $key = 'CONTENT_TYPE'; }
        return (string) ($_SERVER[$key] ?? '');
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->json[$key] ?? $_POST[$key] ?? $_GET[$key] ?? $default;
    }
    public function post(string $key, mixed $default = null): mixed { return $this->json[$key] ?? $_POST[$key] ?? $default; }
    public function query(string $key, mixed $default = null): mixed { return $_GET[$key] ?? $default; }
    public function all(): array { return array_merge($_GET, $_POST, $this->json); }
    public function body(): array { return array_merge($_POST, $this->json); }
    public function only(array $keys): array
    {
        $all = $this->all();
        return array_intersect_key($all, array_flip($keys));
    }
    public function file(string $key): ?array { return $_FILES[$key] ?? null; }

    public function ip(): string { return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'); }
    public function userAgent(): string { return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255); }

    public function wantsJson(): bool
    {
        return str_contains($this->header('Accept'), 'application/json')
            || strtolower($this->header('X-Requested-With')) === 'xmlhttprequest'
            || str_starts_with($this->path, '/api/');
    }
}
