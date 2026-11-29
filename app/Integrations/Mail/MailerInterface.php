<?php
declare(strict_types=1);
namespace App\Integrations\Mail;

interface MailerInterface
{
    /** @return bool true nếu đã gửi (hoặc đã ghi log) thành công */
    public function send(string $to, string $subject, string $htmlBody): bool;
}
