<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Core\Validator;

/** Quản lý banner trang chủ (position = home_hero). Trang chủ chỉ hiện banner đang bật và nằm trong khoảng thời gian hiển thị. */
final class BannerAdminService
{
    public const MAX = 10;
    public const MIN_WIDTH = 1200;

    public function all(): array
    {
        $now = now();
        $rows = Database::select("SELECT * FROM banners WHERE position = 'home_hero' ORDER BY sort_order, id");
        foreach ($rows as &$r) {
            $r['live'] = (int) $r['is_active'] === 1 && ($r['starts_at'] === null || $r['starts_at'] <= $now) && ($r['ends_at'] === null || $r['ends_at'] >= $now);
        }
        return $rows;
    }

    public function find(int $id): ?array { return Database::first("SELECT * FROM banners WHERE id = ? AND position = 'home_hero'", [$id]); }

    /** datetime-local ("2026-12-01T08:30") hoặc rỗng → "Y-m-d H:i:s" | null | false (sai định dạng) */
    private static function dt(mixed $v): string|null|false
    {
        if ($v === null || $v === '') { return null; }
        if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})$/', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[4] > 23 || (int) $m[5] > 59) { return false; }
        return "$m[1]-$m[2]-$m[3] $m[4]:$m[5]:00";
    }

    /** @return array{0: array, 1: array} */
    public function validate(array $in): array
    {
        $in = array_map(static fn($v) => is_string($v) ? trim($v) : $v, $in);
        $v = Validator::make($in, ['title' => 'required|string|min:3|max:150', 'subtitle' => 'nullable|string|max:255', 'button_text' => 'nullable|string|max:40', 'link_url' => 'nullable|string|max:255'],
            ['title' => 'Tiêu đề', 'subtitle' => 'Mô tả ngắn', 'button_text' => 'Chữ trên nút', 'link_url' => 'Đường dẫn']);
        $errors = $v->errors(); $d = $v->validated();
        $link = (string) ($d['link_url'] ?? '');
        // Chỉ nhận đường dẫn nội bộ (/products?sport=...), chặn javascript:, //site-khác và https://site-khác
        if (!isset($errors['link_url']) && $link !== '' && (!preg_match('#^/(?!/)[^\s\\\\<>"\']*$#', $link))) { $errors['link_url'][] = 'Đường dẫn phải bắt đầu bằng một dấu "/" và là trang trong website, ví dụ /products?sport=bong-da.'; }
        $s = self::dt($in['starts_at'] ?? null); $e = self::dt($in['ends_at'] ?? null);
        if ($s === false) { $errors['starts_at'][] = 'Ngày bắt đầu không hợp lệ.'; }
        if ($e === false) { $errors['ends_at'][] = 'Ngày kết thúc không hợp lệ.'; }
        if ($s && $e && $e <= $s) { $errors['ends_at'][] = 'Ngày kết thúc phải sau ngày bắt đầu.'; }
        $d['link_url'] = $link === '' ? null : $link;
        $d['subtitle'] = ($d['subtitle'] ?? '') === '' ? null : $d['subtitle'];
        $d['button_text'] = ($d['button_text'] ?? '') === '' ? null : $d['button_text'];
        $d['starts_at'] = $s ?: null; $d['ends_at'] = $e ?: null;
        $d['is_active'] = !empty($in['is_active']) ? 1 : 0;
        return [$d, $errors];
    }

    public function save(?int $id, array $d, ?array $file, int $by): int
    {
        $old = $id !== null ? ($this->find($id) ?? throw new CatalogException('Không tìm thấy banner.')) : null;
        if ($old === null) {
            if (!$file) { throw new CatalogException('Hãy chọn ảnh cho banner.'); }
            if ((int) Database::value("SELECT COUNT(*) FROM banners WHERE position = 'home_hero'") >= self::MAX) { throw new CatalogException('Tối đa ' . self::MAX . ' banner. Hãy xóa bớt banner cũ.'); }
        }
        $new = $file ? ImageUploader::store($file, 'banners', 'banner', self::MIN_WIDTH) : null;
        if ($new) { $d['image'] = $new; }
        try {
            $id = Database::transaction(function () use ($id, $d) {
                if ($id === null) { $d['position'] = 'home_hero'; $d['sort_order'] = 1 + (int) Database::value("SELECT COALESCE(MAX(sort_order), 0) FROM banners WHERE position = 'home_hero'"); return Database::insert('banners', $d); }
                Database::update('banners', $d, 'id = ?', [$id]); return $id;
            });
        } catch (\Throwable $e) { if ($new) { ImageUploader::discard($new); } throw $e; }
        if ($new && $old) { ImageUploader::discard($old['image']); }
        ActivityLogger::log('banner.' . ($old ? 'update' : 'create'), 'banner', $id, ($old ? 'Sửa' : 'Thêm') . ' banner: ' . $d['title'], $by);
        return $id;
    }

    public function toggle(int $id, int $by): bool
    {
        $b = $this->find($id) ?? throw new CatalogException('Không tìm thấy banner.');
        $new = (int) $b['is_active'] === 1 ? 0 : 1;
        Database::execute('UPDATE banners SET is_active = ? WHERE id = ?', [$new, $id]);
        ActivityLogger::log('banner.toggle', 'banner', $id, ($new ? 'Bật' : 'Tắt') . ' banner: ' . $b['title'], $by);
        return $new === 1;
    }

    public function move(int $id, string $dir): void
    {
        if (!in_array($dir, ['up', 'down'], true)) { throw new CatalogException('Hướng di chuyển không hợp lệ.'); }
        $this->find($id) ?? throw new CatalogException('Không tìm thấy banner.');
        Database::transaction(function () use ($id, $dir) {
            $n = 1; foreach (Database::select("SELECT id FROM banners WHERE position = 'home_hero' ORDER BY sort_order, id FOR UPDATE") as $r) { Database::execute('UPDATE banners SET sort_order = ? WHERE id = ?', [$n++, $r['id']]); }
            $list = Database::select("SELECT id, sort_order FROM banners WHERE position = 'home_hero' ORDER BY sort_order, id");
            $pos = array_search($id, array_column($list, 'id'), false); $sw = $dir === 'up' ? $pos - 1 : $pos + 1;
            if ($pos === false || !isset($list[$sw])) { return; }
            Database::execute('UPDATE banners SET sort_order = ? WHERE id = ?', [$list[$sw]['sort_order'], $list[$pos]['id']]);
            Database::execute('UPDATE banners SET sort_order = ? WHERE id = ?', [$list[$pos]['sort_order'], $list[$sw]['id']]);
        });
    }

    public function delete(int $id, int $by): string
    {
        $b = $this->find($id) ?? throw new CatalogException('Không tìm thấy banner.');
        Database::execute('DELETE FROM banners WHERE id = ?', [$id]);
        ImageUploader::discard($b['image']);
        ActivityLogger::log('banner.delete', 'banner', $id, 'Xóa banner: ' . $b['title'], $by);
        return (string) $b['title'];
    }
}
