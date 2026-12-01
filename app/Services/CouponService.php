<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

/** Khuyến mãi: tạo, sửa, bật/tắt mã giảm giá. Mã đã có đơn dùng thì không đổi mã được. */
final class CouponService
{
    public const PER_PAGE = 20;

    public function search(int $page): array
    {
        $total = (int) Database::value('SELECT COUNT(*) FROM coupons');
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $items = Database::select('SELECT * FROM coupons ORDER BY id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function find(int $id): ?array
    {
        return Database::first('SELECT * FROM coupons WHERE id = ?', [$id]);
    }

    public function save(?int $id, array $in, int $adminId): int
    {
        $code = strtoupper(trim((string) ($in['code'] ?? '')));
        if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
            throw new AdminException('Mã khuyến mãi 3–40 ký tự, chỉ gồm chữ không dấu, số, "_" hoặc "-".');
        }
        if (Database::value('SELECT COUNT(*) FROM coupons WHERE code = ? AND id <> ?', [$code, $id ?? 0])) {
            throw new AdminException('Mã này đã tồn tại.');
        }
        $type = (string) ($in['discount_type'] ?? '');
        if (!in_array($type, ['percent', 'fixed'], true)) { throw new AdminException('Loại giảm giá không hợp lệ.'); }
        $value = (int) ($in['discount_value'] ?? 0);
        if ($type === 'percent' && ($value < 1 || $value > 100)) { throw new AdminException('Giảm theo % phải từ 1 đến 100.'); }
        if ($type === 'fixed' && $value < 1) { throw new AdminException('Số tiền giảm phải lớn hơn 0.'); }
        $maxDiscount = $type === 'percent' && ($in['max_discount'] ?? '') !== '' ? (int) $in['max_discount'] : null;
        if ($maxDiscount !== null && $maxDiscount < 1) { throw new AdminException('Mức giảm tối đa phải lớn hơn 0.'); }
        $minOrder = max(0, (int) ($in['min_order_amount'] ?? 0));
        $usageLimit = ($in['usage_limit'] ?? '') !== '' ? (int) $in['usage_limit'] : null;
        $perUser = ($in['per_user_limit'] ?? '') !== '' ? (int) $in['per_user_limit'] : null;
        if (($usageLimit !== null && $usageLimit < 1) || ($perUser !== null && $perUser < 1)) {
            throw new AdminException('Giới hạn số lần dùng phải lớn hơn 0 (hoặc để trống).');
        }
        $starts = $this->dt($in['starts_at'] ?? '');
        $ends = $this->dt($in['ends_at'] ?? '');
        if (!$starts || !$ends) { throw new AdminException('Vui lòng nhập thời gian bắt đầu và kết thúc.'); }
        if ($ends <= $starts) { throw new AdminException('Thời gian kết thúc phải sau thời gian bắt đầu.'); }

        $data = [
            'description' => mb_substr(trim((string) ($in['description'] ?? '')), 0, 255) ?: null,
            'discount_type' => $type, 'discount_value' => $value, 'max_discount' => $maxDiscount,
            'min_order_amount' => $minOrder, 'usage_limit' => $usageLimit, 'per_user_limit' => $perUser,
            'starts_at' => $starts, 'ends_at' => $ends, 'is_active' => isset($in['is_active']) ? 1 : 0,
        ];
        if ($id === null) {
            $data['code'] = $code;
            $newId = Database::insert('coupons', $data);
            ActivityLogger::log('coupon.created', 'coupon', $newId, 'Tạo mã ' . $code, $adminId);
            return $newId;
        }
        $old = $this->find($id) ?? throw new AdminException('Không tìm thấy mã khuyến mãi.');
        if ($old['code'] !== $code && (int) $old['used_count'] > 0) {
            throw new AdminException('Mã đã được sử dụng nên không đổi được mã.');
        }
        $data['code'] = $code;
        Database::update('coupons', $data, 'id = ?', [$id]);
        ActivityLogger::log('coupon.updated', 'coupon', $id, 'Sửa mã ' . $code, $adminId);
        return $id;
    }

    public function toggle(int $id, int $adminId): void
    {
        $c = $this->find($id) ?? throw new AdminException('Không tìm thấy mã khuyến mãi.');
        $on = (int) $c['is_active'] !== 1;
        Database::update('coupons', ['is_active' => $on ? 1 : 0], 'id = ?', [$id]);
        ActivityLogger::log('coupon.toggled', 'coupon', $id, ($on ? 'Bật' : 'Tắt') . ' mã ' . $c['code'], $adminId);
    }

    /** Chuyển "Y-m-d\TH:i" (ô datetime-local) thành DATETIME; null nếu không hợp lệ. */
    private function dt(mixed $v): ?string
    {
        if (!is_string($v) || $v === '') { return null; }
        $d = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $v);
        return $d ? $d->format('Y-m-d H:i:00') : null;
    }
}
