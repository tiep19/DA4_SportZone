<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\ProductRepository;

/** Bước 5: danh mục sản phẩm, lọc nhiều điều kiện, tìm kiếm + gợi ý, phân trang. */
final class CatalogController
{
    /** Chuẩn hóa dữ liệu từ URL: luôn ép về chuỗi/mảng chuỗi ngắn, bỏ giá trị lạ (không tin dữ liệu người dùng). */
    private function selection(Request $r): array
    {
        $one = static fn(string $k): string => is_string($v = $r->query($k, '')) ? mb_substr(trim($v), 0, 80) : '';
        $many = static function (string $k) use ($r): array {
            $v = $r->query($k, []);
            $v = is_array($v) ? $v : [$v];
            $v = array_filter($v, static fn($x) => is_string($x) && $x !== '' && mb_strlen($x) <= 40);
            return array_slice(array_values(array_unique($v)), 0, 20);
        };
        $price = static function (string $k) use ($r): ?int {
            $v = $r->query($k, '');
            return is_string($v) && ctype_digit($v) && strlen($v) <= 9 ? (int) $v : null;
        };
        $min = $price('min'); $max = $price('max');
        if ($min !== null && $max !== null && $min > $max) { [$min, $max] = [$max, $min]; }
        return [
            'q' => $one('q'), 'sport' => $one('sport'), 'category' => $one('category'),
            'brand' => $many('brand'), 'gender' => $many('gender'), 'size' => $many('size'), 'color' => $many('color'),
            'min' => $min, 'max' => $max,
            'sale' => $r->query('sale') === '1', 'instock' => $r->query('instock') === '1',
        ];
    }

    public function index(Request $r): string
    {
        $repo = new ProductRepository();
        $sel  = $this->selection($r);
        // Mặc định: bán chạy nhất, để sản phẩm mới thêm (chưa có lượt bán) không đứng đầu danh sách
        $sort = (string) $r->query('sort', 'bestseller');
        if (!isset(ProductRepository::SORTS[$sort])) { $sort = 'bestseller'; }
        $page = max(1, (int) (is_string($r->query('page')) ? $r->query('page') : 1));

        $res = $repo->search($sel, $sort, $page, (int) config('app.per_page', 12));
        $rs  = $res['resolved'];

        /* Tiêu đề trang: theo thứ tự ưu tiên từ khóa → nhóm → môn → thương hiệu duy nhất */
        $title = 'Tất cả sản phẩm';
        if ($sel['q'] !== '')                { $title = 'Kết quả cho “' . $sel['q'] . '”'; }
        elseif ($rs['category'])             { $title = $rs['category']['name']; }
        elseif ($rs['sport'])                { $title = $rs['sport']['name']; }
        elseif (count($rs['brands']) === 1)  { $title = $rs['brands'][0]['name']; }
        elseif ($sel['sale'])                { $title = 'Đang giảm giá'; }

        /* Bộ dựng URL giữ nguyên các bộ lọc hiện tại, chỉ đổi/bỏ phần được yêu cầu (dùng cho chip, phân trang, nút xóa lọc) */
        $state = $sel + ['sort' => $sort === 'bestseller' ? '' : $sort];
        $build = static function (array $over = [], array $drop = []) use ($state): string {
            $p = array_merge($state, $over);
            foreach ($drop as $k) { unset($p[$k]); }
            $parts = [];
            foreach ($p as $k => $v) {
                if ($v === '' || $v === null || $v === false || $v === []) { continue; }
                if (is_array($v)) { foreach ($v as $x) { $parts[] = rawurlencode($k) . '[]=' . rawurlencode((string) $x); } }
                else { $parts[] = rawurlencode($k) . '=' . rawurlencode($v === true ? '1' : (string) $v); }
            }
            return url('/products') . ($parts ? '?' . implode('&', $parts) : '');
        };

        return view('products/index', [
            'title'   => $title . ' | SPORTZONE',
            'heading' => $title,
            'sel'     => $sel, 'sort' => $sort, 'sorts' => ProductRepository::SORTS,
            'res'     => $res, 'rs' => $rs,
            'facets'  => $repo->facets(),
            'build'   => $build,
        ]);
    }

    /** GET /api/search/suggest?q=... – gợi ý nhanh cho ô tìm kiếm. */
    public function suggest(Request $r): Response
    {
        $q = is_string($r->query('q')) ? trim(mb_substr((string) $r->query('q'), 0, 80)) : '';
        if (mb_strlen($q) < 2) { return json_response(['items' => [], 'total' => 0, 'url' => url('/products')]); }
        $out = (new ProductRepository())->suggest($q, 6);
        $linked = feature('product_detail');
        $items = array_map(static function (array $p) use ($linked): array {
            [$price, $old] = price_info($p);
            return [
                'name'  => $p['name'], 'brand' => $p['brand_name'] ?? '',
                'image' => upload_url($p['image']),
                'price' => money($price), 'old' => $old ? money($old) : null,
                'url'   => $linked ? url('/products/' . $p['slug']) : url('/products?q=' . rawurlencode($p['name'])),
            ];
        }, $out['items']);
        return json_response(['items' => $items, 'total' => $out['total'], 'url' => url('/products?q=' . rawurlencode($q))]);
    }
}
