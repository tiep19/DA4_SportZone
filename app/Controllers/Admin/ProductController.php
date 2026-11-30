<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\ProductAdminRepository;
use App\Services\CatalogException;
use App\Services\ImageUploader;
use App\Services\ProductAdminService;

/**
 * Bước 4: quản lý sản phẩm, biến thể, ảnh, thông số.
 * Quyền kiểm tra ở route: xem = products.view; sửa sản phẩm/ảnh/thông số = products.manage; biến thể = variants.manage.
 */
final class ProductController
{
    private ProductAdminRepository $repo;
    private ProductAdminService $svc;
    public function __construct() { $this->repo = new ProductAdminRepository(); $this->svc = new ProductAdminService(); }

    private static function str(Request $r, string $k): string { return is_string($v = $r->post($k)) ? $v : ''; }
    private static function by(): int { return (int) auth()->id(); }
    private static function to(int $id, string $tab = 'info'): Response { return redirect('/admin/products/' . $id . '?tab=' . $tab); }

    private function load(int $id): array
    {
        return $this->repo->find($id) ?? throw new HttpException(404, 'Không tìm thấy sản phẩm');
    }

    // ---------------------------------------------------------------- danh sách

    public function index(Request $r): string
    {
        $s = static fn(string $k, int $max = 80): string => is_string($v = $r->query($k, '')) ? mb_substr(trim($v), 0, $max) : '';
        $n = static fn(string $k): int => is_scalar($v = $r->query($k)) && filter_var($v, FILTER_VALIDATE_INT) !== false && (int) $v > 0 ? (int) $v : 0;
        $status = $s('status', 10); $stock = $s('stock', 5); $sort = $s('sort', 12);
        $f = ['q' => $s('q'), 'status' => in_array($status, ['active', 'draft', 'hidden', 'trash'], true) ? $status : '', 'category' => $n('category'), 'brand' => $n('brand'), 'sport' => $n('sport'),
              'stock' => in_array($stock, ['out', 'low'], true) ? $stock : '', 'sort' => isset(ProductAdminRepository::SORTS[$sort]) ? $sort : 'newest'];
        $res = $this->repo->search($f, filter_var($r->query('page', 1), FILTER_VALIDATE_INT) ?: 1);
        return view('admin/products/index', ['title' => 'Sản phẩm', 'f' => $f, 'res' => $res, 'counts' => $this->repo->statusCounts(), 'opts' => $this->repo->options(),
            'canManage' => can('products.manage')], 'layouts/admin');
    }

    // ---------------------------------------------------------------- thông tin

    public function create(Request $r): string
    {
        return view('admin/products/create', ['title' => 'Thêm sản phẩm', 'opts' => $this->repo->options(), 'nextCode' => $this->repo->nextCode()], 'layouts/admin');
    }

    public function store(Request $r): Response
    {
        [$d, $errors] = $this->svc->validateInfo($r->body(), null);
        unset($errors['status']);      // sản phẩm mới luôn là Nháp
        if ($errors) { Session::flashInput($r->body(), $errors); toast('danger', 'Vui lòng kiểm tra lại các trường báo lỗi.'); return redirect('/admin/products/create'); }
        $id = $this->svc->create($d, self::by());
        toast('success', 'Đã tạo sản phẩm ở trạng thái Nháp. Hãy thêm biến thể (size, màu, tồn kho) và ảnh rồi đăng bán.');
        return self::to($id, 'variants');
    }

    public function show(Request $r, string $id): string
    {
        $p = $this->load((int) $id);
        $tab = is_string($t = $r->query('tab', 'info')) && in_array($t, ['info', 'variants', 'images', 'specs'], true) ? $t : 'info';
        $variants = $this->repo->variants((int) $p['id']); $images = $this->repo->images((int) $p['id']); $specs = $this->repo->specs((int) $p['id']);
        return view('admin/products/edit', [
            'title' => $p['code'] . ' – ' . $p['name'], 'p' => $p, 'tab' => $tab, 'variants' => $variants, 'images' => $images, 'specs' => $specs, 'opts' => $this->repo->options(),
            'trashed' => $p['deleted_at'] !== null,
            'canEdit' => can('products.manage') && $p['deleted_at'] === null, 'canVariants' => can('variants.manage') && $p['deleted_at'] === null,
            'canInventory' => can('inventory.view'),
        ], 'layouts/admin');
    }

    public function update(Request $r, string $id): Response
    {
        $pid = (int) $id; $this->load($pid);
        [$d, $errors] = $this->svc->validateInfo($r->body(), $pid);
        if ($errors) { Session::flashInput($r->body(), $errors); toast('danger', 'Vui lòng kiểm tra lại các trường báo lỗi.'); return self::to($pid, 'info'); }
        try { $this->svc->update($pid, $d, self::by()); }
        catch (CatalogException $e) { Session::flashInput($r->body(), ['status' => [$e->getMessage()]]); toast('danger', $e->getMessage()); return self::to($pid, 'info'); }
        toast('success', 'Đã lưu thông tin sản phẩm.');
        return self::to($pid, 'info');
    }

