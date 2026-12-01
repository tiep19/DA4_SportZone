<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Services\CartService;
use App\Services\CheckoutException;
use App\Services\CheckoutService;
use App\Services\ShippingService;

/** Bước 7: thanh toán và đặt hàng COD. Khách vãng lai vẫn đặt được; mã giảm giá giới hạn theo tài khoản thì cần đăng nhập. */
final class CheckoutController
{
    private CartService $cart;

    public function __construct()
    {
        if (!feature('cart')) { throw new HttpException(404, 'Không tìm thấy trang'); }
        $this->cart = new CartService();
    }

    public function show(Request $r): string|Response
    {
        $s = $this->cart->summary(false);
        if (!$s['lines']) { toast('warning', 'Giỏ hàng của bạn đang trống.'); return redirect('/cart'); }
        if ($s['blocking']) { toast('warning', 'Vui lòng xử lý các sản phẩm/mã giảm giá có cảnh báo trong giỏ hàng trước khi thanh toán.'); return redirect('/cart'); }

        $token = bin2hex(random_bytes(16));          // dùng một lần: chống bấm "Đặt hàng" hai lần / F5 gửi lại
        Session::put('checkout_token', $token);

        $u = auth()->user();
        $addrSvc = new \App\Services\AddressService();
        $savedAddrs = $u ? $addrSvc->list((int) $u['id']) : [];
        $pick = filter_var($r->query('address'), FILTER_VALIDATE_INT) ?: 0;
        $addr = null;
        if ($u && $pick > 0) { $addr = $addrSvc->find((int) $u['id'], $pick); }
        if (!$addr) { $addr = $savedAddrs[0] ?? null; }   // mặc định (đứng đầu danh sách)
        $prefill = [
            'customer_name' => $addr['receiver_name'] ?? ($u['full_name'] ?? ''), 'customer_phone' => $addr['phone'] ?? ($u['phone'] ?? ''),
            'customer_email' => $u['email'] ?? '', 'province_id' => $addr['province_id'] ?? '', 'ward_name' => $addr['ward_text'] ?? '',
            'address_line' => $addr['address_line'] ?? '',
        ];
        return view('checkout/show', [
            'title' => 'Thanh toán', 's' => $s, 'token' => $token, 'prefill' => $prefill,
            'methods' => ShippingService::methods($s['subtotal']),
            'payments' => Database::select('SELECT id, code, name, description FROM payment_methods WHERE is_active = 1 ORDER BY sort_order, id'),
            'provinces' => Database::select('SELECT id, name FROM provinces ORDER BY name'),
            'savedAddrs' => $savedAddrs, 'currentAddrId' => (int) ($addr['id'] ?? 0),
        ]);
    }

