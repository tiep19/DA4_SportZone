<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

/** Bước 4: truy vấn cho trang quản trị sản phẩm (khác ProductRepository của trang khách: ở đây thấy cả nháp, ẩn và thùng rác). */
final class ProductAdminRepository
{
    public const PER_PAGE = 20;

    /** Khóa sắp xếp → [nhãn, ORDER BY]. Chỉ dùng chuỗi cố định này, không bao giờ nối dữ liệu người dùng. */
    public const SORTS = [
        'newest'     => ['Mới nhất', 'p.id DESC'],
        'name'       => ['Tên A → Z', 'p.name ASC, p.id ASC'],
        'price_asc'  => ['Giá thấp → cao', 'p.base_price ASC, p.id ASC'],
        'price_desc' => ['Giá cao → thấp', 'p.base_price DESC, p.id ASC'],
        'stock_asc'  => ['Tồn kho thấp trước', 'stock ASC, p.id ASC'],
        'sold'       => ['Bán chạy', 'p.sold_count DESC, p.id DESC'],
    ];

    private static function like(string $q): string { return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%'; }

    public function statusCounts(): array
    {
        $r = Database::first("SELECT COUNT(CASE WHEN deleted_at IS NULL THEN 1 END) AS `all`,
                COALESCE(SUM(deleted_at IS NULL AND status = 'active'), 0) AS active, COALESCE(SUM(deleted_at IS NULL AND status = 'draft'), 0) AS draft,
                COALESCE(SUM(deleted_at IS NULL AND status = 'hidden'), 0) AS hidden, COALESCE(SUM(deleted_at IS NOT NULL), 0) AS trash FROM products") ?? [];
        return array_map('intval', $r + ['all' => 0, 'active' => 0, 'draft' => 0, 'hidden' => 0, 'trash' => 0]);
    }

    /** @param array{q:string,status:string,category:int,brand:int,sport:int,stock:string,sort:string} $f */
    public function search(array $f, int $page): array
    {
        $w = [$f['status'] === 'trash' ? 'p.deleted_at IS NOT NULL' : 'p.deleted_at IS NULL']; $a = [];
        if (in_array($f['status'], ['active', 'draft', 'hidden'], true)) { $w[] = 'p.status = ?'; $a[] = $f['status']; }
        if ($f['q'] !== '') {
            $l = self::like($f['q']);
            $w[] = '(p.name LIKE ? OR p.code LIKE ? OR EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.sku LIKE ?))';
            array_push($a, $l, $l, $l);
        }
        if ($f['category'] > 0) { $w[] = 'p.category_id IN (SELECT id FROM categories WHERE id = ? OR parent_id = ?)'; array_push($a, $f['category'], $f['category']); }
        if ($f['brand'] > 0) { $w[] = 'p.brand_id = ?'; $a[] = $f['brand']; }
        if ($f['sport'] > 0) { $w[] = 'p.sport_id = ?'; $a[] = $f['sport']; }
        if ($f['stock'] === 'out') { $w[] = '(SELECT COALESCE(SUM(v.stock_qty), 0) FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) = 0'; }
        if ($f['stock'] === 'low') { $w[] = 'EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1 AND v.stock_qty > 0 AND v.stock_qty <= v.low_stock_threshold)'; }
        $where = implode(' AND ', $w);
        $total = (int) Database::value("SELECT COUNT(*) FROM products p WHERE $where", $a);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $order = (self::SORTS[$f['sort']] ?? self::SORTS['newest'])[1];
        $items = Database::select(
            "SELECT p.id, p.code, p.name, p.slug, p.status, p.is_featured, p.base_price, p.sale_price, p.sold_count, p.created_at, p.deleted_at,
                    b.name AS brand_name, c.name AS category_name,
                    (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_primary DESC, i.sort_order, i.id LIMIT 1) AS image,
                    (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id) AS variant_count,
                    (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) AS active_variants,
                    (SELECT COALESCE(SUM(v.stock_qty), 0) FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) AS stock,
                    (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1 AND v.stock_qty > 0 AND v.stock_qty <= v.low_stock_threshold) AS low_n
             FROM products p LEFT JOIN brands b ON b.id = p.brand_id LEFT JOIN categories c ON c.id = p.category_id
             WHERE $where ORDER BY $order LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $a);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function find(int $id): ?array
    {
        return Database::first(
            'SELECT p.*, b.name AS brand_name, c.name AS category_name, s.name AS sport_name FROM products p
             LEFT JOIN brands b ON b.id = p.brand_id LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN sports s ON s.id = p.sport_id WHERE p.id = ?', [$id]);
    }

    public function variants(int $pid): array
    {
        return Database::select(
            'SELECT v.*, s.name AS size_name, s.code AS size_code, c.name AS color_name, c.hex_code,
                    (SELECT COUNT(*) FROM order_items oi WHERE oi.variant_id = v.id) AS sold_lines
             FROM product_variants v JOIN sizes s ON s.id = v.size_id JOIN colors c ON c.id = v.color_id
             WHERE v.product_id = ? ORDER BY c.name, s.size_type, s.sort_order, v.id', [$pid]);
    }

    public function images(int $pid): array
    {
        return Database::select('SELECT i.*, c.name AS color_name FROM product_images i LEFT JOIN colors c ON c.id = i.color_id WHERE i.product_id = ? ORDER BY i.sort_order, i.id', [$pid]);
    }

    public function specs(int $pid): array
    {
        return Database::select('SELECT spec_key, spec_value FROM product_specs WHERE product_id = ? ORDER BY sort_order, id', [$pid]);
    }

    /** Dữ liệu cho các ô chọn trong form: danh mục (cây phẳng), thương hiệu, môn, bảng size, size, màu. */
    public function options(): array
    {
        $cats = Database::select('SELECT id, parent_id, name, is_active FROM categories ORDER BY sort_order, id');
        $flat = [];
        foreach ($cats as $c) {
            if ($c['parent_id'] !== null) { continue; }
            $flat[] = $c + ['depth' => 0];
            foreach ($cats as $k) { if ((int) $k['parent_id'] === (int) $c['id']) { $flat[] = $k + ['depth' => 1]; } }
        }
        return [
            'categories' => $flat,
            'brands' => Database::select('SELECT id, name, is_active FROM brands ORDER BY name'),
            'sports' => Database::select('SELECT id, name, is_active FROM sports ORDER BY sort_order, id'),
            'guides' => Database::select('SELECT id, name FROM size_guides ORDER BY id'),
            'sizes'  => Database::select('SELECT id, code, name, size_type FROM sizes ORDER BY size_type, sort_order, id'),
            'colors' => Database::select('SELECT id, code, name, hex_code FROM colors ORDER BY name'),
        ];
    }

    /** Mã gợi ý tiếp theo theo mẫu SZ001, SZ002… (lấy số lớn nhất hiện có + 1). */
    public function nextCode(): string
    {
        $max = 0;
        foreach (Database::select("SELECT code FROM products WHERE code REGEXP '^SZ[0-9]+$'") as $r) { $max = max($max, (int) substr($r['code'], 2)); }
        return 'SZ' . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }
}
