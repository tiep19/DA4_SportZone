<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Integrations\Mail\MailerFactory;
use Throwable;

/**
 * Vòng đời đơn hàng (Bước 8). Mọi thay đổi chạy trong transaction, khóa dòng đơn (FOR UPDATE) và so khớp trạng thái
 * "từ" mà nhân viên đang nhìn thấy, nên hai người bấm cùng lúc hoặc bấm đúp không thể hoàn kho hai lần hay nhảy cóc trạng thái.
 *
 *   pending → confirmed → processing → shipping → delivered
 *   Hủy được từ pending / confirmed / processing / shipping (hoàn kho). delivered và cancelled là trạng thái cuối ở bước này
 *   (đổi trả sau khi giao thuộc Bước 10).
 */
final class OrderService
{
    public const FLOW = ['pending' => 'confirmed', 'confirmed' => 'processing', 'processing' => 'shipping', 'shipping' => 'delivered'];
    public const CANCELLABLE = ['pending', 'confirmed', 'processing', 'shipping'];
    public const CANCEL_REASONS = ['Khách yêu cầu hủy', 'Không liên lạc được với khách', 'Hết hàng / không đủ hàng', 'Thông tin đặt hàng sai', 'Đặt trùng đơn', 'Lý do khác'];

    /** Trạng thái kế tiếp hợp lệ (hoặc null nếu đã ở trạng thái cuối). */
    public static function next(string $status): ?string { return self::FLOW[$status] ?? null; }
    public static function canCancel(string $status): bool { return in_array($status, self::CANCELLABLE, true); }

    /** Chuyển sang bước kế tiếp. $from = trạng thái nhân viên đang thấy trên màn hình. */
    public function advance(int $orderId, string $from, string $to, ?string $note, int $by): array
    {
        $o = Database::transaction(function () use ($orderId, $from, $to, $note, $by) {
            $o = $this->lock($orderId);
            if ($o['status'] !== $from) { throw new OrderException('Đơn hàng vừa được người khác cập nhật (hiện là "' . order_status_label($o['status']) . '"). Hãy xem lại rồi thao tác tiếp.'); }
            if (self::next($o['status']) !== $to) { throw new OrderException('Không thể chuyển từ "' . order_status_label($o['status']) . '" sang "' . order_status_label($to) . '".'); }

            Database::execute('UPDATE orders SET status = ? WHERE id = ?', [$to, $orderId]);
            if ($to === 'delivered') {   // COD: giao xong tức là đã thu tiền
                Database::execute("UPDATE orders SET payment_status = 'paid' WHERE id = ? AND payment_status = 'unpaid'", [$orderId]);
                Database::execute("UPDATE payments SET status = 'success', paid_at = ? WHERE order_id = ? AND status = 'pending'", [now(), $orderId]);
            }
            Database::insert('order_status_history', ['order_id' => $orderId, 'from_status' => $from, 'to_status' => $to, 'note' => $note, 'changed_by' => $by]);
            return $o;
        });
        $this->after('order.status', $o, $by, 'Chuyển "' . order_status_label($from) . '" → "' . order_status_label($to) . '"', $to);
        return ['order_code' => $o['order_code']];
    }

