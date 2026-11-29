<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\CartService;
use App\Services\ShippingService;

/** Bước 7: giỏ hàng. Dùng được cả khi chưa đăng nhập. Trình duyệt chỉ gửi mã biến thể + số lượng, mọi con số tiền đều tính ở server. */
final class CartController
{
    private CartService $cart;

    public function __construct()
    {
        if (!feature('cart')) { throw new HttpException(404, 'Không tìm thấy trang'); }
        $this->cart = new CartService();
    }

    public function index(Request $r): string
    {
        $sum = $this->cart->summary(true);   // true: tự hạ số lượng vượt tồn kho
        if ($sum['adjusted']) { toast('warning', 'Một số sản phẩm đã được điều chỉnh số lượng theo tồn kho hiện tại.'); }
        return view('cart/index', [
            'title' => 'Giỏ hàng', 's' => $sum, 'hint' => ShippingService::freeShipHint($sum['subtotal']),
        ]);
    }

    public function add(Request $r): Response
    {
        $res = $this->cart->add(self::int($r->post('variant_id')), self::int($r->post('quantity', 1)));
        if ($r->wantsJson()) {
            return json_response(['ok' => $res['ok'], 'message' => $res['message'], 'count' => $res['count'], 'cart_url' => url('/cart')], $res['ok'] ? 200 : 422);
        }
        toast($res['ok'] ? 'success' : 'danger', $res['message']);
        return $res['ok'] ? redirect('/cart') : back('/products');
    }

    public function update(Request $r): Response
    {
        $res = $this->cart->update(self::int($r->post('item_id')), self::int($r->post('quantity')));
        if (!$res['ok']) { toast('warning', $res['message']); }
        return redirect('/cart');
    }

    public function remove(Request $r): Response
    {
        $res = $this->cart->remove(self::int($r->post('item_id')));
        toast($res['ok'] ? 'success' : 'warning', $res['message']);
        return redirect('/cart');
    }

    public function applyCoupon(Request $r): Response
    {
        $code = is_string($r->post('coupon_code')) ? trim((string) $r->post('coupon_code')) : '';
        $res = $this->cart->applyCoupon(mb_substr($code, 0, 40));
        if ($res['ok']) { toast('success', $res['message']); return redirect('/cart'); }
        Session::flashInput(['coupon_code' => $code], ['coupon_code' => [$res['message']]]);
        return redirect('/cart#ma-giam-gia');
    }

    public function removeCoupon(Request $r): Response
    {
        $this->cart->removeCoupon();
        toast('success', 'Đã bỏ mã giảm giá.');
        return redirect('/cart');
    }

    /** Chỉ nhận số nguyên thật; mảng hoặc chuỗi lạ thành 0 (tránh (int)[1] === 1). */
    private static function int(mixed $v): int
    {
        return is_scalar($v) && filter_var($v, FILTER_VALIDATE_INT) !== false ? (int) $v : 0;
    }
}
