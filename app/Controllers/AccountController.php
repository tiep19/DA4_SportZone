<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Repositories\UserRepository;
use App\Services\ActivityLogger;

final class AccountController
{
    private UserRepository $users;
    public function __construct() { $this->users = new UserRepository(); }

    public function profile(Request $r): string
    {
        return view('account/profile', ['title' => 'Tài khoản của tôi', 'u' => $this->users->findById((int) auth()->id())]);
    }

    public function updateProfile(Request $r): Response
    {
        $v = Validator::make($r->body(), [
            'full_name' => 'required|min:2|max:120', 'phone' => 'nullable|phone',
            'gender' => 'nullable|in:male,female,other', 'birthday' => 'nullable|date',
        ], ['full_name' => 'Họ tên', 'phone' => 'Số điện thoại', 'gender' => 'Giới tính', 'birthday' => 'Ngày sinh']);
        if ($v->fails()) { Session::flashInput($r->body(), $v->errors()); return redirect('/account'); }
        $d = $v->validated();
        if (!empty($d['birthday']) && strtotime($d['birthday']) > time()) {
            Session::flashInput($r->body(), ['birthday' => ['Ngày sinh không hợp lệ.']]); return redirect('/account');
        }
        $this->users->updateProfile((int) auth()->id(), $d);
        ActivityLogger::log('account.profile_updated', 'user', auth()->id(), 'Cập nhật hồ sơ');
        toast('success', 'Đã cập nhật thông tin cá nhân.');
        return redirect('/account');
    }

    public function changePassword(Request $r): Response
    {
        $v = Validator::make($r->body(), ['current_password' => 'required', 'password' => 'required|password|confirmed'],
            ['current_password' => 'Mật khẩu hiện tại', 'password' => 'Mật khẩu mới']);
        $user = $this->users->findById((int) auth()->id());
        $errors = $v->errors();
        if (!$v->fails() && !password_verify((string) $r->post('current_password'), $user['password_hash'])) {
            $errors['current_password'] = ['Mật khẩu hiện tại không đúng.'];
        }
        if ($errors) { Session::flashInput([], $errors); return redirect('/account#doi-mat-khau'); }
        $this->users->updatePassword((int) $user['id'], (string) $r->post('password'));
        Session::regenerate();
        ActivityLogger::log('account.password_changed', 'user', (int) $user['id'], 'Đổi mật khẩu');
        toast('success', 'Đã đổi mật khẩu.');
        return redirect('/account');
    }
}
