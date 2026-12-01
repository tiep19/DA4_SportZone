<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Core\Validator;

/**
 * Bước 4: nghiệp vụ quản lý sản phẩm, biến thể, ảnh, thông số.
 * Nguyên tắc:
 *  - Mọi dữ liệu được validate lại ở backend; lỗi nghiệp vụ ném CatalogException (message tiếng Việt).
 *  - Tồn kho KHÔNG sửa trực tiếp ở đây: tồn đầu khi tạo biến thể đi qua InventoryService (có sổ kho), các lần sau dùng trang Kho.
 *  - Thay đổi nhiều bảng chạy trong một transaction; file ảnh chỉ bị xóa khỏi ổ đĩa sau khi DB đã cập nhật thành công.
 */
final class ProductAdminService
{
    public const STATUSES = ['draft' => 'Nháp', 'active' => 'Đang bán', 'hidden' => 'Đang ẩn'];
    public const MAX_IMAGES = 20;
    public const MAX_SPECS = 30;
    public const MAX_COMBOS = 100;
    public const MAX_PRICE = 1_000_000_000;

    // ------------------------------------------------------------------ tiện ích

    /** Bỏ mọi ký tự không phải chữ số ("2.350.000 ₫" → "2350000"); trả '' nếu không có số. Chuỗi không phải số giữ nguyên để validator báo lỗi. */
    public static function digits(mixed $v): mixed
    {
        if (!is_string($v)) { return $v; }
        $t = trim($v);
        return $t === '' ? '' : (preg_match('/^[\d.,\s₫đ]+$/u', $t) ? preg_replace('/\D+/', '', $t) : $t);
    }

    private function product(int $id, bool $allowTrashed = false): array
    {
        $p = Database::first('SELECT * FROM products WHERE id = ?', [$id]);
        if (!$p) { throw new CatalogException('Không tìm thấy sản phẩm.'); }
        if (!$allowTrashed && $p['deleted_at'] !== null) { throw new CatalogException('Sản phẩm đang ở thùng rác. Hãy khôi phục trước khi chỉnh sửa.'); }
        return $p;
    }

    private function uniqueSlug(string $base, ?int $ignore): string
    {
        $base = slugify($base); $slug = $base; $i = 2;
        while ((int) Database::value('SELECT COUNT(*) FROM products WHERE slug = ? AND id <> ?', [$slug, $ignore ?? 0]) > 0) {
            $slug = $base . '-' . $i++;
            if ($i > 500) { $slug = $base . '-' . bin2hex(random_bytes(3)); break; }
        }
        return substr($slug, 0, 220);
    }

