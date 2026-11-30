<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\BannerAdminService;
use App\Services\CatalogException;
use App\Services\ImageUploader;

/** Banner trang chủ. Quyền settings.manage kiểm tra ở route. */
final class BannerController
{
    private BannerAdminService $svc;
    public function __construct() { $this->svc = new BannerAdminService(); }
    private static function by(): int { return (int) auth()->id(); }

    public function index(Request $r): string
    {
        return view('admin/banners/index', ['title' => 'Banner trang chủ', 'rows' => $this->svc->all(), 'max' => BannerAdminService::MAX], 'layouts/admin');
    }

    public function create(Request $r): string
    {
        return view('admin/banners/form', ['title' => 'Thêm banner', 'row' => null], 'layouts/admin');
    }

    public function edit(Request $r, string $id): string
    {
        $row = $this->svc->find((int) $id) ?? throw new HttpException(404, 'Không tìm thấy banner');
        return view('admin/banners/form', ['title' => 'Sửa banner', 'row' => $row], 'layouts/admin');
    }

    private function save(Request $r, ?int $id): Response
    {
        $back = $id === null ? '/admin/banners/create' : '/admin/banners/' . $id . '/edit';
        [$d, $errors] = $this->svc->validate($r->body());
        if ($errors) { Session::flashInput($r->body(), $errors); toast('danger', 'Vui lòng kiểm tra lại các trường báo lỗi.'); return redirect($back); }
        try { $this->svc->save($id, $d, ImageUploader::files($r->file('image_file'))[0] ?? null, self::by()); }
        catch (CatalogException $e) { Session::flashInput($r->body(), []); toast('danger', $e->getMessage()); return redirect($back); }
        toast('success', $id === null ? 'Đã thêm banner.' : 'Đã lưu banner.');
        return redirect('/admin/banners');
    }

    public function store(Request $r): Response { return $this->save($r, null); }
    public function update(Request $r, string $id): Response
    {
        if (!$this->svc->find((int) $id)) { throw new HttpException(404, 'Không tìm thấy banner'); }
        return $this->save($r, (int) $id);
    }

    public function toggle(Request $r, string $id): Response
    {
        try { toast('success', $this->svc->toggle((int) $id, self::by()) ? 'Đã bật banner.' : 'Đã tắt banner (không còn hiện ở trang chủ).'); } catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/banners');
    }

    public function move(Request $r, string $id): Response
    {
        try { $this->svc->move((int) $id, is_string($d = $r->post('dir')) ? $d : ''); } catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/banners');
    }

    public function destroy(Request $r, string $id): Response
    {
        try { toast('success', 'Đã xóa banner "' . $this->svc->delete((int) $id, self::by()) . '".'); } catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/banners');
    }
}
