<?php
declare(strict_types=1);
namespace App\Core;

final class Response
{
    private static ?string $nonce = null;

    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = [],
    ) {}

    public static function nonce(): string
    {
        return self::$nonce ??= base64_encode(random_bytes(16));
    }

    public static function redirect(string $to, int $status = 302): self
    {
        $target = preg_match('#^https?://#i', $to) ? $to : url($to);
        return new self('', $status, ['Location' => $target]);
    }

    public static function json(array $data, int $status = 200): self
    {
        return new self(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}',
            $status, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach (self::securityHeaders() as $k => $v) { header("$k: $v"); }
            if (!isset($this->headers['Content-Type'])) { header('Content-Type: text/html; charset=utf-8'); }
            foreach ($this->headers as $k => $v) { header("$k: $v"); }
        }
        echo $this->body;
    }

    private static function securityHeaders(): array
    {
        $n = self::nonce();
        $maps = config('integrations.maps.provider') === 'google' ? ' https://maps.googleapis.com https://maps.gstatic.com' : '';
        $csp = "default-src 'self'; "
            . "script-src 'self' 'nonce-$n'$maps; "
            . "style-src 'self' 'unsafe-inline'; "
            . "font-src 'self' data:; "
            . "img-src 'self' data: blob: https:; "
            . "connect-src 'self'; "
            . "frame-ancestors 'self'; base-uri 'self'; form-action 'self'";
        $h = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options'        => 'SAMEORIGIN',
            'Referrer-Policy'        => 'strict-origin-when-cross-origin',
            'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=(self)',
            'Content-Security-Policy' => $csp,
        ];
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            $h['Strict-Transport-Security'] = 'max-age=15552000';
        }
        return $h;
    }
}
