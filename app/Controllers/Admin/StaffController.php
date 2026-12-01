<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Services\AdminException;
use App\Services\AdminUserService;

/** Nhân viên và phân quyền. Quyền: staff.manage. */
final class StaffController
{
    public function index(Request $r): string
    {
        $svc = new AdminUserService();
        return view('admin/staff/index', ['title' => 'Nhân viên', 'staff' => $svc->staff(), 'roles' => $svc->staffRoles(), 'me' => (int) auth()->id()], 'layouts/admin');
    }

    public function add(Request $r): Response
    {
        $email = is_string($v = $r->post('email')) ? $v : '';
        $role = filter_var($r->post('role_id'), FILTER_VALIDATE_INT) ?: 0;
        try {
            (new AdminUserService())->addStaffByEmail($email, $role, (int) auth()->id());
            toast('success', 'Đã cấp quyền nhân viên.');
        } catch (AdminException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/admin/staff');
    }

    public function role(Request $r, string $id): Response
    {
        $role = filter_var($r->post('role_id'), FILTER_VALIDATE_INT) ?: 0;
        try {
            (new AdminUserService())->changeStaffRole((int) $id, $role, (int) auth()->id());
            toast('success', 'Đã đổi vai trò.');
        } catch (AdminException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/admin/staff');
    }

    public function remove(Request $r, string $id): Response
    {
        try {
            (new AdminUserService())->removeStaff((int) $id, (int) auth()->id());
            toast('success', 'Đã gỡ quyền nhân viên.');
        } catch (AdminException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/admin/staff');
    }
}
