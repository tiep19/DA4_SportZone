<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

final class ProductRepository
{
    /** Danh sách thẻ sản phẩm (ảnh chính, giá, thương hiệu, đánh giá, tồn kho tổng các biến thể). */
    public function cards(string $where = '1=1', array $params = [], string $orderBy = 'p.created_at DESC', int $limit = 8, int $offset = 0): array
    {
        return Database::select(
            "SELECT p.id, p.code, p.name, p.slug, p.base_price, p.sale_price, p.rating_avg, p.rating_count, p.sold_count, p.created_at, b.name AS brand_name,
                    (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_primary DESC, i.sort_order LIMIT 1) AS image,
                    (SELECT COALESCE(SUM(v.stock_qty), 0) FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) AS stock
             FROM products p LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.status = 'active' AND p.deleted_at IS NULL AND ($where)
             ORDER BY $orderBy LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset, $params);
    }

    public function featured(int $n = 8): array { return $this->cards('p.is_featured = 1', [], 'p.sold_count DESC', $n); }
    public function newest(int $n = 8): array { return $this->cards('1=1', [], 'p.created_at DESC', $n); }
    public function bestSellers(int $n = 8): array { return $this->cards('p.sold_count > 0', [], 'p.sold_count DESC', $n); }
    public function onSale(int $n = 8): array
    {
        return $this->cards('p.sale_price IS NOT NULL AND p.sale_price < p.base_price', [], '(p.base_price - p.sale_price) / p.base_price DESC', $n);
    }

    // ======================= Bước 5: danh mục, lọc, tìm kiếm =======================

    /** Giá đang bán thực tế (giá khuyến mãi nếu hợp lệ). */
    private const EFF = '(CASE WHEN p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.base_price THEN p.sale_price ELSE p.base_price END)';
    private const ACTIVE = "p.status = 'active' AND p.deleted_at IS NULL";

    /** Các kiểu sắp xếp (khóa → [nhãn, ORDER BY]). Chỉ dùng chuỗi cố định này, không bao giờ nối dữ liệu người dùng. */
    public const SORTS = [
        'newest'     => ['Mới nhất',            'p.created_at DESC, p.id DESC'],
        'bestseller' => ['Bán chạy nhất',       'p.sold_count DESC, p.id DESC'],
        'price_asc'  => ['Giá thấp đến cao',    self::EFF . ' ASC, p.id ASC'],
        'price_desc' => ['Giá cao đến thấp',    self::EFF . ' DESC, p.id ASC'],
        'discount'   => ['Giảm giá nhiều nhất', '(p.base_price - ' . self::EFF . ') / p.base_price DESC, p.sold_count DESC'],
        'rating'     => ['Đánh giá cao nhất',   'p.rating_avg DESC, p.rating_count DESC, p.id DESC'],
    ];

    private function in(array $values): string { return implode(',', array_fill(0, count($values), '?')); }

    /** Đổi slug/mã người dùng chọn thành bản ghi thật; giá trị không tồn tại bị bỏ qua. */
    public function resolve(array $sel): array
    {
        $out = ['sport' => null, 'category' => null, 'category_ids' => [], 'brands' => [], 'sizes' => [], 'colors' => []];
        if (($sel['sport'] ?? '') !== '') {
            $out['sport'] = Database::first('SELECT id, name, slug FROM sports WHERE slug = ? AND is_active = 1', [$sel['sport']]);
        }
        if (($sel['category'] ?? '') !== '') {
            $c = Database::first('SELECT id, parent_id, name, slug FROM categories WHERE slug = ? AND is_active = 1', [$sel['category']]);
            if ($c) {
                $out['category'] = $c;
                $out['category_ids'] = array_map('intval', array_column(Database::select('SELECT id FROM categories WHERE parent_id = ? AND is_active = 1', [$c['id']]), 'id'));
                $out['category_ids'][] = (int) $c['id'];   // chọn nhóm cha thì gồm cả nhóm con
            }
        }
        if (!empty($sel['brand'])) { $out['brands'] = Database::select('SELECT id, name, slug FROM brands WHERE is_active = 1 AND slug IN (' . $this->in($sel['brand']) . ')', $sel['brand']); }
        if (!empty($sel['size']))  { $out['sizes']  = Database::select('SELECT id, code, name FROM sizes WHERE code IN (' . $this->in($sel['size']) . ')', $sel['size']); }
        if (!empty($sel['color'])) { $out['colors'] = Database::select('SELECT id, code, name, hex_code FROM colors WHERE code IN (' . $this->in($sel['color']) . ')', $sel['color']); }
        return $out;
    }

