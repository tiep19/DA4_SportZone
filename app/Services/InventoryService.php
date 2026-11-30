<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

/** Nhập kho / điều chỉnh tồn kho. Mọi thay đổi đều khóa dòng biến thể và ghi sổ kho (inventory_transactions) trong cùng transaction. */
final class InventoryService
{
    public const MAX_QTY = 100000;

    /** Nhập thêm hàng: +$qty. @return int tồn sau khi nhập */
    public function receive(int $variantId, int $qty, ?string $note, int $by): int
    {
        if ($qty < 1 || $qty > self::MAX_QTY) { throw new OrderException('Số lượng nhập phải từ 1 đến ' . number_format(self::MAX_QTY, 0, ',', '.') . '.'); }
        return $this->apply($variantId, 'import', fn(int $cur) => $cur + $qty, $note !== null && trim($note) !== '' ? trim($note) : 'Nhập kho', $by);
    }

    /** Kiểm kê: đặt tồn kho thành $newQty (bắt buộc có lý do). @return int tồn sau khi điều chỉnh */
    public function adjust(int $variantId, int $newQty, string $reason, int $by): int
    {
        $reason = trim($reason);
        if ($newQty < 0 || $newQty > self::MAX_QTY) { throw new OrderException('Số lượng tồn mới phải từ 0 đến ' . number_format(self::MAX_QTY, 0, ',', '.') . '.'); }
        if (mb_strlen($reason) < 3) { throw new OrderException('Vui lòng nhập lý do điều chỉnh (ví dụ: kiểm kê, hàng lỗi, thất thoát).'); }
        return $this->apply($variantId, 'adjust', fn(int $cur) => $newQty, 'Điều chỉnh: ' . $reason, $by);
    }

    private function apply(int $variantId, string $type, callable $compute, string $note, int $by): int
    {
        return Database::transaction(function () use ($variantId, $type, $compute, $note, $by) {
            $v = Database::first('SELECT id, stock_qty, low_stock_threshold FROM product_variants WHERE id = ? FOR UPDATE', [$variantId]);
            if (!$v) { throw new OrderException('Không tìm thấy biến thể sản phẩm.'); }
            $before = (int) $v['stock_qty']; $after = (int) $compute($before);
            if ($after === $before) { throw new OrderException('Số lượng không thay đổi so với tồn kho hiện tại (' . $before . ').'); }
            Database::execute('UPDATE product_variants SET stock_qty = ? WHERE id = ?', [$after, $variantId]);
            Database::insert('inventory_transactions', ['variant_id' => $variantId, 'type' => $type, 'quantity_change' => $after - $before, 'stock_before' => $before, 'stock_after' => $after,
                'reference_type' => 'manual', 'reference_id' => null, 'note' => mb_substr($note, 0, 255), 'created_by' => $by]);
            self::syncAlert($variantId, $after, (int) $v['low_stock_threshold']);
            ActivityLogger::log('inventory.' . $type, 'variant', $variantId, ($after - $before > 0 ? '+' : '') . ($after - $before) . ' (tồn ' . $before . ' → ' . $after . '): ' . $note, $by);
            return $after;
        });
    }

    /** Tồn xuống ngưỡng thấp thì mở cảnh báo (nếu chưa có); tồn đã trên ngưỡng thì đóng các cảnh báo đang mở. */
    public static function syncAlert(int $variantId, int $stock, int $threshold): void
    {
        $open = Database::value("SELECT id FROM stock_alerts WHERE variant_id = ? AND status = 'open' LIMIT 1", [$variantId]);
        if ($stock <= $threshold && !$open) {
            Database::insert('stock_alerts', ['variant_id' => $variantId, 'status' => 'open', 'triggered_stock' => $stock, 'triggered_at' => now()]);
        } elseif ($stock > $threshold && $open) {
            Database::execute("UPDATE stock_alerts SET status = 'resolved', resolved_at = ? WHERE variant_id = ? AND status = 'open'", [now(), $variantId]);
        }
    }
}
