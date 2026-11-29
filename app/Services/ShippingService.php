<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

/** Phí giao hàng: phí cơ bản của phương thức, miễn phí khi tiền hàng (trước giảm giá) đạt ngưỡng. Nhận tại cửa hàng luôn 0đ. */
final class ShippingService
{
    public static function fee(array $method, float $subtotal): float
    {
        if ($method['code'] === 'pickup') { return 0.0; }
        if ($method['free_threshold'] !== null && $subtotal >= (float) $method['free_threshold']) { return 0.0; }
        return (float) $method['base_fee'];
    }

    /** Các phương thức đang bật kèm phí đã tính theo tiền hàng hiện tại. */
    public static function methods(float $subtotal): array
    {
        $out = [];
        foreach (Database::select('SELECT * FROM shipping_methods WHERE is_active = 1 ORDER BY sort_order, id') as $m) {
            $fee = self::fee($m, $subtotal);
            $m['fee'] = $fee;
            $m['is_free'] = $fee === 0.0 && $m['code'] !== 'pickup';
            $out[] = $m;
        }
        return $out;
    }

    public static function find(int $id, float $subtotal): ?array
    {
        $m = Database::first('SELECT * FROM shipping_methods WHERE id = ? AND is_active = 1', [$id]);
        if (!$m) { return null; }
        $m['fee'] = self::fee($m, $subtotal);
        return $m;
    }

    /** Gợi ý ở giỏ hàng: còn thiếu bao nhiêu để được miễn phí giao hàng tiêu chuẩn (null nếu không áp dụng). */
    public static function freeShipHint(float $subtotal): ?array
    {
        $m = Database::first("SELECT name, free_threshold FROM shipping_methods WHERE code = 'standard' AND is_active = 1 AND free_threshold IS NOT NULL");
        if (!$m) { return null; }
        $t = (float) $m['free_threshold'];
        return ['threshold' => $t, 'missing' => max(0.0, $t - $subtotal), 'reached' => $subtotal >= $t, 'percent' => $t > 0 ? (int) min(100, floor($subtotal / $t * 100)) : 100];
    }
}