    public function place(Request $r): Response
    {
        $given = $r->post('checkout_token');
        $known = Session::pull('checkout_token');
        if (!is_string($given) || !is_string($known) || !hash_equals($known, $given)) {
            $last = Session::get('last_order');
            if (is_array($last) && time() - (int) ($last['at'] ?? 0) < 180) { return redirect('/checkout/success/' . $last['code']); }   // gửi lặp: đơn đã tạo rồi
            toast('warning', 'Phiên đặt hàng đã hết hạn. Vui lòng kiểm tra lại thông tin rồi đặt hàng.');
            return redirect('/checkout');
        }

        $s = $this->cart->summary(false);
        if (!$s['lines']) { toast('warning', 'Giỏ hàng của bạn đang trống.'); return redirect('/cart'); }
        if ($s['blocking']) { toast('warning', 'Giỏ hàng có sản phẩm hoặc mã giảm giá cần xử lý.'); return redirect('/cart'); }

        $body = $r->body();
        $method = ShippingService::find((int) (is_scalar($body['shipping_method_id'] ?? null) ? $body['shipping_method_id'] : 0), $s['subtotal']);
        $pickup = $method !== null && $method['code'] === 'pickup';
        $rules = [
            'customer_name' => 'required|min:2|max:120', 'customer_phone' => 'required|phone', 'customer_email' => 'nullable|email|max:150',
            'shipping_method_id' => 'required|integer', 'payment_method_id' => 'required|integer', 'note' => 'nullable|max:500',
        ];
        if (!$pickup) {
            $rules += ['province_id' => 'required|integer|exists:provinces,id', 'ward_name' => 'required|max:120', 'address_line' => 'required|min:5|max:255'];
        }
        $v = Validator::make($body, $rules, [
            'customer_name' => 'Họ tên', 'customer_phone' => 'Số điện thoại', 'customer_email' => 'Email', 'shipping_method_id' => 'Phương thức giao hàng',
            'payment_method_id' => 'Phương thức thanh toán', 'note' => 'Ghi chú', 'province_id' => 'Tỉnh/thành phố', 'ward_name' => 'Phường/xã',
            'address_line' => 'Địa chỉ',
        ]);
        $errors = $v->errors();
        if ($method === null && !isset($errors['shipping_method_id'])) { $errors['shipping_method_id'] = ['Vui lòng chọn phương thức giao hàng hợp lệ.']; }
        if ($errors) { Session::flashInput($body, $errors); return redirect('/checkout'); }

        $d = $v->validated();
        $input = [
            'customer_name' => $d['customer_name'], 'customer_phone' => preg_replace('/[\s.\-]/', '', (string) $d['customer_phone']),
            'customer_email' => $d['customer_email'] ?? null, 'shipping_method_id' => (int) $d['shipping_method_id'], 'payment_method_id' => (int) $d['payment_method_id'],
            'province_id' => $pickup ? null : (int) $d['province_id'], 'ward_name' => $pickup ? null : $d['ward_name'],
            'address_line' => $pickup ? null : $d['address_line'], 'note' => $d['note'] ?? null,
        ];

        try {
            $res = (new CheckoutService())->place((int) $s['cart']['id'], auth()->id(), $input);
        } catch (CheckoutException $e) {
            toast('danger', $e->getMessage());
            if ($e->redirect === '/checkout') { Session::flashInput($body, []); }
            return redirect($e->redirect);
        }

        $placed = (array) Session::get('placed_orders', []);
        $placed[] = $res['order_code'];
        Session::put('placed_orders', array_slice($placed, -20));
        Session::put('last_order', ['code' => $res['order_code'], 'at' => time()]);
        toast('success', 'Đặt hàng thành công! Mã đơn của bạn là ' . $res['order_code'] . '.');
        return redirect('/checkout/success/' . $res['order_code']);
    }

    /** Trang cảm ơn: chỉ chủ đơn (đã đặt trong phiên này hoặc đúng tài khoản) mới xem được. */
    public function success(Request $r, string $code): string
    {
        $o = Database::first(
            'SELECT o.*, sm.name AS ship_name, pm.name AS pay_name, pm.code AS pay_code FROM orders o
             LEFT JOIN shipping_methods sm ON sm.id = o.shipping_method_id LEFT JOIN payment_methods pm ON pm.id = o.payment_method_id
             WHERE o.order_code = ?', [$code]);
        $mine = in_array($code, (array) Session::get('placed_orders', []), true) || ($o && auth()->id() !== null && (int) $o['user_id'] === auth()->id());
        if (!$o || !$mine) { throw new HttpException(404, 'Không tìm thấy đơn hàng'); }
        return view('checkout/success', [
            'title' => 'Đặt hàng thành công', 'o' => $o,
            'items' => Database::select('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$o['id']]),
        ]);
    }

    /** Gợi ý phường/xã theo tỉnh (bảng wards có thể còn trống => form vẫn cho nhập tay). */
    public function wards(Request $r): array
    {
        $pid = filter_var($r->query('province_id', 0), FILTER_VALIDATE_INT) ?: 0;
        $rows = $pid > 0 ? Database::select('SELECT name FROM wards WHERE province_id = ? ORDER BY name LIMIT 800', [$pid]) : [];
        return ['ok' => true, 'items' => array_column($rows, 'name')];
    }
}
