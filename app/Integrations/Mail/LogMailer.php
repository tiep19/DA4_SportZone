<?php
declare(strict_types=1);
namespace App\Integrations\Mail;

/** Không cần SMTP: ghi email ra storage/mail/*.html để xem khi phát triển và demo. */
final class LogMailer implements MailerInterface
{
    public function send(string $to, string $subject, string $htmlBody): bool
    {
        $dir = BASE_PATH . '/storage/mail';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $file = $dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.html';
        $doc = '<!doctype html><meta charset="utf-8"><title>' . e($subject) . '</title>'
            . '<p><b>To:</b> ' . e($to) . '<br><b>Subject:</b> ' . e($subject) . '</p><hr>' . $htmlBody;
        return file_put_contents($file, $doc) !== false;
    }
}
