<?php
declare(strict_types=1);
namespace App\Core;

use Throwable;

final class ErrorHandler
{
    public static function register(): void
    {
        set_exception_handler([self::class, 'handle']);
        set_error_handler(function (int $no, string $str, string $file, int $line): bool {
            if (!(error_reporting() & $no)) { return false; }
            throw new \ErrorException($str, 0, $no, $file, $line);
        });
        ini_set('display_errors', config('app.debug') ? '1' : '0');
        error_reporting(E_ALL);
    }

    public static function handle(Throwable $e): void
    {
        $status = $e instanceof HttpException ? $e->status : 500;
        if ($status >= 500) {
            Logger::error($e::class . ': ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        }
        $req = Request::current();
        if (!headers_sent() && ob_get_level() > 0) { while (ob_get_level() > 0) { ob_end_clean(); } }

        if ($req && $req->wantsJson()) {
            $msg = $status >= 500 && !config('app.debug') ? 'Lỗi hệ thống.' : ($e->getMessage() ?: 'Có lỗi xảy ra.');
            Response::json(['ok' => false, 'message' => $msg], $status)->send();
            return;
        }
        $titles = [403 => 'Bạn không có quyền truy cập', 404 => 'Không tìm thấy trang', 405 => 'Thao tác không được hỗ trợ', 413 => 'Dữ liệu tải lên quá lớn',
                   429 => 'Thao tác quá nhanh', 500 => 'Hệ thống đang gặp sự cố'];
        $tpl = ($e instanceof HttpException && $e->page) ? $e->page : (in_array($status, [403, 404], true) ? "errors/$status" : 'errors/500');
        if ($tpl === 'errors/419') { $titles[$status] = 'Phiên làm việc đã hết hạn'; }
        try {
            $html = View::render($tpl, [
                'title' => $titles[$status] ?? 'Có lỗi xảy ra', 'status' => $status,
                'message' => $e->getMessage(),
                'debug' => config('app.debug') && $status >= 500 ? $e : null,
            ]);
        } catch (Throwable) {
            $html = '<h1>' . $status . '</h1><p>' . e($titles[$status] ?? 'Có lỗi xảy ra') . '</p>';
        }
        (new Response($html, $status))->send();
    }
}
