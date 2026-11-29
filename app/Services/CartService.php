<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use App\Repositories\CartRepository;

/**
 * Nghiệp vụ giỏ hàng. Nguyên tắc: trình duyệt chỉ gửi variant_id + số lượng; giá, tồn kho, mã giảm giá luôn tính lại từ DB.
 * Khách chưa đăng nhập dùng khóa ngẫu nhiên trong session (không phụ thuộc session ID nên không mất khi đăng nhập đổi ID);
 * đăng nhập xong, giỏ khách được gộp vào giỏ thành viên (gộp "lười" ngay lần đầu mở giỏ).
 */
final class CartService
{
    private CartRepository $repo;
    private ?array $cached = null;

    public function __construct() { $this->repo = new CartRepository(); }

    public static function maxLineQty(): int { return (int) config('app.cart.max_line_qty', 20); }

    // ------------------------------------------------------------ giỏ hiện tại
    /** Giỏ của người đang truy cập; $create = true thì tạo mới nếu chưa có. */
    public function current(bool $create = false): ?array
    {
        $uid = auth()->id();
        $key = Session::get('cart_key');
        $key = is_string($key) && preg_match('/^[a-f0-9]{64}$/', $key) ? $key : null;

        if ($uid !== null) {
            $cart = $this->repo->findByUser($uid);
            $guest = $key ? $this->repo->findBySession($key) : null;
            if ($guest) {
                $cart = $this->mergeGuest($guest, $cart, $uid);
                Session::forget('cart_key');
            } elseif ($key) {
                Session::forget('cart_key');
            }
            if (!$cart && $create) { $cart = $this->repo->create($uid, null); }
            return $cart;
        }

        $cart = $key ? $this->repo->findBySession($key) : null;
        if (!$cart && $create) {
            $key = $key ?: bin2hex(random_bytes(32));
            Session::put('cart_key', $key);
            $cart = $this->repo->create(null, $key);
        }
        return $cart;
    }

    private function mergeGuest(array $guest, ?array $userCart, int $uid): ?array
    {
        return Database::transaction(function () use ($guest, $userCart, $uid) {
            if (!$userCart) { $this->repo->attachToUser((int) $guest['id'], $uid); return $this->repo->find((int) $guest['id']); }
            foreach ($this->repo->lines((int) $guest['id']) as $l) {
                $have = $this->repo->quantityOf((int) $userCart['id'], (int) $l['variant_id']);
                $cap = max(1, min((int) $l['stock_qty'], self::maxLineQty()));
                $this->repo->setQuantityForVariant((int) $userCart['id'], (int) $l['variant_id'], min($cap, $have + (int) $l['quantity']));
            }
            if (empty($userCart['coupon_code']) && !empty($guest['coupon_code'])) { $this->repo->setCoupon((int) $userCart['id'], $guest['coupon_code']); }
            $this->repo->delete((int) $guest['id']);
            return $this->repo->find((int) $userCart['id']);
        });
    }

    /** Tổng số sản phẩm (cộng số lượng) cho huy hiệu trên header. Không tạo giỏ mới. */
    public function count(): int
    {
        $cart = $this->current(false);
        return $cart ? $this->repo->count((int) $cart['id']) : 0;
    }

    // ------------------------------------------------------------ thao tác
    /** @return array{ok:bool, message:string, count:int} */
    public function add(int $variantId, int $qty): array
    {
        if ($variantId <= 0 || $qty < 1 || $qty > 10) { return $this->res(false, 'Số lượng không hợp lệ (từ 1 đến 10 mỗi lần thêm).'); }
        $v = $this->repo->variant($variantId);
        if (!$v || !(int) $v['is_active'] || $v['p_status'] !== 'active' || $v['p_deleted'] !== null) {
            return $this->res(false, 'Sản phẩm này hiện không còn bán.');
        }
        $stock = (int) $v['stock_qty'];
        if ($stock < 1) { return $this->res(false, 'Phiên bản này đã hết hàng.'); }

        $cart = $this->current(true);
        $have = $this->repo->quantityOf((int) $cart['id'], $variantId);
        $want = $have + $qty;
        $cap = min($stock, self::maxLineQty());
        if ($want > $cap) {
            $left = $cap - $have;
            if ($left <= 0) {
                return $this->res(false, $stock <= $have ? 'Bạn đã có tối đa số lượng còn trong kho (' . $stock . ') trong giỏ hàng.'
                                                          : 'Mỗi phiên bản chỉ mua tối đa ' . self::maxLineQty() . ' sản phẩm trong một đơn.');
            }
            return $this->res(false, 'Chỉ còn thêm được ' . $left . ' sản phẩm nữa (kho còn ' . $stock . ', trong giỏ đã có ' . $have . ').');
        }
        $this->repo->setQuantityForVariant((int) $cart['id'], $variantId, $want);
        return $this->res(true, 'Đã thêm ' . $v['name'] . ' vào giỏ hàng.');
    }

