<?php
declare(strict_types=1);
namespace App\Integrations\Mail;

final class MailerFactory
{
    public static function make(): MailerInterface
    {
        // 'smtp' sẽ được bổ sung ở Đồ án thực tập; hiện mọi cấu hình đều dùng LogMailer.
        return new LogMailer();
    }
}