    /** Ghép điều kiện WHERE (tham số vị trí). $r là kết quả của resolve(). */
    private function filterSql(array $sel, array $r): array
    {
        $w = []; $a = [];
        // Tìm kiếm: mỗi từ phải khớp tên, mã hoặc thương hiệu. Collation unicode_ci nên gõ "ao" vẫn ra "áo".
        foreach (array_slice(preg_split('/\s+/u', trim((string) ($sel['q'] ?? ''))) ?: [], 0, 5) as $word) {
            if ($word === '') { continue; }
            // unicode_ci đã bỏ qua dấu (á = a) nhưng đ ≠ d, nên đổi đ → d ở cả hai phía để gõ "ao thi dau" vẫn ra "Áo thi đấu"
            $like = '%' . addcslashes(strtr($word, ['đ' => 'd', 'Đ' => 'D']), '\\%_') . '%';
            $w[] = "(REPLACE(REPLACE(p.name, 'đ', 'd'), 'Đ', 'D') LIKE ? OR p.code LIKE ? OR b.name LIKE ?)";
            array_push($a, $like, $like, $like);
        }
        if ($r['sport'])        { $w[] = 'p.sport_id = ?'; $a[] = (int) $r['sport']['id']; }
        if ($r['category_ids']) { $w[] = 'p.category_id IN (' . $this->in($r['category_ids']) . ')'; array_push($a, ...$r['category_ids']); }
        if ($r['brands'])       { $ids = array_map('intval', array_column($r['brands'], 'id')); $w[] = 'p.brand_id IN (' . $this->in($ids) . ')'; array_push($a, ...$ids); }

        // Size và màu cùng nằm trong MỘT biến thể (để "size M + màu đen" nghĩa là có đúng biến thể đó)
        if ($r['sizes'] || $r['colors'] || !empty($sel['instock'])) {
            $v = 'v.product_id = p.id AND v.is_active = 1';
            if ($r['sizes'])  { $ids = array_map('intval', array_column($r['sizes'], 'id'));  $v .= ' AND v.size_id IN (' . $this->in($ids) . ')';  array_push($a, ...$ids); }
            if ($r['colors']) { $ids = array_map('intval', array_column($r['colors'], 'id')); $v .= ' AND v.color_id IN (' . $this->in($ids) . ')'; array_push($a, ...$ids); }
            if (!empty($sel['instock'])) { $v .= ' AND v.stock_qty > 0'; }
            $w[] = "EXISTS (SELECT 1 FROM product_variants v WHERE $v)";
        }
        if (!empty($sel['sale'])) { $w[] = 'p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.base_price'; }
        if (($sel['min'] ?? null) !== null) { $w[] = self::EFF . ' >= ?'; $a[] = (int) $sel['min']; }
        if (($sel['max'] ?? null) !== null) { $w[] = self::EFF . ' <= ?'; $a[] = (int) $sel['max']; }
        return [$w ? implode(' AND ', $w) : '1=1', $a];
    }

    /** @return array{items: array, total: int, pages: int, page: int, resolved: array} */
    public function search(array $sel, string $sort, int $page, int $perPage): array
    {
        $r = $this->resolve($sel);
        [$where, $params] = $this->filterSql($sel, $r);
        $total = (int) Database::value('SELECT COUNT(*) FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE ' . self::ACTIVE . " AND ($where)", $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min(max(1, $page), $pages);
        $order = (self::SORTS[$sort] ?? self::SORTS['newest'])[1];
        return ['items' => $this->cards($where, $params, $order, $perPage, ($page - 1) * $perPage), 'total' => $total, 'pages' => $pages, 'page' => $page, 'resolved' => $r];
    }

    /** Gợi ý tìm kiếm nhanh cho ô tìm kiếm ở header. */
    public function suggest(string $q, int $n = 6): array
    {
        $sel = ['q' => $q];
        [$where, $params] = $this->filterSql($sel, $this->resolve([]));
        $total = (int) Database::value('SELECT COUNT(*) FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE ' . self::ACTIVE . " AND ($where)", $params);
        return ['items' => $this->cards($where, $params, 'p.sold_count DESC, p.id DESC', $n), 'total' => $total];
    }

    /** Dữ liệu cho cột bộ lọc: nhóm, môn, thương hiệu, size, màu, khoảng giá (kèm số sản phẩm). */
    public function facets(): array
    {
        $act = self::ACTIVE;
        $count = fn(string $table, string $fk, string $extra = '') => Database::select(
            "SELECT t.id, t.name, t.slug, COUNT(p.id) AS cnt FROM $table t LEFT JOIN products p ON p.$fk = t.id AND $act WHERE t.is_active = 1 $extra GROUP BY t.id, t.name, t.slug ORDER BY " . ($table === 'brands' ? 't.name' : 't.sort_order, t.id'));
        $cats = Database::select("SELECT c.id, c.parent_id, c.name, c.slug, COUNT(p.id) AS cnt FROM categories c LEFT JOIN products p ON p.category_id = c.id AND $act WHERE c.is_active = 1 GROUP BY c.id, c.parent_id, c.name, c.slug, c.sort_order ORDER BY c.sort_order, c.id");
        $tree = [];
        foreach ($cats as $c) { if ($c['parent_id'] === null) { $tree[(int) $c['id']] = $c + ['children' => []]; } }
        foreach ($cats as $c) { if ($c['parent_id'] !== null && isset($tree[(int) $c['parent_id']])) { $tree[(int) $c['parent_id']]['children'][] = $c; } }
        $range = Database::first('SELECT MIN(' . self::EFF . ') AS lo, MAX(' . self::EFF . ') AS hi FROM products p WHERE ' . $act) ?: ['lo' => 0, 'hi' => 0];
        return [
            'categories' => array_values($tree),
            'sports'     => $count('sports', 'sport_id'),
            'brands'     => $count('brands', 'brand_id'),
            'sizes'      => Database::select("SELECT DISTINCT s.id, s.code, s.name, s.size_type, s.sort_order FROM sizes s JOIN product_variants v ON v.size_id = s.id AND v.is_active = 1 JOIN products p ON p.id = v.product_id AND $act ORDER BY s.size_type, s.sort_order"),
            'colors'     => Database::select("SELECT DISTINCT c.id, c.code, c.name, c.hex_code FROM colors c JOIN product_variants v ON v.color_id = c.id AND v.is_active = 1 JOIN products p ON p.id = v.product_id AND $act ORDER BY c.name"),
            'price'      => ['min' => (int) $range['lo'], 'max' => (int) $range['hi']],
        ];
    }
}