    /** Hủy đơn: hoàn kho + sổ kho, trả lại lượt bán và lượt dùng mã, đóng giao dịch thanh toán chờ. */
    public function cancel(int $orderId, string $from, string $reason, int $by): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) { throw new OrderException('Vui lòng chọn hoặc nhập lý do hủy đơn.'); }
        $o = Database::transaction(function () use ($orderId, $from, $reason, $by) {
            $o = $this->lock($orderId);
            if ($o['status'] !== $from) { throw new OrderException('Đơn hàng vừa được người khác cập nhật (hiện là "' . order_status_label($o['status']) . '"). Hãy xem lại rồi thao tác tiếp.'); }
            if (!self::canCancel($o['status'])) { throw new OrderException('Đơn ở trạng thái "' . order_status_label($o['status']) . '" không thể hủy.'); }

            $items = Database::select('SELECT variant_id, product_id, quantity FROM order_items WHERE order_id = ? ORDER BY variant_id', [$orderId]);
            $vids = array_values(array_filter(array_map(fn($i) => $i['variant_id'] !== null ? (int) $i['variant_id'] : null, $items)));
            $locked = [];
            if ($vids) {
                $ph = implode(',', array_fill(0, count($vids), '?'));
                foreach (Database::select("SELECT id, stock_qty, low_stock_threshold FROM product_variants WHERE id IN ($ph) ORDER BY id FOR UPDATE", $vids) as $v) { $locked[(int) $v['id']] = $v; }
            }
            foreach ($items as $i) {
                $qty = (int) $i['quantity'];
                if ($i['product_id'] !== null) { Database::execute('UPDATE products SET sold_count = GREATEST(sold_count - ?, 0) WHERE id = ?', [$qty, (int) $i['product_id']]); }
                $vid = $i['variant_id'] !== null ? (int) $i['variant_id'] : 0;
                if (!isset($locked[$vid])) { continue; }   // biến thể đã bị xóa khỏi hệ thống: không còn kho để hoàn
                $before = (int) $locked[$vid]['stock_qty']; $after = $before + $qty;
                Database::execute('UPDATE product_variants SET stock_qty = ? WHERE id = ?', [$after, $vid]);
                Database::insert('inventory_transactions', ['variant_id' => $vid, 'type' => 'cancel_return', 'quantity_change' => $qty, 'stock_before' => $before, 'stock_after' => $after,
                    'reference_type' => 'order', 'reference_id' => $orderId, 'note' => 'Hủy đơn ' . $o['order_code'] . ' – hoàn kho', 'created_by' => $by]);
                $locked[$vid]['stock_qty'] = $after;   // cùng biến thể xuất hiện lần nữa vẫn cộng dồn đúng
                InventoryService::syncAlert($vid, $after, (int) $locked[$vid]['low_stock_threshold']);
            }
            $usage = Database::first('SELECT id, coupon_id FROM coupon_usages WHERE order_id = ?', [$orderId]);
            if ($usage) {
                Database::execute('DELETE FROM coupon_usages WHERE id = ?', [$usage['id']]);
                Database::execute('UPDATE coupons SET used_count = GREATEST(used_count - 1, 0) WHERE id = ?', [$usage['coupon_id']]);
            }
            Database::execute("UPDATE payments SET status = 'failed' WHERE order_id = ? AND status = 'pending'", [$orderId]);
            Database::execute("UPDATE orders SET status = 'cancelled', cancel_reason = ? WHERE id = ?", [mb_substr($reason, 0, 255), $orderId]);
            Database::insert('order_status_history', ['order_id' => $orderId, 'from_status' => $from, 'to_status' => 'cancelled', 'note' => mb_substr($reason, 0, 255), 'changed_by' => $by]);
            return $o;
        });
        $this->after('order.cancelled', $o, $by, 'Hủy đơn – ' . $reason, 'cancelled', $reason);
        return ['order_code' => $o['order_code']];
    }

    private function lock(int $orderId): array
    {
        $o = Database::first('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
        if (!$o) { throw new OrderException('Không tìm thấy đơn hàng.'); }
        return $o;
    }

    /** Việc phụ sau khi đã commit: ghi nhật ký, email khách. Lỗi ở đây không được làm hỏng thao tác chính. */
    private function after(string $action, array $o, int $by, string $desc, string $status, ?string $reason = null): void
    {
        try { ActivityLogger::log($action, 'order', (int) $o['id'], $o['order_code'] . ': ' . $desc, $by); } catch (Throwable) {}
        if (empty($o['customer_email'])) { return; }
        try {
            $msg = match ($status) {
                'confirmed' => 'đã được xác nhận và đang chuẩn bị.', 'processing' => 'đang được đóng gói.', 'shipping' => 'đã được giao cho đơn vị vận chuyển.',
                'delivered' => 'đã giao thành công. Cảm ơn bạn đã mua sắm tại SPORTZONE!', 'cancelled' => 'đã được hủy' . ($reason ? ' (lý do: ' . $reason . ')' : '') . '.', default => 'đã được cập nhật.',
            };
            MailerFactory::make()->send($o['customer_email'], 'Cập nhật đơn hàng ' . $o['order_code'] . ' – SPORTZONE',
                '<p>Xin chào ' . e($o['customer_name']) . ',</p><p>Đơn hàng <b>' . e($o['order_code']) . '</b> của bạn ' . e($msg) . '</p>');
        } catch (Throwable $e) { \App\Core\Logger::error('Không gửi được email cập nhật đơn: ' . $e->getMessage()); }
    }
}
