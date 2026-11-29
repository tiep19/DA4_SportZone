<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Integrations\Mail\MailerFactory;
use App\Integrations\Payment\PaymentGatewayFactory;
use App\Repositories\CartRepository;
use App\Repositories\SettingRepository;
use PDOException;
use Throwable;

/**
 * Đặt hàng COD trong MỘT transaction: khóa giỏ + khóa các biến thể (theo thứ tự id để tránh deadlock),
 * kiểm tra lại tồn kho/giá/mã giảm giá, tạo đơn + chi tiết (snapshot) + lịch sử + thanh toán,
 * trừ kho có sổ kho, ghi lượt dùng mã, rồi xóa giỏ. Lỗi ở bất kỳ bước nào => rollback toàn bộ.
 */
final class CheckoutService
{
    /**
     * @param array $in customer_name, customer_phone, customer_email|null, shipping_method_id, payment_method_id,
     *                  province_id|null, ward_name|null, address_line|null, note|null
     * @return array{order_id:int, order_code:string}
     * @throws CheckoutException
     */
    public function place(int $cartId, ?int $userId, array $in): array
    {
        $result = Database::transaction(function () use ($cartId, $userId, $in) {
            // 1. Khóa giỏ: hai tab bấm đặt cùng lúc thì tab sau thấy giỏ đã trống
            if (!Database::value('SELECT id FROM carts WHERE id = ? FOR UPDATE', [$cartId])) { throw new CheckoutException('Giỏ hàng không còn tồn tại.', '/cart'); }
            $cart = Database::first('SELECT * FROM carts WHERE id = ?', [$cartId]);
            $items = Database::select('SELECT variant_id, quantity FROM cart_items WHERE cart_id = ? ORDER BY variant_id', [$cartId]);
            if (!$items) { throw new CheckoutException('Giỏ hàng của bạn đang trống.', '/cart'); }

            // 2. Khóa các biến thể rồi đọc thông tin
            $ids = array_map(fn($i) => (int) $i['variant_id'], $items);
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $locked = [];
            foreach (Database::select("SELECT id, stock_qty FROM product_variants WHERE id IN ($ph) ORDER BY id FOR UPDATE", $ids) as $r) { $locked[(int) $r['id']] = (int) $r['stock_qty']; }
            $info = [];
            foreach (Database::select(
                "SELECT v.id, v.sku, v.price AS v_price, v.sale_price AS v_sale, v.is_active, v.low_stock_threshold,
                        p.id AS product_id, p.name, p.base_price, p.sale_price AS p_sale, p.status AS p_status, p.deleted_at AS p_deleted,
                        s.name AS size_name, c.name AS color_name,
                        COALESCE((SELECT i.path FROM product_images i WHERE i.product_id = p.id AND i.color_id = v.color_id ORDER BY i.is_primary DESC, i.sort_order LIMIT 1),
                                 (SELECT i.path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_primary DESC, i.sort_order LIMIT 1)) AS image
                 FROM product_variants v JOIN products p ON p.id = v.product_id JOIN sizes s ON s.id = v.size_id JOIN colors c ON c.id = v.color_id
                 WHERE v.id IN ($ph)", $ids) as $r) { $info[(int) $r['id']] = $r; }

            // 3. Kiểm tra từng dòng và tính tiền hàng bằng giá trong DB
            $lines = []; $subtotal = 0.0;
            foreach ($items as $it) {
                $vid = (int) $it['variant_id']; $qty = (int) $it['quantity']; $v = $info[$vid] ?? null;
                if (!$v || !(int) $v['is_active'] || $v['p_status'] !== 'active' || $v['p_deleted'] !== null) {
                    throw new CheckoutException(($v['name'] ?? 'Một sản phẩm') . ' hiện không còn bán. Vui lòng xóa khỏi giỏ hàng.', '/cart');
                }
                $stock = $locked[$vid] ?? 0;
                if ($stock < $qty) {
                    throw new CheckoutException($v['name'] . ' (' . $v['color_name'] . ', ' . $v['size_name'] . ') chỉ còn ' . $stock . ' sản phẩm. Vui lòng cập nhật giỏ hàng.', '/cart');
                }
                [$unit] = CartService::unitPrice($v);
                $line = $unit * $qty; $subtotal += $line;
                $lines[] = ['v' => $v, 'qty' => $qty, 'unit' => $unit, 'line' => $line, 'stock_before' => $stock];
            }

            // 4. Phương thức giao hàng, thanh toán
            $ship = ShippingService::find((int) $in['shipping_method_id'], $subtotal);
            if (!$ship) { throw new CheckoutException('Phương thức giao hàng không hợp lệ.'); }
            $pay = Database::first('SELECT * FROM payment_methods WHERE id = ? AND is_active = 1', [(int) $in['payment_method_id']]);
            $gateway = $pay ? PaymentGatewayFactory::make((string) $pay['code']) : null;
            if (!$pay || !$gateway) { throw new CheckoutException('Phương thức thanh toán này chưa được hỗ trợ.'); }

            // 5. Mã giảm giá: kiểm tra lại có khóa dòng
            $couponId = null; $couponCode = null; $discount = 0.0;
            if (!empty($cart['coupon_code'])) {
                $cr = (new CouponService())->evaluate((string) $cart['coupon_code'], $subtotal, $userId, true);
                if (!$cr['ok']) { throw new CheckoutException($cr['message'], '/cart'); }
                $couponId = (int) $cr['coupon']['id']; $couponCode = (string) $cr['coupon']['code']; $discount = $cr['discount'];
            }
            $fee = (float) $ship['fee'];
            $total = max(0.0, $subtotal + $fee - $discount);

            // 6. Địa chỉ nhận hàng
            if ($ship['code'] === 'pickup') {
                $provId = null; $provName = 'Nhận tại cửa hàng'; $wardId = null; $wardName = null;
                $line1 = trim(SettingRepository::get('store_address')) ?: 'Nhận tại cửa hàng SPORTZONE';
            } else {
                $prov = Database::first('SELECT id, name FROM provinces WHERE id = ?', [(int) $in['province_id']]);
                if (!$prov) { throw new CheckoutException('Tỉnh/thành phố không hợp lệ.'); }
                $provId = (int) $prov['id']; $provName = $prov['name'];
                $wardName = $in['ward_name'] !== null ? (string) $in['ward_name'] : null;
                $wardId = $wardName ? Database::value('SELECT id FROM wards WHERE province_id = ? AND name = ? LIMIT 1', [$provId, $wardName]) : null;
                $line1 = (string) $in['address_line'];
            }

            // 7. Tạo đơn (mã SZyymmdd-nnnn; trùng mã do hai đơn cùng lúc thì thử lại)
            $now = now(); $orderId = 0; $code = ''; $seq = $this->nextSeq();
            for ($try = 0; $try < 25; $try++, $seq++) {
                $code = 'SZ' . date('ymd') . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
                try {
                    $orderId = Database::insert('orders', [
                        'order_code' => $code, 'user_id' => $userId, 'customer_name' => $in['customer_name'], 'customer_email' => $in['customer_email'],
                        'customer_phone' => $in['customer_phone'], 'ship_province_id' => $provId, 'ship_ward_id' => $wardId !== null ? (int) $wardId : null,
                        'ship_province_name' => $provName, 'ship_ward_name' => $wardName, 'ship_address_line' => $line1, 'note' => $in['note'],
                        'shipping_method_id' => (int) $ship['id'], 'payment_method_id' => (int) $pay['id'],
                        'subtotal' => $subtotal, 'shipping_fee' => $fee, 'discount_amount' => $discount, 'total' => $total,
                        'coupon_id' => $couponId, 'coupon_code' => $couponCode, 'payment_status' => 'unpaid', 'status' => 'pending', 'placed_at' => $now,
                    ]);
                    break;
                } catch (PDOException $e) {
                    if (($e->errorInfo[1] ?? 0) !== 1062 || $try === 24) { throw $e; }
                }
            }

            // 8. Chi tiết đơn (snapshot), trừ kho + sổ kho, cảnh báo tồn thấp, số lượng đã bán
            foreach ($lines as $l) {
                $v = $l['v']; $vid = (int) $v['id'];
                Database::insert('order_items', [
                    'order_id' => $orderId, 'variant_id' => $vid, 'product_id' => (int) $v['product_id'], 'product_name' => $v['name'], 'sku' => $v['sku'],
                    'size_name' => $v['size_name'], 'color_name' => $v['color_name'], 'image' => $v['image'],
                    'unit_price' => $l['unit'], 'quantity' => $l['qty'], 'line_total' => $l['line'],
                ]);
                if (Database::execute('UPDATE product_variants SET stock_qty = stock_qty - ? WHERE id = ? AND stock_qty >= ?', [$l['qty'], $vid, $l['qty']]) !== 1) {
                    throw new CheckoutException($v['name'] . ' vừa hết hàng. Vui lòng cập nhật giỏ hàng.', '/cart');
                }
                $after = $l['stock_before'] - $l['qty'];
                Database::insert('inventory_transactions', [
                    'variant_id' => $vid, 'type' => 'sale', 'quantity_change' => -$l['qty'], 'stock_before' => $l['stock_before'], 'stock_after' => $after,
                    'reference_type' => 'order', 'reference_id' => $orderId, 'note' => 'Bán hàng – đơn ' . $code, 'created_by' => $userId,
                ]);
                if ($after <= (int) $v['low_stock_threshold'] && !Database::value("SELECT id FROM stock_alerts WHERE variant_id = ? AND status = 'open' LIMIT 1", [$vid])) {
                    Database::insert('stock_alerts', ['variant_id' => $vid, 'status' => 'open', 'triggered_stock' => $after, 'triggered_at' => $now]);
                }
                Database::execute('UPDATE products SET sold_count = sold_count + ? WHERE id = ?', [$l['qty'], (int) $v['product_id']]);
            }

            // 9. Lượt dùng mã (điều kiện used_count < usage_limit chống vượt lượt khi nhiều đơn cùng lúc)
            if ($couponId !== null) {
                if (Database::execute('UPDATE coupons SET used_count = used_count + 1 WHERE id = ? AND (usage_limit IS NULL OR used_count < usage_limit)', [$couponId]) !== 1) {
                    throw new CheckoutException('Mã giảm giá đã hết lượt sử dụng.', '/cart');
                }
                Database::insert('coupon_usages', ['coupon_id' => $couponId, 'user_id' => $userId, 'order_id' => $orderId, 'discount_amount' => $discount]);
            }

            // 10. Lịch sử trạng thái + giao dịch thanh toán
            Database::insert('order_status_history', ['order_id' => $orderId, 'from_status' => null, 'to_status' => 'pending', 'note' => 'Khách đặt hàng', 'changed_by' => $userId]);
            $g = $gateway->initiate(['order_code' => $code, 'total' => $total]);
            Database::insert('payments', [
                'order_id' => $orderId, 'payment_method_id' => (int) $pay['id'], 'provider' => $gateway->code(), 'txn_ref' => $code,
                'provider_txn_no' => $g['provider_txn_no'], 'amount' => $total, 'status' => $g['status'],
            ]);

            // 11. Dọn giỏ
            (new CartRepository())->clear($cartId);
            (new CartRepository())->setCoupon($cartId, null);

            return ['order_id' => $orderId, 'order_code' => $code, 'total' => $total];
        });

        // Sau khi đã commit: các việc phụ không được làm hỏng đơn hàng
        try {
            \App\Services\ActivityLogger::log('order.placed', 'order', $result['order_id'], 'Đặt hàng ' . $result['order_code'] . ' – ' . money($result['total']), $userId);
        } catch (Throwable) {}
        $this->sendConfirmation($result['order_id'], $in['customer_email'] ?? null);
        return ['order_id' => $result['order_id'], 'order_code' => $result['order_code']];
    }

    /** Số thứ tự đầu tiên có thể dùng trong ngày. Nếu một đơn khác vừa lấy mất thì vòng lặp ở trên tự thử số kế tiếp. */
    private function nextSeq(): int
    {
        $last = Database::value('SELECT MAX(order_code) FROM orders WHERE order_code LIKE ?', ['SZ' . date('ymd') . '-%']);
        return $last ? (int) substr((string) $last, -4) + 1 : 1;
    }

    /** Email xác nhận (hiện ghi ra storage/mail nhờ LogMailer; sang SMTP thật ở Đồ án thực tập mà không phải sửa chỗ này). */
    private function sendConfirmation(int $orderId, ?string $email): void
    {
        if (!$email) { return; }
        try {
            $o = Database::first('SELECT * FROM orders WHERE id = ?', [$orderId]);
            if (!$o) { return; }
            $rows = '';
            foreach (Database::select('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$orderId]) as $i) {
                $rows .= '<tr><td>' . e($i['product_name']) . '<br><small>' . e(trim(($i['color_name'] ?? '') . ' / ' . ($i['size_name'] ?? ''), ' /')) . '</small></td>'
                    . '<td align="center">' . (int) $i['quantity'] . '</td><td align="right">' . e(money($i['line_total'])) . '</td></tr>';
            }
            $html = '<p>Xin chào ' . e($o['customer_name']) . ',</p><p>SPORTZONE đã nhận đơn hàng <b>' . e($o['order_code']) . '</b> của bạn. Chúng tôi sẽ sớm liên hệ để xác nhận.</p>'
                . '<table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse"><tr><th>Sản phẩm</th><th>SL</th><th>Thành tiền</th></tr>' . $rows . '</table>'
                . '<p>Tạm tính: ' . e(money($o['subtotal'])) . '<br>Phí giao hàng: ' . e(money($o['shipping_fee'])) . '<br>Giảm giá: ' . e(money($o['discount_amount']))
                . '<br><b>Tổng thanh toán: ' . e(money($o['total'])) . '</b> (thanh toán khi nhận hàng)</p>'
                . '<p>Giao đến: ' . e($o['customer_phone']) . ' – ' . e(implode(', ', array_filter([$o['ship_address_line'], $o['ship_ward_name'], $o['ship_province_name']]))) . '</p>';
            MailerFactory::make()->send($email, 'Xác nhận đơn hàng ' . $o['order_code'] . ' – SPORTZONE', $html);
        } catch (Throwable $e) {
            \App\Core\Logger::error('Không gửi được email xác nhận đơn: ' . $e->getMessage());
        }
    }
}
