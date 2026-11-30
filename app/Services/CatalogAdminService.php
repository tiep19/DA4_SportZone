<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Core\Validator;

/**
 * Bước 4: quản lý dữ liệu phân loại – danh mục, thương hiệu, môn thể thao, màu, size.
 * Một service dùng chung cho cả 5 loại (mô tả bằng TYPES) để cùng một bộ quy tắc: validate ở backend, slug duy nhất,
 * chặn xóa khi còn sản phẩm đang dùng, upload ảnh an toàn, ghi nhật ký.
 */
final class CatalogAdminService
{
    /** key => cấu hình. 'usage' = các bảng đang tham chiếu (chặn xóa khi còn dùng). */
    public const TYPES = [
        'categories' => ['label' => 'Danh mục', 'one' => 'danh mục', 'table' => 'categories', 'image' => 'image', 'dir' => 'categories', 'active' => true, 'slug' => true,
            'usage' => [['products', 'category_id', 'sản phẩm'], ['categories', 'parent_id', 'danh mục con']]],
        'brands'     => ['label' => 'Thương hiệu', 'one' => 'thương hiệu', 'table' => 'brands', 'image' => 'logo', 'dir' => 'brands', 'active' => true, 'slug' => true,
            'usage' => [['products', 'brand_id', 'sản phẩm']]],
        'sports'     => ['label' => 'Môn thể thao', 'one' => 'môn thể thao', 'table' => 'sports', 'image' => 'image', 'dir' => 'sports', 'active' => true, 'slug' => true,
            'usage' => [['products', 'sport_id', 'sản phẩm'], ['jersey_templates', 'sport_id', 'mẫu áo thiết kế']]],
        'colors'     => ['label' => 'Màu sắc', 'one' => 'màu', 'table' => 'colors', 'image' => null, 'dir' => null, 'active' => false, 'slug' => false,
            'usage' => [['product_variants', 'color_id', 'biến thể'], ['product_images', 'color_id', 'ảnh sản phẩm']]],
        'sizes'      => ['label' => 'Size', 'one' => 'size', 'table' => 'sizes', 'image' => null, 'dir' => null, 'active' => false, 'slug' => false,
            'usage' => [['product_variants', 'size_id', 'biến thể']]],
    ];
    public const SIZE_TYPES = ['apparel' => 'Quần áo', 'shoes' => 'Giày', 'ball' => 'Bóng', 'other' => 'Khác'];

    public static function has(string $type): bool { return isset(self::TYPES[$type]); }
    public static function cfg(string $type): array { return self::TYPES[$type] ?? throw new CatalogException('Loại dữ liệu không tồn tại.'); }

    // ---------------------------------------------------------------- đọc

