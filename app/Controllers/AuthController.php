<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Repositories\UserRepository;
use App\Services\AuthService;

final class AuthController
{
    private AuthService $auth;
    public function __construct() { $this->auth = new AuthService(); }

    public function showLogin(Request $r): string { return view('auth/login', ['title' => 'Đăng nhập']); }

    public function login(Request $r): Response
    {
        $v = Validator::make($r->body(), ['email' => 'required|email|max:150', 'password' => 'required'], ['email' => 'Email', 'password' => 'Mật khẩu']);
        if ($v->fails()) { Session::flashInput($r->body(), $v->errors()); return redirect('/login'); }
        $res = $this->auth->attempt((string) $r->post('email'), (string) $r->post('password'), $r->ip());
        if (!$res['ok']) {
            Session::flashInput(['email' => $r->post('email')], ['form' => $res['message']]);
            return redirect('/login');
        }
        toast('success', 'Chào mừng ' . $res['user']['full_name'] . '!');
        return redirect($this->afterLoginTarget((bool) $res['user']['is_staff']));
    }

    /** Chỉ chấp nhận đường dẫn nội bộ để tránh open-redirect. */
    private function afterLoginTarget(bool $isStaff): string
    {
        $intended = (string) Session::pull('intended', '');
        if ($intended !== '' && $intended[0] === '/' && !str_starts_with($intended, '//') && !str_contains($intended, '\\')) {
            if (!str_starts_with($intended, '/admin') || $isStaff) { return $intended; }
        }
        return $isStaff ? '/admin' : '/';
    }

    public function showRegister(Request $r): string { return view('auth/register', ['title' => 'Tạo tài khoản']); }

    public function register(Request $r): Response
    {
        $v = Validator::make($r->body(), [
            'full_name' => 'required|min:2|max:120', 'email' => 'required|email|max:150|unique:users,email',
            'phone' => 'nullable|phone', 'password' => 'required|password|confirmed',
        ], ['full_name' => 'Họ tên', 'email' => 'Email', 'phone' => 'Số điện thoại', 'password' => 'Mật khẩu']);
        if ($v->fails()) { Session::flashInput($r->body(), $v->errors()); return redirect('/register'); }
        $d = $v->validated();
        $this->auth->register($d + ['password' => (string) $r->post('password')]);
        toast('success', 'Tạo tài khoản thành công. Chào mừng bạn đến với SPORTZONE!');
        return redirect('/');
    }

    public function logout(Request $r): Response
    {
        $this->auth->logout();
        \App\Core\Session::start();      // phiên mới để hiển thị toast
        toast('info', 'Bạn đã đăng xuất.');
        return redirect('/');
    }

    public function showForgot(Request $r): string { return view('auth/forgot', ['title' => 'Quên mật khẩu']); }

    public function forgot(Request $r): Response
    {
        $v = Validator::make($r->body(), ['email' => 'required|email'], ['email' => 'Email']);
        if ($v->fails()) { Session::flashInput($r->body(), $v->errors()); return redirect('/forgot-password'); }
        $ok = $this->auth->sendResetLink((string) $r->post('email'), $r->ip());
        if (!$ok) { toast('warning', 'Bạn thao tác quá nhanh. Vui lòng thử lại sau ít phút.'); return redirect('/forgot-password'); }
        toast('success', 'Nếu email tồn tại, chúng tôi đã gửi hướng dẫn đặt lại mật khẩu.'
            . (config('app.env') === 'local' ? ' (Môi trường local: xem email trong thư mục storage/mail)' : ''));
        return redirect('/login');
    }

    public function showReset(Request $r, string $token): string|Response
    {
        if (!$this->auth->findValidReset($token)) {
            toast('danger', 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.');
            return redirect('/forgot-password');
        }
        return view('auth/reset', ['title' => 'Đặt lại mật khẩu', 'token' => $token]);
    }

    public function reset(Request $r, string $token): Response
    {
        $v = Validator::make($r->body(), ['password' => 'required|password|confirmed'], ['password' => 'Mật khẩu mới']);
        if ($v->fails()) { Session::flashInput([], $v->errors()); return redirect('/reset-password/' . $token); }
        if (!$this->auth->resetPassword($token, (string) $r->post('password'))) {
            toast('danger', 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.');
            return redirect('/forgot-password');
        }
        toast('success', 'Đã đặt lại mật khẩu. Bạn có thể đăng nhập.');
        return redirect('/login');
    }
}