    /** Đổi số lượng một dòng. Số lượng < 1 thì xóa dòng. */
    public function update(int $itemId, int $qty): array
    {
        $cart = $this->current(false);
        $item = $cart ? $this->repo->item((int) $cart['id'], $itemId) : null;
        if (!$item) { return $this->res(false, 'Không tìm thấy sản phẩm trong giỏ hàng.'); }
        if ($qty < 1) { return $this->remove($itemId); }
        $v = $this->repo->variant((int) $item['variant_id']);
        $stock = $v ? (int) $v['stock_qty'] : 0;
        $cap = min($stock, self::maxLineQty());
        if ($cap < 1) { return $this->res(false, 'Phiên bản này đã hết hàng. Vui lòng xóa khỏi giỏ.'); }
        if ($qty > $cap) {
            $this->repo->setQuantity($itemId, $cap);
            return $this->res(false, $stock < self::maxLineQty() ? 'Chỉ còn ' . $stock . ' sản phẩm trong kho, đã điều chỉnh số lượng.' : 'Tối đa ' . self::maxLineQty() . ' sản phẩm mỗi phiên bản, đã điều chỉnh số lượng.');
        }
        $this->repo->setQuantity($itemId, $qty);
        return $this->res(true, 'Đã cập nhật số lượng.');
    }

    public function remove(int $itemId): array
    {
        $cart = $this->current(false);
        if (!$cart || $this->repo->remove((int) $cart['id'], $itemId) === 0) { return $this->res(false, 'Không tìm thấy sản phẩm trong giỏ hàng.'); }
        return $this->res(true, 'Đã xóa sản phẩm khỏi giỏ hàng.');
    }

    /** @return array{ok:bool, message:string} */
    public function applyCoupon(string $code): array
    {
        $cart = $this->current(false);
        $sum = $this->summary();
        if (!$cart || !$sum['lines']) { return ['ok' => false, 'message' => 'Giỏ hàng đang trống, hãy thêm sản phẩm trước khi dùng mã.']; }
        $r = (new CouponService())->evaluate($code, $sum['subtotal'], auth()->id());
        if ($r['ok']) { $this->repo->setCoupon((int) $cart['id'], (string) $r['coupon']['code']); }
        return ['ok' => $r['ok'], 'message' => $r['message']];
    }

    public function removeCoupon(): void
    {
        $cart = $this->current(false);
        if ($cart) { $this->repo->setCoupon((int) $cart['id'], null); }
    }

    // ------------------------------------------------------------ tính tiền
    /** Đơn giá đang bán của một dòng: [giá bán, giá gốc nếu đang giảm|null]. Cùng quy tắc với trang chi tiết sản phẩm. */
    public static function unitPrice(array $row): array
    {
        $base = $row['v_price'] !== null ? (float) $row['v_price'] : (float) $row['base_price'];
        $sale = $row['v_sale'] !== null ? (float) $row['v_sale'] : ($row['v_price'] === null && $row['p_sale'] !== null ? (float) $row['p_sale'] : null);
        return ($sale !== null && $sale > 0 && $sale < $base) ? [$sale, $base] : [$base, null];
    }

    /**
     * Toàn bộ trạng thái giỏ để hiển thị/đặt hàng.
     * $repair = true (trang giỏ hàng): dòng vượt tồn kho được tự hạ về số còn lại; dòng hết hàng/ngừng bán chỉ bị đánh dấu.
     * Có dòng lỗi hoặc mã giảm giá không còn hợp lệ => blocking = true, không cho sang bước thanh toán.
     */
    public function summary(bool $repair = false): array
    {
        $cart = $this->current(false);
        $out = ['cart' => $cart, 'lines' => [], 'subtotal' => 0.0, 'count' => 0, 'blocking' => false, 'adjusted' => false,
                'coupon' => null, 'discount' => 0.0];
        if (!$cart) { return $out; }

        foreach ($this->repo->lines((int) $cart['id']) as $l) {
            $qty = (int) $l['quantity'];
            $stock = max(0, (int) $l['stock_qty']);
            $problem = null;
            if (!(int) $l['v_active'] || $l['p_status'] !== 'active' || $l['p_deleted'] !== null) { $problem = 'unavailable'; }
            elseif ($stock < 1) { $problem = 'out'; }
            elseif ($qty > $stock) {
                if ($repair) { $this->repo->setQuantity((int) $l['item_id'], $stock); $qty = $stock; $out['adjusted'] = true; }
                else { $problem = 'short'; }
            }
            [$unit, $old] = self::unitPrice($l);
            $line = $problem === null ? $unit * $qty : 0.0;
            $out['lines'][] = [
                'item_id' => (int) $l['item_id'], 'variant_id' => (int) $l['variant_id'], 'product_id' => (int) $l['product_id'],
                'name' => $l['name'], 'slug' => $l['slug'], 'sku' => $l['sku'], 'size' => $l['size_name'], 'color' => $l['color_name'],
                'image' => upload_url($l['image']), 'unit' => $unit, 'old' => $old, 'qty' => $qty, 'line' => $line,
                'stock' => $stock, 'max' => min($stock, self::maxLineQty()), 'problem' => $problem,
                'low' => $problem === null && $stock <= (int) $l['low_stock_threshold'],
            ];
            if ($problem === null) { $out['subtotal'] += $line; $out['count'] += $qty; } else { $out['blocking'] = true; }
        }

        if (!empty($cart['coupon_code']) && $out['lines']) {
            $r = (new CouponService())->evaluate((string) $cart['coupon_code'], $out['subtotal'], auth()->id());
            $out['coupon'] = ['code' => (string) $cart['coupon_code'], 'ok' => $r['ok'], 'message' => $r['message'],
                              'description' => $r['coupon']['description'] ?? null];
            $out['discount'] = $r['ok'] ? $r['discount'] : 0.0;
            if (!$r['ok']) { $out['blocking'] = true; }
        }
        return $out;
    }

    private function res(bool $ok, string $message): array { return ['ok' => $ok, 'message' => $message, 'count' => $this->count()]; }
}
