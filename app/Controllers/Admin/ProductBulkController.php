<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\ActivityLogger;

/** Gán nhanh đối tượng (giới tính) cho nhiều sản phẩm: theo danh sách đã chọn, hoặc cả danh mục. Quyền: products.manage. */
final class ProductBulkController
{
    private const VALUES = ['', 'men', 'women', 'kids', 'unisex'];

    public function targetGender(Request $r): Response
    {
        $tg = is_string($v = $r->post('target_gender')) ? $v : '';
        if (!in_array($tg, self::VALUES, true)) {
            toast('danger', 'Đối tượng không hợp lệ.');
            return redirect('/admin/products');
        }
        $value = $tg === '' ? null : $tg;
        $adminId = (int) auth()->id();

        if ($r->post('mode') === 'category') {
            $cat = filter_var($r->post('category_id'), FILTER_VALIDATE_INT) ?: 0;
            if ($cat <= 0) {
                toast('danger', 'Vui lòng chọn danh mục.');
                return redirect('/admin/products');
            }
            // Gồm cả danh mục con khi chọn danh mục cha
            $catIds = array_map('intval', array_column(Database::select('SELECT id FROM categories WHERE id = ? OR parent_id = ?', [$cat, $cat]), 'id'));
            $in = implode(',', array_fill(0, count($catIds), '?'));
            $n = (int) Database::value("SELECT COUNT(*) FROM products WHERE category_id IN ($in)", $catIds);
            Database::execute("UPDATE products SET target_gender = ? WHERE category_id IN ($in)", [$value, ...$catIds]);
            ActivityLogger::log('products.bulk_gender', 'category', $cat, 'Gán đối tượng "' . ($tg ?: 'trống') . '" cho ' . $n . ' sản phẩm trong danh mục', $adminId);
            toast('success', 'Đã gán đối tượng cho ' . $n . ' sản phẩm trong danh mục.');
            return redirect('/admin/products');
        }

        $raw = $r->post('ids');
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($raw) ? $raw : []), static fn(int $x) => $x > 0)));
        if (!$ids) {
            toast('danger', 'Chưa chọn sản phẩm nào.');
            return redirect('/admin/products');
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        Database::execute("UPDATE products SET target_gender = ? WHERE id IN ($in)", [$value, ...$ids]);
        ActivityLogger::log('products.bulk_gender', 'product', null, 'Gán đối tượng "' . ($tg ?: 'trống') . '" cho ' . count($ids) . ' sản phẩm', $adminId);
        toast('success', 'Đã gán đối tượng cho ' . count($ids) . ' sản phẩm.');
        return redirect('/admin/products');
    }
}
