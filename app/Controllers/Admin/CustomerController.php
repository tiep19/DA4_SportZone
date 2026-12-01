<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\AdminException;
use App\Services\AdminUserService;

/** Khách hàng: xem và khóa/mở khóa. Quyền: customers.view, customers.manage. */
final class CustomerController
{
    public function index(Request $r): string
    {
        $q = is_string($v = $r->query('q', '')) ? trim($v) : '';
        $page = filter_var($r->query('page', 1), FILTER_VALIDATE_INT) ?: 1;
        return view('admin/customers/index', ['title' => 'Khách hàng', 'q' => $q, 'res' => (new AdminUserService())->customers($q, $page)], 'layouts/admin');
    }

    public function show(Request $r, string $id): string
    {
        $c = (new AdminUserService())->customer((int) $id) ?? throw new HttpException(404, 'Không tìm thấy khách hàng');
        return view('admin/customers/show', ['title' => $c['full_name'], 'c' => $c], 'layouts/admin');
    }

    public function status(Request $r, string $id): Response
    {
        $action = is_string($v = $r->post('action')) ? $v : '';
        try {
            (new AdminUserService())->setCustomerStatus((int) $id, $action, (int) auth()->id());
            toast('success', $action === 'lock' ? 'Đã khóa tài khoản.' : 'Đã mở khóa tài khoản.');
        } catch (AdminException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/admin/customers/' . (int) $id);
    }
}
