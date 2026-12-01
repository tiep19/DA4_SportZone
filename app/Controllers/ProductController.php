<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\ProductRepository;

/** Bước 6: trang chi tiết sản phẩm (gallery theo màu, chọn biến thể, bảng size, thông số, bảo hành, đánh giá). */
final class ProductController
{
    public function show(Request $r, string $slug): string
    {
        $repo = new ProductRepository();
        $p = $repo->detail($slug);
        if (!$p) { throw new HttpException(404, 'Không tìm thấy sản phẩm'); }

        // Đếm lượt xem: mỗi phiên chỉ tính 1 lần cho mỗi sản phẩm (tải lại trang không làm tăng số)
        $seen = (array) Session::get('viewed_products', []);
        if (!in_array((int) $p['id'], $seen, true)) {
            $repo->touchView((int) $p['id']);
            $seen[] = (int) $p['id'];
            Session::put('viewed_products', array_slice($seen, -100));
        }

        // Giá theo biến thể: biến thể có giá riêng thì dùng, không thì kế thừa giá sản phẩm
        $variants = [];
        foreach ($p['variants'] as $v) {
            $base = $v['price'] !== null ? (float) $v['price'] : (float) $p['base_price'];
            $sale = $v['sale_price'] !== null ? (float) $v['sale_price'] : ($v['price'] === null && $p['sale_price'] !== null ? (float) $p['sale_price'] : null);
            $hasSale = $sale !== null && $sale > 0 && $sale < $base;
            $stock = max(0, (int) $v['stock_qty']);
            $variants[] = [
                'id' => (int) $v['id'], 'size' => $v['size_code'], 'color' => $v['color_code'],
                'price' => money($hasSale ? $sale : $base), 'old' => $hasSale ? money($base) : null,
                'pct' => $hasSale ? (int) round((1 - $sale / $base) * 100) : 0,
                'stock' => $stock, 'low' => $stock > 0 && $stock <= (int) $v['low_stock_threshold'],
            ];
        }

        // Danh sách màu/size duy nhất (giữ thứ tự), màu mặc định = màu đầu tiên còn hàng
        $colors = []; $sizes = [];
        foreach ($p['variants'] as $v) {
            $colors[$v['color_code']] ??= ['code' => $v['color_code'], 'name' => $v['color_name'], 'hex' => $v['hex_code'], 'id' => (int) $v['color_id']];
            $sizes[$v['size_code']]   ??= ['code' => $v['size_code'], 'name' => $v['size_name']];
        }
        $defaultColor = null;
        foreach ($variants as $v) { if ($v['stock'] > 0) { $defaultColor = $v['color']; break; } }
        $defaultColor ??= array_key_first($colors);

        $images = array_map(fn($i) => ['src' => upload_url($i['path']), 'color' => $i['color_id'] !== null ? (int) $i['color_id'] : null, 'alt' => $i['alt'] ?: $p['name']], $p['images']);
        $totalStock = array_sum(array_column($variants, 'stock'));

        // Bước 10: người đã mua (đơn đã giao) và chưa đánh giá thì được viết đánh giá
        $uid = (int) (auth()->id() ?? 0);
        $rvRepo = new \App\Repositories\ReviewRepository();
        $reviewState = ['can' => false, 'mine' => null];
        if ($uid > 0) {
            $reviewState['mine'] = $rvRepo->findByUserProduct($uid, (int) $p['id']);
            $reviewState['can'] = $reviewState['mine'] === null && $rvRepo->deliveredOrderFor($uid, (int) $p['id']) !== null;
        }

        return view('products/show', [
            'reviewState' => $reviewState,
            'title' => $p['name'] . ' | SPORTZONE',
            'p' => $p, 'variants' => $variants, 'colors' => array_values($colors), 'sizes' => array_values($sizes),
            'defaultColor' => $defaultColor, 'images' => $images, 'totalStock' => $totalStock,
            'related' => $repo->related($p, 8),
            'wished' => auth()->check() && (new \App\Services\WishlistService())->isWished((int) auth()->id(), (int) $p['id']),
        ]);
    }
}