    public function status(Request $r, string $id): Response
    {
        try { $this->svc->setStatus((int) $id, self::str($r, 'status'), self::by()); toast('success', 'Đã đổi trạng thái sản phẩm.'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::str($r, 'back') === 'list' ? back('/admin/products') : self::to((int) $id, 'info');
    }

    public function feature(Request $r, string $id): Response
    {
        try { toast('success', $this->svc->toggleFeatured((int) $id, self::by()) ? 'Đã đặt sản phẩm nổi bật (hiện ở trang chủ).' : 'Đã bỏ nổi bật.'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return back('/admin/products');
    }

    public function destroy(Request $r, string $id): Response
    {
        try { $this->svc->softDelete((int) $id, self::by()); toast('success', 'Đã chuyển sản phẩm vào thùng rác. Bạn có thể khôi phục ở tab "Thùng rác".'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/products');
    }

    public function restore(Request $r, string $id): Response
    {
        try { $this->svc->restore((int) $id, self::by()); toast('success', 'Đã khôi phục sản phẩm (trạng thái Nháp).'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); return redirect('/admin/products?status=trash'); }
        return self::to((int) $id, 'info');
    }

    // ---------------------------------------------------------------- biến thể (variants.manage)

    public function variantsStore(Request $r, string $id): Response
    {
        try {
            $res = $this->svc->addVariants((int) $id, $r->post('size_ids'), $r->post('color_ids'), $r->post('price'), $r->post('sale_price'), $r->post('stock'), $r->post('threshold'), self::by());
            toast('success', 'Đã tạo ' . $res['created'] . ' biến thể' . ($res['skipped'] ? ' (bỏ qua ' . $res['skipped'] . ' tổ hợp đã có)' : '') . '.');
        } catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::to((int) $id, 'variants');
    }

    public function variantUpdate(Request $r, string $id, string $vid): Response
    {
        try { $this->svc->updateVariant((int) $id, (int) $vid, $r->body(), self::by()); toast('success', 'Đã lưu biến thể.'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::to((int) $id, 'variants');
    }

    public function variantToggle(Request $r, string $id, string $vid): Response
    {
        try { toast('success', $this->svc->toggleVariant((int) $id, (int) $vid, self::by()) ? 'Đã bật biến thể.' : 'Đã tắt biến thể (khách không còn chọn được).'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::to((int) $id, 'variants');
    }

    public function variantDelete(Request $r, string $id, string $vid): Response
    {
        try { toast('success', 'Đã xóa biến thể ' . $this->svc->deleteVariant((int) $id, (int) $vid, self::by()) . '.'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::to((int) $id, 'variants');
    }

    // ---------------------------------------------------------------- ảnh (products.manage)

    public function imagesStore(Request $r, string $id): Response
    {
        try {
            $res = $this->svc->addImages((int) $id, ImageUploader::files($r->file('images')), $r->post('color_id'), $r->post('alt'), self::by());
            if ($res['added'] > 0) { toast('success', 'Đã tải lên ' . $res['added'] . ' ảnh.'); }
            foreach (array_slice($res['errors'], 0, 4) as $msg) { toast('danger', $msg); }
        } catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::to((int) $id, 'images');
    }

    public function imageUpdate(Request $r, string $id, string $iid): Response
    {
        try { $this->svc->updateImage((int) $id, (int) $iid, $r->post('alt'), $r->post('color_id'), self::by()); toast('success', 'Đã lưu thông tin ảnh.'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::to((int) $id, 'images');
    }

    public function imagePrimary(Request $r, string $id, string $iid): Response
    {
        try { $this->svc->setPrimary((int) $id, (int) $iid, self::by()); toast('success', 'Đã đặt làm ảnh chính (hiện ở thẻ sản phẩm).'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::to((int) $id, 'images');
    }

    public function imageMove(Request $r, string $id, string $iid): Response
    {
        try { $this->svc->moveImage((int) $id, (int) $iid, self::str($r, 'dir'), self::by()); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::to((int) $id, 'images');
    }

    public function imageDelete(Request $r, string $id, string $iid): Response
    {
        try { $this->svc->deleteImage((int) $id, (int) $iid, self::by()); toast('success', 'Đã xóa ảnh.'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::to((int) $id, 'images');
    }

    // ---------------------------------------------------------------- thông số (products.manage)

    public function specsSave(Request $r, string $id): Response
    {
        try { $n = $this->svc->saveSpecs((int) $id, $r->post('spec_key'), $r->post('spec_value'), self::by()); toast('success', 'Đã lưu ' . $n . ' dòng thông số.'); }
        catch (CatalogException $e) { toast('danger', $e->getMessage()); }
        return self::to((int) $id, 'specs');
    }
}
