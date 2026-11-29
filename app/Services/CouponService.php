<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

/** Kiểm tra mã giảm giá và tính số tiền giảm. Dùng cho giỏ hàng (xem trước) và lúc đặt hàng (kiểm tra lại, có khóa dòng). */
final class CouponService
{
    /**
     * @return array{ok:bool, message:string, discount:float, coupon:?array}
     * $lock = true khi đang trong transaction đặt hàng: khóa dòng mã để hai đơn cùng lúc không vượt quá số lượt.
     */
    public function evaluate(string $code, float $subtotal, ?int $userId, bool $lock = false): array
    {
        $code = strtoupper(trim($code));
        if ($code === '') { return $this->fail('Vui lòng nhập mã giảm giá.'); }

        $c = Database::first('SELECT * FROM coupons WHERE code = ?' . ($lock ? ' FOR UPDATE' : ''), [$code]);
        if (!$c) { return $this->fail('Mã giảm giá không tồn tại.'); }
        if (!(int) $c['is_active']) { return $this->fail('Mã giảm giá hiện không khả dụng.', $c); }

        $now = now();
        if ($now < $c['starts_at']) { return $this->fail('Mã giảm giá chưa đến thời gian áp dụng (từ ' . format_datetime($c['starts_at'], 'd/m/Y') . ').', $c); }
        if ($now > $c['ends_at'])   { return $this->fail('Mã giảm giá đã hết hạn.', $c); }

        if ($c['usage_limit'] !== null && (int) $c['used_count'] >= (int) $c['usage_limit']) {
            return $this->fail('Mã giảm giá đã hết lượt sử dụng.', $c);
        }
        if ($c['per_user_limit'] !== null) {
            if ($userId === null) { return $this->fail('Mã này chỉ dành cho tài khoản đã đăng nhập. Vui lòng đăng nhập để sử dụng.', $c); }
            $used = (int) Database::value('SELECT COUNT(*) FROM coupon_usages WHERE coupon_id = ? AND user_id = ?', [$c['id'], $userId]);
            if ($used >= (int) $c['per_user_limit']) { return $this->fail('Bạn đã dùng hết số lần cho phép của mã này.', $c); }
        }
        $min = (float) $c['min_order_amount'];
        if ($subtotal < $min) {
            return $this->fail('Đơn hàng cần từ ' . money($min) . ' để dùng mã này (còn thiếu ' . money($min - $subtotal) . ').', $c);
        }

        $value = (float) $c['discount_value'];
        if ($c['discount_type'] === 'percent') {
            $discount = round($subtotal * $value / 100);
            if ($c['max_discount'] !== null && (float) $c['max_discount'] > 0) { $discount = min($discount, (float) $c['max_discount']); }
        } else {
            $discount = $value;
        }
        $discount = max(0.0, min($discount, $subtotal));   // không bao giờ giảm quá tiền hàng
        return ['ok' => true, 'message' => 'Đã áp dụng mã ' . $c['code'] . ': giảm ' . money($discount) . '.', 'discount' => $discount, 'coupon' => $c];
    }

    private function fail(string $message, ?array $coupon = null): array
    {
        return ['ok' => false, 'message' => $message, 'discount' => 0.0, 'coupon' => $coupon];
    }
}
