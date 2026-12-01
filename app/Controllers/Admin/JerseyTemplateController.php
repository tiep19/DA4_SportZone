<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\AdminException;
use App\Services\CatalogException;
use App\Services\JerseyTemplateAdminService;

/** Mẫu áo in: ảnh áo trắng, giá, mô tả. Quyền: printing.manage. */
final class JerseyTemplateController
{
    private JerseyTemplateAdminService $svc;

    public function __construct() { $this->svc = new JerseyTemplateAdminService(); }

    public function index(Request $r): string
    {
        return view('admin/templates/index', ['title' => 'Mẫu áo in', 'items' => $this->svc->all()], 'layouts/admin');
    }

    public function edit(Request $r, string $id): string
    {
        $t = $this->svc->find((int) $id) ?? throw new HttpException(404, 'Không tìm thấy mẫu áo');
        return view('admin/templates/form', ['title' => 'Sửa mẫu ' . $t['name'], 't' => $t], 'layouts/admin');
    }

    public function update(Request $r, string $id): Response
    {
        $in = [
            'base_price' => is_string($v = $r->post('base_price')) ? $v : '',
            'description' => is_string($v = $r->post('description')) ? $v : '',
            'is_active' => $r->post('is_active') ? '1' : '',
        ];
        try {
            $this->svc->save((int) $id, $in, $r->file('preview_image'), (int) auth()->id(), $r->file('back_image'));
            toast('success', 'Đã lưu mẫu áo.');
        } catch (AdminException | CatalogException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/admin/jersey-templates/' . (int) $id . '/edit');
    }
}