    /** Danh sách kèm số lượng đang dùng. Danh mục được xếp theo cây (cha, rồi các con của nó). */
    public function all(string $type): array
    {
        $cfg = self::cfg($type); $t = $cfg['table'];
        switch ($type) {
            case 'categories':
                $rows = Database::select('SELECT c.*, (SELECT COUNT(*) FROM products x WHERE x.category_id = c.id AND x.deleted_at IS NULL) AS product_count,
                    (SELECT COUNT(*) FROM categories k WHERE k.parent_id = c.id) AS child_count FROM categories c');
                $by = static function (array $a, array $b): int { return [(int) $a['sort_order'], (int) $a['id']] <=> [(int) $b['sort_order'], (int) $b['id']]; };
                $parents = array_filter($rows, fn($r) => $r['parent_id'] === null); usort($parents, $by);
                $out = [];
                foreach ($parents as $p) {
                    $out[] = $p + ['depth' => 0];
                    $kids = array_filter($rows, fn($r) => (int) $r['parent_id'] === (int) $p['id']); usort($kids, $by);
                    foreach ($kids as $k) { $out[] = $k + ['depth' => 1]; }
                }
                return $out;
            case 'brands':
                return Database::select('SELECT b.*, (SELECT COUNT(*) FROM products x WHERE x.brand_id = b.id AND x.deleted_at IS NULL) AS product_count FROM brands b ORDER BY b.name');
            case 'sports':
                return Database::select('SELECT s.*, (SELECT COUNT(*) FROM products x WHERE x.sport_id = s.id AND x.deleted_at IS NULL) AS product_count FROM sports s ORDER BY s.sort_order, s.id');
            case 'colors':
                return Database::select('SELECT c.*, (SELECT COUNT(*) FROM product_variants v WHERE v.color_id = c.id) AS used_count FROM colors c ORDER BY c.name');
            default:
                return Database::select('SELECT s.*, (SELECT COUNT(*) FROM product_variants v WHERE v.size_id = s.id) AS used_count FROM sizes s ORDER BY s.size_type, s.sort_order, s.id');
        }
    }

    public function find(string $type, int $id): ?array
    {
        return Database::first('SELECT * FROM `' . self::cfg($type)['table'] . '` WHERE id = ?', [$id]);
    }

    /** Danh mục cấp 1 có thể chọn làm cha (tối đa 2 cấp, không chọn chính nó). */
    public function parentOptions(?int $exceptId = null): array
    {
        return Database::select('SELECT id, name FROM categories WHERE parent_id IS NULL AND id <> ? ORDER BY sort_order, id', [$exceptId ?? 0]);
    }

    /** @return array<string,int> số bản ghi đang dùng theo từng nhãn (chỉ gồm nhãn > 0) */
    public function usage(string $type, int $id): array
    {
        $out = [];
        foreach (self::cfg($type)['usage'] as [$table, $col, $label]) {
            $n = (int) Database::value("SELECT COUNT(*) FROM `$table` WHERE `$col` = ?", [$id]);
            if ($n > 0) { $out[$label] = $n; }
        }
        return $out;
    }

    // ---------------------------------------------------------------- validate + lưu

    private function uniqueSlug(string $table, string $base, ?int $ignore): string
    {
        $base = slugify($base); $slug = $base; $i = 2;
        while ((int) Database::value("SELECT COUNT(*) FROM `$table` WHERE slug = ? AND id <> ?", [$slug, $ignore ?? 0]) > 0) { $slug = $base . '-' . $i++; if ($i > 500) { $slug = $base . '-' . bin2hex(random_bytes(3)); break; } }
        return $slug;
    }

    /** @return array{0: array, 1: array} [dữ liệu sạch, lỗi theo trường] */
    public function validate(string $type, ?int $id, array $in): array
    {
        $cfg = self::cfg($type); $t = $cfg['table'];
        $in = array_map(static fn($v) => is_string($v) ? trim($v) : $v, $in);
        $slugRx = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';
        $rules = []; $labels = [];
        switch ($type) {
            case 'categories':
                $rules = ['name' => 'required|string|max:80', 'slug' => ['nullable', 'string', 'max:100', 'regex:' . $slugRx], 'parent_id' => 'nullable|integer', 'sort_order' => 'nullable|integer|gte:0|lte:32000'];
                $labels = ['name' => 'Tên danh mục', 'slug' => 'Đường dẫn (slug)', 'parent_id' => 'Danh mục cha', 'sort_order' => 'Thứ tự'];
                break;
            case 'brands':
                $rules = ['name' => 'required|string|max:80', 'slug' => ['nullable', 'string', 'max:100', 'regex:' . $slugRx], 'description' => 'nullable|string|max:255'];
                $labels = ['name' => 'Tên thương hiệu', 'slug' => 'Đường dẫn (slug)', 'description' => 'Mô tả'];
                break;
            case 'sports':
                $rules = ['name' => 'required|string|max:80', 'slug' => ['nullable', 'string', 'max:100', 'regex:' . $slugRx], 'description' => 'nullable|string|max:255', 'sort_order' => 'nullable|integer|gte:0|lte:32000'];
                $labels = ['name' => 'Tên môn thể thao', 'slug' => 'Đường dẫn (slug)', 'description' => 'Mô tả', 'sort_order' => 'Thứ tự'];
                break;
            case 'colors':
                $in['code'] = isset($in['code']) && is_string($in['code']) ? strtoupper($in['code']) : ($in['code'] ?? null);
                if (isset($in['hex_code']) && is_string($in['hex_code'])) { $in['hex_code'] = strtoupper($in['hex_code']); }
                $rules = ['name' => 'required|string|max:50', 'hex_code' => ['required', 'string', 'regex:/^#[0-9A-F]{6}$/']];
                if ($id === null) { $rules['code'] = ['required', 'string', 'regex:/^[A-Z0-9]{2,10}$/']; }
                $labels = ['code' => 'Mã màu', 'name' => 'Tên màu', 'hex_code' => 'Mã màu hex'];
                break;
            case 'sizes':
                $in['code'] = isset($in['code']) && is_string($in['code']) ? strtoupper($in['code']) : ($in['code'] ?? null);
                $rules = ['name' => 'required|string|max:40', 'size_type' => 'required|in:' . implode(',', array_keys(self::SIZE_TYPES)), 'sort_order' => 'nullable|integer|gte:0|lte:1000'];
                if ($id === null) { $rules['code'] = ['required', 'string', 'regex:/^[A-Z0-9]{1,20}$/']; }
                $labels = ['code' => 'Mã size', 'name' => 'Tên hiển thị', 'size_type' => 'Loại size', 'sort_order' => 'Thứ tự'];
                break;
        }
        $v = Validator::make($in, $rules, $labels);
        $errors = $v->errors(); $d = $v->validated();

        // ---- Quy tắc nghiệp vụ không diễn đạt được bằng rule chuỗi ----
        if (!isset($errors['name']) && isset($d['name'])) {
            $sql = "SELECT COUNT(*) FROM `$t` WHERE name = ? AND id <> ?"; $p = [$d['name'], $id ?? 0];
            if ($type === 'categories') { $parent = ($d['parent_id'] ?? null) !== null ? (int) $d['parent_id'] : null; $sql .= $parent === null ? ' AND parent_id IS NULL' : ' AND parent_id = ?'; if ($parent !== null) { $p[] = $parent; } }
            if ($type !== 'sizes' && (int) Database::value($sql, $p) > 0) { $errors['name'][] = $cfg['label'] . ' này đã tồn tại.'; }
        }
        if (in_array($type, ['colors', 'sizes'], true) && $id === null && !isset($errors['code']) && isset($d['code'])
            && (int) Database::value("SELECT COUNT(*) FROM `$t` WHERE code = ?", [$d['code']]) > 0) { $errors['code'][] = $labels['code'] . ' đã tồn tại.'; }
        if ($type === 'categories' && !isset($errors['parent_id']) && ($d['parent_id'] ?? null) !== null) {
            $pid = (int) $d['parent_id'];
            $parent = Database::first('SELECT id, parent_id FROM categories WHERE id = ?', [$pid]);
            if (!$parent) { $errors['parent_id'][] = 'Danh mục cha không tồn tại.'; }
            elseif ($id !== null && $pid === $id) { $errors['parent_id'][] = 'Một danh mục không thể là cha của chính nó.'; }
            elseif ($parent['parent_id'] !== null) { $errors['parent_id'][] = 'Chỉ hỗ trợ tối đa 2 cấp: hãy chọn danh mục cấp 1 làm cha.'; }
            elseif ($id !== null && (int) Database::value('SELECT COUNT(*) FROM categories WHERE parent_id = ?', [$id]) > 0) { $errors['parent_id'][] = 'Danh mục này đang có danh mục con nên không thể chuyển thành danh mục con.'; }
        }
        if ($cfg['slug'] && !isset($errors['slug'])) {
            $given = (string) ($d['slug'] ?? '');
            if ($given !== '' && (int) Database::value("SELECT COUNT(*) FROM `$t` WHERE slug = ? AND id <> ?", [$given, $id ?? 0]) > 0) { $errors['slug'][] = 'Đường dẫn (slug) đã được dùng.'; }
        }

        // Cờ bật/tắt: ô không được gửi nghĩa là tắt
        if ($cfg['active']) { $d['is_active'] = !empty($in['is_active']) ? 1 : 0; }
        if ($type === 'brands') { $d['is_featured'] = !empty($in['is_featured']) ? 1 : 0; }
        if (array_key_exists('sort_order', $rules)) { $d['sort_order'] = ($d['sort_order'] ?? null) === null ? 0 : (int) $d['sort_order']; }
        if (array_key_exists('parent_id', $rules)) { $d['parent_id'] = ($d['parent_id'] ?? null) === null ? null : (int) $d['parent_id']; }
        foreach (['description'] as $nullable) { if (array_key_exists($nullable, $rules) && ($d[$nullable] ?? '') === '') { $d[$nullable] = null; } }
        $d['_remove_image'] = !empty($in['remove_image']);
        return [$d, $errors];
    }

    /** Tạo mới ($id = null) hoặc cập nhật. @return int id bản ghi */
    public function save(string $type, ?int $id, array $d, ?array $file, int $by): int
    {
        $cfg = self::cfg($type); $t = $cfg['table'];
        $old = $id !== null ? $this->find($type, $id) : null;
        if ($id !== null && !$old) { throw new CatalogException('Không tìm thấy ' . $cfg['one'] . '.'); }
        $remove = (bool) ($d['_remove_image'] ?? false); unset($d['_remove_image']);
        if ($cfg['slug']) { $d['slug'] = ($d['slug'] ?? '') !== '' ? $d['slug'] : $this->uniqueSlug($t, (string) $d['name'], $id); }

        $newImage = null; $col = $cfg['image'];
        if ($col && $file) { $newImage = ImageUploader::store($file, (string) $cfg['dir'], (string) ($d['slug'] ?? 'img')); $d[$col] = $newImage; }
        elseif ($col && $remove && $old) { $d[$col] = null; }

        try {
            $id = Database::transaction(function () use ($t, $id, $d) {
                if ($id === null) { return Database::insert($t, $d); }
                Database::update($t, $d, 'id = ?', [$id]);
                return $id;
            });
        } catch (\Throwable $e) {
            if ($newImage) { ImageUploader::discard($newImage); }
            throw $e;
        }
        if ($col && $old && ($newImage || $remove) && !empty($old[$col]) && $old[$col] !== ($d[$col] ?? null)) { ImageUploader::discard($old[$col]); }
        ActivityLogger::log('catalog.' . ($old ? 'update' : 'create'), $type, $id, ($old ? 'Sửa ' : 'Thêm ') . $cfg['one'] . ': ' . ($d['name'] ?? $d['code'] ?? '#' . $id), $by);
        return $id;
    }

    public function toggle(string $type, int $id, int $by): bool
    {
        $cfg = self::cfg($type);
        if (!$cfg['active']) { throw new CatalogException('Loại dữ liệu này không có trạng thái ẩn/hiện.'); }
        $row = $this->find($type, $id) ?? throw new CatalogException('Không tìm thấy ' . $cfg['one'] . '.');
        $new = (int) $row['is_active'] === 1 ? 0 : 1;
        Database::execute('UPDATE `' . $cfg['table'] . '` SET is_active = ? WHERE id = ?', [$new, $id]);
        ActivityLogger::log('catalog.toggle', $type, $id, ($new ? 'Hiện ' : 'Ẩn ') . $cfg['one'] . ': ' . $row['name'], $by);
        return $new === 1;
    }

    public function delete(string $type, int $id, int $by): string
    {
        $cfg = self::cfg($type);
        $row = $this->find($type, $id) ?? throw new CatalogException('Không tìm thấy ' . $cfg['one'] . '.');
        $use = $this->usage($type, $id);
        if ($use) {
            $parts = []; foreach ($use as $l => $n) { $parts[] = $n . ' ' . $l; }
            throw new CatalogException('Không thể xóa ' . $cfg['one'] . ' "' . $row['name'] . '" vì đang được dùng bởi ' . implode(', ', $parts) . ($cfg['active'] ? '. Hãy ẩn nó thay vì xóa.' : '.'));
        }
        Database::execute('DELETE FROM `' . $cfg['table'] . '` WHERE id = ?', [$id]);
        if ($cfg['image'] && !empty($row[$cfg['image']])) { ImageUploader::discard($row[$cfg['image']]); }
        ActivityLogger::log('catalog.delete', $type, $id, 'Xóa ' . $cfg['one'] . ': ' . $row['name'], $by);
        return (string) $row['name'];
    }
}
