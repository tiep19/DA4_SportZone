<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

/** Cài đặt website: thông tin cửa hàng hiển thị ở đầu trang và chân trang. */
final class SettingsService
{
    /** key => [nhãn, độ dài tối đa] */
    public const FIELDS = [
        'store_tagline' => ['Slogan', 200],
        'store_phone' => ['Số điện thoại', 20],
        'store_email' => ['Email liên hệ', 150],
        'store_address' => ['Địa chỉ cửa hàng', 255],
        'store_hours' => ['Giờ mở cửa', 120],
        'hero_interval_seconds' => ['Banner tự chuyển sau (giây, 0 = tắt)', 3],
        'bank_name' => ['Ngân hàng nhận chuyển khoản', 100],
        'bank_account_name' => ['Chủ tài khoản', 120],
        'bank_account_number' => ['Số tài khoản', 40],
    ];

    public function current(): array
    {
        $rows = Database::select('SELECT setting_key, setting_value FROM settings WHERE setting_key IN (' . implode(',', array_fill(0, count(self::FIELDS), '?')) . ')', array_keys(self::FIELDS));
        return array_column($rows, 'setting_value', 'setting_key');
    }

    public function save(array $in, int $adminId): void
    {
        foreach (self::FIELDS as $key => [$label, $max]) {
            $v = trim((string) ($in[$key] ?? ''));
            if (mb_strlen($v) > $max) { throw new AdminException("$label tối đa $max ký tự."); }
            if ($key === 'hero_interval_seconds' && ($v === '' || !ctype_digit($v) || (int) $v > 60)) {
                throw new AdminException('Thời gian chuyển banner phải là số nguyên từ 0 đến 60 giây.');
            }
            if ($key === 'store_email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                throw new AdminException('Email liên hệ không đúng định dạng.');
            }
            Database::execute(
                "INSERT INTO settings (setting_key, setting_value, group_name) VALUES (?, ?, 'general')
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                [$key, $v]
            );
        }
        ActivityLogger::log('settings.updated', 'settings', null, 'Cập nhật thông tin cửa hàng', $adminId);
    }
}
