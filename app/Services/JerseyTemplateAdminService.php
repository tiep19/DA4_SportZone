<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

/** Mẫu áo in: admin tải ảnh áo trắng (chụp phẳng) và chỉnh giá, mô tả, trạng thái. Quyền: printing.manage. */
final class JerseyTemplateAdminService
{
    public const MIN_WIDTH = 600;

    public function all(): array
    {
        return Database::select('SELECT * FROM jersey_templates ORDER BY sort_order, id');
    }

    public function find(int $id): ?array
    {
        return Database::first('SELECT * FROM jersey_templates WHERE id = ?', [$id]);
    }

    public function save(int $id, array $in, ?array $file, int $adminId, ?array $backFile = null): void
    {
        $old = $this->find($id) ?? throw new AdminException('Không tìm thấy mẫu áo.');
        $price = (int) ($in['base_price'] ?? -1);
        if ($price < 0) { throw new AdminException('Giá mẫu không hợp lệ.'); }
        $desc = mb_substr(trim((string) ($in['description'] ?? '')), 0, 255);

        $data = ['base_price' => $price, 'description' => $desc !== '' ? $desc : null, 'is_active' => isset($in['is_active']) ? 1 : 0];
        $new = null; $newBack = null;
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $new = ImageUploader::store($file, 'templates', 'tpl-' . $old['slug'], self::MIN_WIDTH);
            $data['preview_image'] = $new;
        }
        if ($backFile && ($backFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $newBack = ImageUploader::store($backFile, 'templates', 'tpl-back-' . $old['slug'], self::MIN_WIDTH);
            $data['back_image'] = $newBack;
        }
        try {
            Database::update('jersey_templates', $data, 'id = ?', [$id]);
        } catch (\Throwable $e) {
            if ($new) { ImageUploader::discard($new); }
            if ($newBack) { ImageUploader::discard($newBack); }
            throw $e;
        }
        if ($new && !empty($old['preview_image'])) { ImageUploader::discard($old['preview_image']); }
        if ($newBack && !empty($old['back_image'])) { ImageUploader::discard($old['back_image']); }
        ActivityLogger::log('template.updated', 'jersey_template', $id, 'Cập nhật mẫu áo: ' . $old['name'], $adminId);
    }
}
