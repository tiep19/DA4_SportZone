<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\AdminException;
use App\Services\CouponService;

/** Khuyến mãi. Quyền: coupons.manage. */
final class CouponController
{
    public function index(Request $r): string
    {
        $page = filter_var($r->query('page', 1), FILTER_VALIDATE_INT) ?: 1;
        return view('admin/coupons/index', ['title' => 'Khuyến mãi', 'res' => (new CouponService())->search($page)], 'layouts/admin');
    }

    public function create(Request $r): string
    {
        return view('admin/coupons/form', ['title' => 'Tạo mã khuyến mãi', 'c' => null], 'layouts/admin');
    }

    public function store(Request $r): Response
    {
        return $this->save($r, null);
    }

    public function edit(Request $r, string $id): string
    {
        $c = (new CouponService())->find((int) $id) ?? throw new HttpException(404, 'Không tìm thấy mã khuyến mãi');
        return view('admin/coupons/form', ['title' => 'Sửa mã ' . $c['code'], 'c' => $c], 'layouts/admin');
    }

    public function update(Request $r, string $id): Response
    {
        return $this->save($r, (int) $id);
    }

    public function toggle(Request $r, string $id): Response
    {
        try {
            (new CouponService())->toggle((int) $id, (int) auth()->id());
            toast('success', 'Đã cập nhật trạng thái mã.');
        } catch (AdminException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/admin/coupons');
    }

    private function save(Request $r, ?int $id): Response
    {
        $in = [];
        foreach (['code', 'description', 'discount_type', 'discount_value', 'max_discount', 'min_order_amount', 'usage_limit', 'per_user_limit', 'starts_at', 'ends_at'] as $k) {
            $v = $r->post($k);
            $in[$k] = is_string($v) ? $v : '';
        }
        $in['is_active'] = $r->post('is_active') ? '1' : '';
        try {
            $newId = (new CouponService())->save($id, $in, (int) auth()->id());
            toast('success', 'Đã lưu mã khuyến mãi.');
            return redirect('/admin/coupons/' . $newId . '/edit');
        } catch (AdminException $e) {
            toast('danger', $e->getMessage());
            return redirect($id ? '/admin/coupons/' . $id . '/edit' : '/admin/coupons/create');
        }
    }
}
