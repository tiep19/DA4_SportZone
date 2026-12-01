<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\Session;
use App\Core\View;
use App\Core\Auth;
use App\Core\Response;

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed { return Env::get($key, $default); }
}
function config(string $key, mixed $default = null): mixed { return Config::get($key, $default); }

/** Escape HTML (chống XSS). Luôn dùng khi in dữ liệu người dùng ra view. */
function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function url(string $path = ''): string { return config('app.url') . '/' . ltrim($path, '/'); }
function asset(string $path): string { return url('assets/' . ltrim($path, '/')); }
function upload_url(?string $path): string {
    return $path ? url('uploads/' . ltrim($path, '/')) : asset('images/placeholder.svg');
}
function money(float|int|string|null $amount): string {
    return number_format((float) $amount, 0, ',', '.') . ' ' . config('app.currency', '₫');
}
function now(): string { return date('Y-m-d H:i:s'); }

function csrf_token(): string { return Csrf::token(); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">'; }
function csp_nonce(): string { return Response::nonce(); }

function old(string $key, mixed $default = ''): mixed { return Session::old($key, $default); }
function error_for(string $key): ?string { return Session::error($key); }
function has_error(string $key): bool { return Session::error($key) !== null; }

function view(string $template, array $data = [], ?string $layout = 'layouts/main'): string {
    return View::render($template, $data, $layout);
}
function partial(string $template, array $data = []): string { return View::partial($template, $data); }
function redirect(string $to, int $status = 302): Response { return Response::redirect($to, $status); }
function back(string $fallback = '/'): Response {
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = parse_url($ref, PHP_URL_HOST);
    $own  = parse_url(config('app.url'), PHP_URL_HOST);
    return Response::redirect(($ref !== '' && $host === $own) ? $ref : url($fallback));
}
function json_response(array $data, int $status = 200): Response { return Response::json($data, $status); }
function toast(string $type, string $message): void { Session::toast($type, $message); }

function auth(): Auth { return Auth::instance(); }
function can(string $permission): bool { return Auth::instance()->can($permission); }

/** Bỏ dấu tiếng Việt, tạo slug cho URL. Không phụ thuộc extension intl. */
function slugify(string $text): string {
    static $map = null;
    if ($map === null) {
        $groups = [
            'a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'e' => 'èéẹẻẽêềếệểễ', 'i' => 'ìíịỉĩ',
            'o' => 'òóọỏõôồốộổỗơờớợởỡ', 'u' => 'ùúụủũưừứựửữ', 'y' => 'ỳýỵỷỹ', 'd' => 'đ',
        ];
        $map = [];
        foreach ($groups as $ascii => $chars) {
            foreach (mb_str_split($chars) as $c) { $map[$c] = $ascii; }
        }
    }
    $text = strtr(mb_strtolower(trim($text), 'UTF-8'), $map);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'n-a';
}

function is_path(string $pattern): bool {
    $path = \App\Core\Request::current()?->path() ?? '/';
    return $pattern === '/' ? $path === '/' : str_starts_with($path, $pattern);
}
function str_limit(string $text, int $max = 100): string {
    return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . '…' : $text;
}
function format_datetime(?string $dt, string $fmt = 'd/m/Y H:i'): string {
    return $dt ? date($fmt, strtotime($dt)) : '';
}

/** Bật/tắt tính năng theo tiến độ phát triển (config/app.php -> features). Tính năng chưa bật không hiện liên kết. */
function feature(string $name): bool { return (bool) config('app.features.' . $name, false); }

/** Giá hiển thị: [giá bán, giá gốc|null, % giảm] */
function price_info(array $p): array
{
    $base = (float) $p['base_price'];
    $sale = isset($p['sale_price']) && $p['sale_price'] !== null ? (float) $p['sale_price'] : null;
    if ($sale !== null && $sale > 0 && $sale < $base) { return [$sale, $base, (int) round((1 - $sale / $base) * 100)]; }
    return [$base, null, 0];
}

const ORDER_STATUSES = [
    'pending' => ['Chờ xác nhận', 'warn'], 'confirmed' => ['Đã xác nhận', 'info'], 'processing' => ['Đang xử lý', 'violet'],
    'shipping' => ['Đang giao', 'blue'], 'delivered' => ['Đã giao', 'ok'], 'cancelled' => ['Đã hủy', 'bad'], 'return_requested' => ['Yêu cầu đổi trả', 'warn'],
];
function order_status_label(string $s): string { return ORDER_STATUSES[$s][0] ?? $s; }
function order_status_badge(string $s): string
{
    return '<span class="sz-badge is-' . e(ORDER_STATUSES[$s][1] ?? 'info') . '">' . e(order_status_label($s)) . '</span>';
}
function stars(float $rating): string
{
    $out = '';
    for ($i = 1; $i <= 5; $i++) { $out .= '<svg class="i' . ($rating >= $i - 0.25 ? '' : ' is-off') . '" aria-hidden="true"><use href="#i-star"/></svg>'; }
    return '<span class="sz-stars" role="img" aria-label="' . e(number_format($rating, 1)) . ' trên 5 sao">' . $out . '</span>';
}
