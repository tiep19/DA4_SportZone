<?php
declare(strict_types=1);
namespace App\Core;

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\StaffMiddleware;

final class Router
{
    private array $routes = [];
    private array $groupStack = [];

    private const MIDDLEWARE = [
        'csrf'  => CsrfMiddleware::class,
        'auth'  => AuthMiddleware::class,
        'guest' => GuestMiddleware::class,
        'staff' => StaffMiddleware::class,
        'perm'  => PermissionMiddleware::class,
    ];

    public function get(string $p, mixed $h, array $mw = []): void { $this->add(['GET', 'HEAD'], $p, $h, $mw); }
    public function post(string $p, mixed $h, array $mw = []): void { $this->add(['POST'], $p, $h, $mw); }

    public function group(array $opts, callable $callback): void
    {
        $this->groupStack[] = $opts;
        $callback($this);
        array_pop($this->groupStack);
    }

    private function add(array $methods, string $pattern, mixed $handler, array $mw): void
    {
        $prefix = '';
        $groupMw = [];
        foreach ($this->groupStack as $g) {
            $prefix .= $g['prefix'] ?? '';
            $groupMw = array_merge($groupMw, $g['middleware'] ?? []);
        }
        $full = '/' . trim($prefix . '/' . trim($pattern, '/'), '/');
        $regex = preg_replace_callback('/\{(\w+)(?::([^}]+))?\}/', fn($m) => '(?P<' . $m[1] . '>' . ($m[2] ?? '[^/]+') . ')', $full);
        foreach ($methods as $method) {
            $this->routes[$method][] = ['regex' => '#^' . $regex . '$#u', 'handler' => $handler, 'mw' => array_merge($groupMw, $mw)];
        }
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        foreach ($this->routes[$method] ?? [] as $route) {
            if (preg_match($route['regex'], $request->path(), $m)) {
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                return $this->runPipeline($request, $route, $params);
            }
        }
        // Có route cho method khác -> 405
        foreach ($this->routes as $m2 => $list) {
            if ($m2 === $method) { continue; }
            foreach ($list as $route) {
                if (preg_match($route['regex'], $request->path())) { throw new HttpException(405, 'Phương thức không được hỗ trợ'); }
            }
        }
        throw new HttpException(404, 'Không tìm thấy trang');
    }

    private function runPipeline(Request $request, array $route, array $params): Response
    {
        $core = function (Request $req) use ($route, $params): Response {
            return self::toResponse($this->invoke($route['handler'], $req, $params));
        };
        $stack = $core;
        foreach (array_reverse($route['mw']) as $spec) {
            [$name, $arg] = array_pad(explode(':', $spec, 2), 2, null);
            $class = self::MIDDLEWARE[$name] ?? null;
            if ($class === null) { throw new \LogicException("Middleware không tồn tại: $name"); }
            $next = $stack;
            $stack = fn(Request $req): Response => (new $class($arg))->handle($req, $next);
        }
        return $stack($request);
    }

    private function invoke(mixed $handler, Request $request, array $params): mixed
    {
        if (is_array($handler)) {
            [$class, $method] = $handler;
            return (new $class())->$method($request, ...array_values($params));
        }
        return $handler($request, ...array_values($params));
    }

    private static function toResponse(mixed $result): Response
    {
        return match (true) {
            $result instanceof Response => $result,
            is_array($result)           => Response::json($result),
            default                     => new Response((string) $result),
        };
    }
}