    private function activeVariantCount(int $pid, ?int $exceptVariant = null): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND is_active = 1 AND id <> ?', [$pid, $exceptVariant ?? 0]);
    }

    // ------------------------------------------------------------------ thông tin sản phẩm

    /** @return array{0: array, 1: array} [dữ liệu sạch, lỗi theo trường] */
    public function validateInfo(array $in, ?int $id): array
    {
        foreach (['base_price', 'sale_price'] as $k) { if (array_key_exists($k, $in)) { $in[$k] = self::digits($in[$k]); } }
        if (isset($in['code']) && is_string($in['code'])) { $in['code'] = strtoupper(trim($in['code'])); }
        foreach (['category_id', 'brand_id', 'sport_id', 'size_guide_id'] as $k) { if (($in[$k] ?? '') === '0') { $in[$k] = ''; } }
        $v = Validator::make($in, [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9][A-Z0-9_-]{1,39}$/'],
            'name' => 'required|string|min:3|max:200',
            'slug' => ['nullable', 'string', 'max:220', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'category_id' => 'required|integer|exists:categories,id',
            'brand_id' => 'nullable|integer|exists:brands,id', 'sport_id' => 'nullable|integer|exists:sports,id', 'size_guide_id' => 'nullable|integer|exists:size_guides,id',
            'short_description' => 'nullable|string|max:500', 'description' => 'nullable|string|max:20000', 'warranty_policy' => 'nullable|string|max:5000',
            'base_price' => 'required|integer|gte:1000|lte:' . self::MAX_PRICE, 'sale_price' => 'nullable|integer|gte:1|lte:' . self::MAX_PRICE,
        ], ['code' => 'Mã sản phẩm', 'name' => 'Tên sản phẩm', 'slug' => 'Đường dẫn (slug)', 'category_id' => 'Danh mục', 'brand_id' => 'Thương hiệu', 'sport_id' => 'Môn thể thao',
            'size_guide_id' => 'Bảng size', 'short_description' => 'Mô tả ngắn', 'description' => 'Mô tả chi tiết', 'warranty_policy' => 'Bảo hành và đổi trả',
            'base_price' => 'Giá gốc', 'sale_price' => 'Giá khuyến mãi']);
        $errors = $v->errors(); $d = $v->validated();

        if (!isset($errors['code']) && isset($d['code']) && (int) Database::value('SELECT COUNT(*) FROM products WHERE code = ? AND id <> ?', [$d['code'], $id ?? 0]) > 0) {
            $errors['code'][] = 'Mã sản phẩm đã tồn tại (kể cả sản phẩm trong thùng rác).';
        }
        if (!isset($errors['slug']) && ($d['slug'] ?? '') !== '' && (int) Database::value('SELECT COUNT(*) FROM products WHERE slug = ? AND id <> ?', [$d['slug'], $id ?? 0]) > 0) {
            $errors['slug'][] = 'Đường dẫn (slug) đã được sản phẩm khác dùng.';
        }
        if (!isset($errors['base_price']) && !isset($errors['sale_price']) && ($d['sale_price'] ?? null) !== null && (int) $d['sale_price'] >= (int) $d['base_price']) {
            $errors['sale_price'][] = 'Giá khuyến mãi phải nhỏ hơn giá gốc.';
        }
        $d['is_featured'] = !empty($in['is_featured']) ? 1 : 0;
        $tg = (string) ($in['target_gender'] ?? '');
        if (!in_array($tg, ['', 'men', 'women', 'kids', 'unisex'], true)) { $errors['target_gender'][] = 'Đối tượng không hợp lệ.'; }
        $d['target_gender'] = $tg === '' ? null : $tg;
        foreach (['brand_id', 'sport_id', 'size_guide_id', 'sale_price'] as $k) { $d[$k] = ($d[$k] ?? null) === null ? null : (int) $d[$k]; }
        foreach (['short_description', 'description', 'warranty_policy'] as $k) { $d[$k] = ($d[$k] ?? '') === '' ? null : str_replace(["\r\n", "\r"], "\n", (string) $d[$k]); }
        if (isset($d['category_id'])) { $d['category_id'] = (int) $d['category_id']; }
        $d['base_price'] = isset($d['base_price']) ? (int) $d['base_price'] : 0;
        $status = (string) ($in['status'] ?? 'draft');
        if (!isset(self::STATUSES[$status])) { $errors['status'][] = 'Trạng thái không hợp lệ.'; }
        $d['status'] = $status;
        return [$d, $errors];
    }

    /** Tạo sản phẩm mới ở trạng thái Nháp (chưa có biến thể nên chưa thể bán). @return int id */
    public function create(array $d, int $by): int
    {
        $d['slug'] = ($d['slug'] ?? '') !== '' ? $d['slug'] : $this->uniqueSlug((string) $d['name'], null);
        $d['status'] = 'draft';
        $id = Database::insert('products', $d);
        ActivityLogger::log('product.create', 'product', $id, 'Tạo sản phẩm ' . $d['code'] . ' – ' . $d['name'], $by);
        return $id;
    }

    public function update(int $id, array $d, int $by): void
    {
        $p = $this->product($id);
        $d['slug'] = ($d['slug'] ?? '') !== '' ? $d['slug'] : $this->uniqueSlug((string) $d['name'], $id);
        if ($d['status'] === 'active' && $p['status'] !== 'active') { $this->assertSellable($id); }
        Database::update('products', $d, 'id = ?', [$id]);
        ActivityLogger::log('product.update', 'product', $id, 'Sửa sản phẩm ' . $d['code'] . ' – ' . $d['name'] . ($p['status'] !== $d['status'] ? ' (' . $p['status'] . ' → ' . $d['status'] . ')' : ''), $by);
    }

    private function assertSellable(int $id): void
    {
        if ($this->activeVariantCount($id) === 0) { throw new CatalogException('Chưa thể đăng bán: sản phẩm cần ít nhất 1 biến thể (size + màu) đang bật. Hãy thêm biến thể ở tab "Biến thể".'); }
    }

    public function setStatus(int $id, string $status, int $by): void
    {
        if (!isset(self::STATUSES[$status])) { throw new CatalogException('Trạng thái không hợp lệ.'); }
        $p = $this->product($id);
        if ($p['status'] === $status) { return; }
        if ($status === 'active') { $this->assertSellable($id); }
        Database::execute('UPDATE products SET status = ? WHERE id = ?', [$status, $id]);
        ActivityLogger::log('product.status', 'product', $id, $p['code'] . ': ' . $p['status'] . ' → ' . $status, $by);
    }

    public function toggleFeatured(int $id, int $by): bool
    {
        $p = $this->product($id); $new = (int) $p['is_featured'] === 1 ? 0 : 1;
        Database::execute('UPDATE products SET is_featured = ? WHERE id = ?', [$new, $id]);
        ActivityLogger::log('product.feature', 'product', $id, $p['code'] . ($new ? ': đặt nổi bật' : ': bỏ nổi bật'), $by);
        return $new === 1;
    }

    /** Xóa mềm: sản phẩm biến mất khỏi website nhưng đơn hàng cũ, sổ kho, đánh giá vẫn nguyên; có thể khôi phục. */
    public function softDelete(int $id, int $by): void
    {
        $p = $this->product($id);
        Database::execute('UPDATE products SET deleted_at = ?, is_featured = 0 WHERE id = ?', [now(), $id]);
        ActivityLogger::log('product.delete', 'product', $id, 'Chuyển vào thùng rác: ' . $p['code'] . ' – ' . $p['name'], $by);
    }

    public function restore(int $id, int $by): void
    {
        $p = $this->product($id, true);
        if ($p['deleted_at'] === null) { return; }
        Database::execute("UPDATE products SET deleted_at = NULL, status = 'draft' WHERE id = ?", [$id]);   // khôi phục về Nháp để không tự bán lại ngoài ý muốn
        ActivityLogger::log('product.restore', 'product', $id, 'Khôi phục: ' . $p['code'] . ' – ' . $p['name'] . ' (về trạng thái Nháp)', $by);
    }

    // ------------------------------------------------------------------ biến thể

    private function priceOrNull(mixed $v, string $label): ?int
    {
        $v = self::digits($v);
        if ($v === null || $v === '') { return null; }
        if (!is_string($v) || !ctype_digit($v) || (int) $v < 1 || (int) $v > self::MAX_PRICE) { throw new CatalogException("$label phải là số nguyên từ 1 đến " . number_format(self::MAX_PRICE, 0, ',', '.') . ' ₫.'); }
        return (int) $v;
    }

    private function intRange(mixed $v, int $min, int $max, string $label): int
    {
        if (!is_scalar($v) || filter_var($v, FILTER_VALIDATE_INT) === false || (int) $v < $min || (int) $v > $max) { throw new CatalogException("$label phải là số nguyên từ $min đến " . number_format($max, 0, ',', '.') . '.'); }
        return (int) $v;
    }

    /** Giá bán sau khi kiểm tra cặp (giá riêng, giá khuyến mãi) của biến thể so với giá gốc của sản phẩm. */
    private function checkVariantPrices(?int $price, ?int $sale, array $product): void
    {
        $base = $price ?? (int) $product['base_price'];
        if ($sale !== null && $sale >= $base) { throw new CatalogException('Giá khuyến mãi của biến thể (' . money($sale) . ') phải nhỏ hơn giá gốc áp dụng (' . money($base) . ').'); }
    }

    /**
     * Tạo hàng loạt biến thể = tổ hợp (size × màu). Tổ hợp đã có thì bỏ qua. Tồn đầu > 0 được ghi vào sổ kho.
     * @return array{created:int, skipped:int}
     */
    public function addVariants(int $pid, mixed $sizeIds, mixed $colorIds, mixed $price, mixed $sale, mixed $stock, mixed $threshold, int $by): array
    {
        $p = $this->product($pid);
        $clean = static fn(mixed $x): array => is_array($x) ? array_values(array_unique(array_filter(array_map(static fn($i) => is_scalar($i) && filter_var($i, FILTER_VALIDATE_INT) !== false ? (int) $i : 0, $x), static fn($i) => $i > 0))) : [];
        $sizeIds = $clean($sizeIds); $colorIds = $clean($colorIds);
        if (!$sizeIds || !$colorIds) { throw new CatalogException('Hãy chọn ít nhất 1 size và 1 màu.'); }
        if (count($sizeIds) * count($colorIds) > self::MAX_COMBOS) { throw new CatalogException('Mỗi lần chỉ tạo tối đa ' . self::MAX_COMBOS . ' biến thể. Hãy chia nhỏ lượt tạo.'); }
        $in = fn(array $ids) => implode(',', array_fill(0, count($ids), '?'));
        $sizes = Database::select('SELECT id, code, name FROM sizes WHERE id IN (' . $in($sizeIds) . ')', $sizeIds);
        $colors = Database::select('SELECT id, code, name FROM colors WHERE id IN (' . $in($colorIds) . ')', $colorIds);
        if (count($sizes) !== count($sizeIds) || count($colors) !== count($colorIds)) { throw new CatalogException('Có size hoặc màu không tồn tại.'); }
        $price = $this->priceOrNull($price, 'Giá riêng'); $sale = $this->priceOrNull($sale, 'Giá khuyến mãi');
        $this->checkVariantPrices($price, $sale, $p);
        $stock = $this->intRange(($stock ?? '') === '' ? 0 : $stock, 0, InventoryService::MAX_QTY, 'Tồn kho ban đầu');
        $threshold = $this->intRange(($threshold ?? '') === '' ? 5 : $threshold, 0, 10000, 'Ngưỡng cảnh báo tồn thấp');

        return Database::transaction(function () use ($p, $pid, $sizes, $colors, $price, $sale, $stock, $threshold, $by) {
            $created = 0; $skipped = 0;
            foreach ($colors as $c) {
                foreach ($sizes as $s) {
                    if ((int) Database::value('SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND size_id = ? AND color_id = ?', [$pid, $s['id'], $c['id']]) > 0) { $skipped++; continue; }
                    $base = substr(preg_replace('/[^A-Z0-9-]/', '', strtoupper($p['code'] . '-' . $c['code'] . '-' . $s['code'])) ?? '', 0, 56); $sku = $base; $i = 2;
                    while ((int) Database::value('SELECT COUNT(*) FROM product_variants WHERE sku = ?', [$sku]) > 0) { $sku = $base . '-' . $i++; }
                    $vid = Database::insert('product_variants', ['product_id' => $pid, 'sku' => $sku, 'size_id' => $s['id'], 'color_id' => $c['id'], 'price' => $price, 'sale_price' => $sale,
                        'stock_qty' => 0, 'low_stock_threshold' => $threshold, 'is_active' => 1]);
                    if ($stock > 0) { (new InventoryService())->receive($vid, $stock, 'Tồn đầu khi tạo biến thể', $by); }
                    $created++;
                }
            }
            if ($created === 0) { throw new CatalogException('Tất cả tổ hợp size + màu đã chọn đều đã tồn tại.'); }
            ActivityLogger::log('variant.create', 'product', $pid, 'Thêm ' . $created . ' biến thể cho ' . $p['code'] . ($skipped ? " (bỏ qua $skipped đã có)" : '') . ($stock > 0 ? ", tồn đầu $stock/biến thể" : ''), $by);
            return ['created' => $created, 'skipped' => $skipped];
        });
    }

    private function variant(int $pid, int $vid): array
    {
        $v = Database::first('SELECT * FROM product_variants WHERE id = ? AND product_id = ?', [$vid, $pid]);
        if (!$v) { throw new CatalogException('Không tìm thấy biến thể của sản phẩm này.'); }
        return $v;
    }

    /** Không cho tắt/xóa biến thể cuối cùng của sản phẩm đang bán (khách sẽ vào trang chi tiết không còn gì để mua). */
    private function guardLastActive(array $p, array $v, string $action): void
    {
        if ($p['status'] === 'active' && (int) $v['is_active'] === 1 && $this->activeVariantCount((int) $p['id'], (int) $v['id']) === 0) {
            throw new CatalogException("Không thể $action biến thể cuối cùng của sản phẩm đang bán. Hãy chuyển sản phẩm sang \"Đang ẩn\" hoặc \"Nháp\" trước.");
        }
    }

    /** Sửa SKU, giá riêng, giá khuyến mãi, ngưỡng cảnh báo, bật/tắt. KHÔNG sửa tồn kho (dùng trang Kho để có sổ kho). */
    public function updateVariant(int $pid, int $vid, array $in, int $by): void
    {
        $p = $this->product($pid); $v = $this->variant($pid, $vid);
        $sku = strtoupper(trim((string) ($in['sku'] ?? '')));
        if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{2,59}$/', $sku)) { throw new CatalogException('SKU chỉ gồm chữ, số, dấu . _ - (3 đến 60 ký tự).'); }
        if ((int) Database::value('SELECT COUNT(*) FROM product_variants WHERE sku = ? AND id <> ?', [$sku, $vid]) > 0) { throw new CatalogException('SKU "' . $sku . '" đã được biến thể khác dùng.'); }
        $price = $this->priceOrNull($in['price'] ?? null, 'Giá riêng'); $sale = $this->priceOrNull($in['sale_price'] ?? null, 'Giá khuyến mãi');
        $this->checkVariantPrices($price, $sale, $p);
        $th = $this->intRange($in['low_stock_threshold'] ?? '', 0, 10000, 'Ngưỡng cảnh báo');
        $active = !empty($in['is_active']) ? 1 : 0;
        if ($active === 0) { $this->guardLastActive($p, $v, 'tắt'); }
        Database::transaction(function () use ($vid, $sku, $price, $sale, $th, $active, $v) {
            Database::update('product_variants', ['sku' => $sku, 'price' => $price, 'sale_price' => $sale, 'low_stock_threshold' => $th, 'is_active' => $active], 'id = ?', [$vid]);
            if ($th !== (int) $v['low_stock_threshold']) { InventoryService::syncAlert($vid, (int) $v['stock_qty'], $th); }
        });
        ActivityLogger::log('variant.update', 'variant', $vid, 'Sửa biến thể ' . $v['sku'] . ($sku !== $v['sku'] ? ' → ' . $sku : ''), $by);
    }

    public function toggleVariant(int $pid, int $vid, int $by): bool
    {
        $p = $this->product($pid); $v = $this->variant($pid, $vid);
        $new = (int) $v['is_active'] === 1 ? 0 : 1;
        if ($new === 0) { $this->guardLastActive($p, $v, 'tắt'); }
        Database::execute('UPDATE product_variants SET is_active = ? WHERE id = ?', [$new, $vid]);
        ActivityLogger::log('variant.toggle', 'variant', $vid, ($new ? 'Bật ' : 'Tắt ') . $v['sku'], $by);
        return $new === 1;
    }

    public function deleteVariant(int $pid, int $vid, int $by): string
    {
        $p = $this->product($pid); $v = $this->variant($pid, $vid);
        if ((int) $v['stock_qty'] > 0) { throw new CatalogException('Biến thể ' . $v['sku'] . ' còn ' . $v['stock_qty'] . ' sản phẩm trong kho. Hãy xuất/điều chỉnh tồn về 0 ở trang Kho, hoặc chỉ cần tắt biến thể.'); }
        if ((int) Database::value('SELECT COUNT(*) FROM order_items WHERE variant_id = ?', [$vid]) > 0) { throw new CatalogException('Biến thể ' . $v['sku'] . ' đã có trong đơn hàng nên không thể xóa (để giữ lịch sử). Hãy tắt biến thể.'); }
        $this->guardLastActive($p, $v, 'xóa');
        Database::execute('DELETE FROM product_variants WHERE id = ?', [$vid]);
        ActivityLogger::log('variant.delete', 'variant', $vid, 'Xóa biến thể ' . $v['sku'] . ' của ' . $p['code'], $by);
        return (string) $v['sku'];
    }

    // ------------------------------------------------------------------ ảnh

    /**
     * Upload nhiều ảnh. Ảnh hợp lệ được lưu, ảnh lỗi được báo lại từng file (không làm hỏng cả lượt).
     * @return array{added:int, errors:string[]}
     */
    public function addImages(int $pid, array $files, mixed $colorId, mixed $alt, int $by): array
    {
        $p = $this->product($pid);
        if (!$files) { throw new CatalogException('Hãy chọn ít nhất 1 ảnh để tải lên.'); }
        $color = null;
        if ($colorId !== null && $colorId !== '' && $colorId !== '0') {
            $color = Database::first('SELECT id, name FROM colors WHERE id = ?', [is_scalar($colorId) ? (int) $colorId : 0]);
            if (!$color) { throw new CatalogException('Màu đã chọn không tồn tại.'); }
        }
        $alt = is_string($alt) ? trim(mb_substr($alt, 0, 200)) : '';
        if ($alt === '') { $alt = $p['name'] . ($color ? ' – ' . $color['name'] : ''); }
        $have = (int) Database::value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$pid]);
        if ($have + count($files) > self::MAX_IMAGES) { throw new CatalogException('Mỗi sản phẩm tối đa ' . self::MAX_IMAGES . ' ảnh (hiện có ' . $have . '). Hãy xóa bớt ảnh cũ.'); }

        $added = 0; $errors = [];
        foreach ($files as $f) {
            $path = null;
            try {
                $path = ImageUploader::store($f, 'products', $p['code'] . ($color ? '-' . slugify($color['name']) : ''));
                Database::transaction(function () use ($pid, $path, $color, $alt) {
                    $max = (int) Database::value('SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = ? FOR UPDATE', [$pid]);
                    $primary = (int) Database::value('SELECT COUNT(*) FROM product_images WHERE product_id = ? AND is_primary = 1', [$pid]) === 0 ? 1 : 0;
                    Database::insert('product_images', ['product_id' => $pid, 'color_id' => $color['id'] ?? null, 'path' => $path, 'alt' => $alt, 'is_primary' => $primary, 'sort_order' => $max + 1]);
                });
                $added++;
            } catch (CatalogException $e) { $errors[] = $e->getMessage(); }
            catch (\Throwable $e) { if ($path) { ImageUploader::discard($path); } throw $e; }
        }
        if ($added > 0) { ActivityLogger::log('image.add', 'product', $pid, "Tải lên $added ảnh cho " . $p['code'], $by); }
        return ['added' => $added, 'errors' => $errors];
    }

    private function image(int $pid, int $iid): array
    {
        $i = Database::first('SELECT * FROM product_images WHERE id = ? AND product_id = ?', [$iid, $pid]);
        if (!$i) { throw new CatalogException('Không tìm thấy ảnh của sản phẩm này.'); }
        return $i;
    }

    public function updateImage(int $pid, int $iid, mixed $alt, mixed $colorId, int $by): void
    {
        $p = $this->product($pid); $this->image($pid, $iid);
        $alt = is_string($alt) ? trim(mb_substr($alt, 0, 200)) : '';
        $color = null;
        if ($colorId !== null && $colorId !== '' && $colorId !== '0') {
            $color = (int) (is_scalar($colorId) ? $colorId : 0);
            if ((int) Database::value('SELECT COUNT(*) FROM colors WHERE id = ?', [$color]) === 0) { throw new CatalogException('Màu đã chọn không tồn tại.'); }
        }
        Database::execute('UPDATE product_images SET alt = ?, color_id = ? WHERE id = ?', [$alt !== '' ? $alt : null, $color, $iid]);
        ActivityLogger::log('image.update', 'product', $pid, 'Sửa thông tin ảnh #' . $iid . ' của ' . $p['code'], $by);
    }

    public function setPrimary(int $pid, int $iid, int $by): void
    {
        $p = $this->product($pid); $this->image($pid, $iid);
        Database::execute('UPDATE product_images SET is_primary = (id = ?) WHERE product_id = ?', [$iid, $pid]);
        ActivityLogger::log('image.primary', 'product', $pid, 'Đặt ảnh #' . $iid . ' làm ảnh chính của ' . $p['code'], $by);
    }

    /** Đổi thứ tự trong cùng nhóm màu (cùng color_id). $dir: 'up' | 'down'. */
    public function moveImage(int $pid, int $iid, string $dir, int $by): void
    {
        if (!in_array($dir, ['up', 'down'], true)) { throw new CatalogException('Hướng di chuyển không hợp lệ.'); }
        $this->product($pid); $img = $this->image($pid, $iid);
        Database::transaction(function () use ($pid, $iid, $dir, $img) {
            // Đánh số lại 1..n để không còn trùng thứ tự rồi mới hoán đổi với ảnh liền kề cùng màu
            $n = 1;
            foreach (Database::select('SELECT id FROM product_images WHERE product_id = ? ORDER BY sort_order, id FOR UPDATE', [$pid]) as $r) { Database::execute('UPDATE product_images SET sort_order = ? WHERE id = ?', [$n++, $r['id']]); }
            $group = Database::select('SELECT id, sort_order FROM product_images WHERE product_id = ? AND color_id <=> ? ORDER BY sort_order, id', [$pid, $img['color_id']]);
            $pos = array_search($iid, array_column($group, 'id'), false);
            $swap = $dir === 'up' ? $pos - 1 : $pos + 1;
            if ($pos === false || !isset($group[$swap])) { return; }
            Database::execute('UPDATE product_images SET sort_order = ? WHERE id = ?', [$group[$swap]['sort_order'], $group[$pos]['id']]);
            Database::execute('UPDATE product_images SET sort_order = ? WHERE id = ?', [$group[$pos]['sort_order'], $group[$swap]['id']]);
        });
    }

    public function deleteImage(int $pid, int $iid, int $by): void
    {
        $p = $this->product($pid); $img = $this->image($pid, $iid);
        Database::transaction(function () use ($pid, $iid, $img) {
            Database::execute('DELETE FROM product_images WHERE id = ?', [$iid]);
            if ((int) $img['is_primary'] === 1) {   // xóa ảnh chính → ảnh đầu tiên còn lại lên làm ảnh chính
                $next = Database::value('SELECT id FROM product_images WHERE product_id = ? ORDER BY sort_order, id LIMIT 1', [$pid]);
                if ($next) { Database::execute('UPDATE product_images SET is_primary = 1 WHERE id = ?', [$next]); }
            }
        });
        ImageUploader::discard($img['path']);
        ActivityLogger::log('image.delete', 'product', $pid, 'Xóa ảnh ' . $img['path'] . ' của ' . $p['code'], $by);
    }

    // ------------------------------------------------------------------ thông số kỹ thuật

    /** Thay toàn bộ thông số bằng danh sách mới (hàng trống bị bỏ qua). */
    public function saveSpecs(int $pid, mixed $keys, mixed $values, int $by): int
    {
        $p = $this->product($pid);
        if (!is_array($keys) || !is_array($values)) { throw new CatalogException('Dữ liệu thông số không hợp lệ.'); }
        $rows = [];
        foreach ($keys as $i => $k) {
            $val = $values[$i] ?? '';
            if (!is_string($k) || !is_string($val)) { throw new CatalogException('Dữ liệu thông số không hợp lệ.'); }
            $k = trim($k); $val = trim($val);
            if ($k === '' && $val === '') { continue; }
            if ($k === '' || $val === '') { throw new CatalogException('Dòng thông số ' . (count($rows) + 1) . ' đang thiếu ' . ($k === '' ? 'tên' : 'giá trị') . '.'); }
            if (mb_strlen($k) > 80 || mb_strlen($val) > 255) { throw new CatalogException('Tên thông số tối đa 80 ký tự, giá trị tối đa 255 ký tự.'); }
            $rows[] = [$k, $val];
        }
        if (count($rows) > self::MAX_SPECS) { throw new CatalogException('Tối đa ' . self::MAX_SPECS . ' dòng thông số.'); }
        Database::transaction(function () use ($pid, $rows) {
            Database::execute('DELETE FROM product_specs WHERE product_id = ?', [$pid]);
            foreach ($rows as $n => [$k, $val]) { Database::insert('product_specs', ['product_id' => $pid, 'spec_key' => $k, 'spec_value' => $val, 'sort_order' => $n + 1]); }
        });
        ActivityLogger::log('product.specs', 'product', $pid, 'Cập nhật ' . count($rows) . ' dòng thông số của ' . $p['code'], $by);
        return count($rows);
    }
}
