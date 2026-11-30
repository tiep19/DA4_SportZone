<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\CatalogAdminService;
use App\Services\CatalogException;
use App\Services\ImageUploader;

/** Bước 4: danh mục, thương hiệu, môn thể thao, màu, size. Quyền catalog.manage được kiểm tra ở route. */
final class CatalogController
{
    private CatalogAdminService $svc;
    public function __construct() { $this->svc = new CatalogAdminService(); }

    private function type(string $type): array
    {
        if (!CatalogAdminService::has($type)) { throw new HttpException(404, 'Không tìm thấy trang'); }
        return CatalogAdminService::cfg($type);
    }

    private static function id(string $id): int { return (int) $id; }

    private function tabs(): array
    {
        $out = [];
        foreach (CatalogAdminService::TYPES as $k => $c) { $out[$k] = ['label' => $c['label'], 'count' => (int) \App\Core\Database::value('SELECT COUNT(*) FROM `' . $c['table'] . '`')]; }
        return $out;
    }

    public function index(Request $r, string $type = 'categories'): string
    {
        $cfg = $this->type($type);
        return view('admin/catalog/index', ['title' => 'Danh mục & phân loại', 'type' => $type, 'cfg' => $cfg, 'rows' => $this->svc->all($type), 'tabs' => $this->tabs()], 'layouts/admin');
    }

    public function create(Request $r, string $type): string
    {
        $cfg = $this->type($type);
        return view('admin/catalog/form', ['title' => 'Thêm ' . $cfg['one'], 'type' => $type, 'cfg' => $cfg, 'row' => null, 'parents' => $type === 'categories' ? $this->svc->parentOptions() : []], 'layouts/admin');
    }

    public function edit(Request $r, string $type, string $id): string
    {
        $cfg = $this->type($type);
        $row = $this->svc->find($type, self::id($id)) ?? throw new HttpException(404, 'Không tìm thấy ' . $cfg['one']);
        return view('admin/catalog/form', ['title' => 'Sửa ' . $cfg['one'], 'type' => $type, 'cfg' => $cfg, 'row' => $row,
            'parents' => $type === 'categories' ? $this->svc->parentOptions((int) $row['id']) : [], 'usage' => $this->svc->usage($type, (int) $row['id'])], 'layouts/admin');
    }

    private function save(Request $r, string $type, ?int $id): Response
    {
        $cfg = $this->type($type);
        $back = '/admin/catalog/' . $type . ($id === null ? '/create' : '/' . $id . '/edit');
        [$d, $errors] = $this->svc->validate($type, $id, $r->body());
        if ($errors) { Session::flashInput($r->body(), $errors); toast('danger', 'Vui lòng kiểm tra lại các trường báo lỗi.'); return redirect($back); }
        try {
            $file = ImageUploader::files($r->file('image_file'))[0] ?? null;
            $this->svc->save($type, $id, $d, $file, (int) auth()->id());
        } catch (CatalogException $e) {
            Session::flashInput($r->body(), []); toast('danger', $e->getMessage()); return redirect($back);
        }
        toast('success', ($id === null ? 'Đã thêm ' : 'Đã cập nhật ') . $cfg['one'] . ' "' . ($d['name'] ?? $d['code'] ?? '') . '".');
        return redirect('/admin/catalog/' . $type);
    }

    public function store(Request $r, string $type): Response { $this->type($type); return $this->save($r, $type, null); }
    public function update(Request $r, string $type, string $id): Response
    {
        $this->type($type);
        if (!$this->svc->find($type, self::id($id))) { throw new HttpException(404, 'Không tìm thấy bản ghi'); }
        return $this->save($r, $type, self::id($id));
    }

    public function toggle(Request $r, string $type, string $id): Response
    {
        $cfg = $this->type($type);
        try {
            $on = $this->svc->toggle($type, self::id($id), (int) auth()->id());
            toast('success', ($on ? 'Đã hiện ' : 'Đã ẩn ') . $cfg['one'] . '.');
        } catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/catalog/' . $type);
    }

    public function destroy(Request $r, string $type, string $id): Response
    {
        $cfg = $this->type($type);
        try {
            $name = $this->svc->delete($type, self::id($id), (int) auth()->id());
            toast('success', 'Đã xóa ' . $cfg['one'] . ' "' . $name . '".');
        } catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/catalog/' . $type);
    }
}
