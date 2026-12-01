<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

/** Bước 10: danh sách yêu thích (bảng wishlists, khóa chính user_id + product_id). */
final class WishlistRepository
{
    public function has(int $uid, int $productId): bool
    {
        return (bool) Database::value('SELECT COUNT(*) FROM wishlists WHERE user_id = ? AND product_id = ?', [$uid, $productId]);
    }

    public function add(int $uid, int $productId): void
    {
        Database::execute('INSERT IGNORE INTO wishlists (user_id, product_id) VALUES (?, ?)', [$uid, $productId]);
    }

    public function remove(int $uid, int $productId): void
    {
        Database::execute('DELETE FROM wishlists WHERE user_id = ? AND product_id = ?', [$uid, $productId]);
    }

    public function listFor(int $uid): array
    {
        return Database::select(
            "SELECT p.id, p.name, p.slug, p.base_price, p.sale_price,
                    (SELECT pi.path FROM product_images pi WHERE pi.product_id = p.id
                     ORDER BY pi.is_primary DESC, pi.sort_order, pi.id LIMIT 1) AS image
             FROM wishlists w JOIN products p ON p.id = w.product_id
             WHERE w.user_id = ? ORDER BY w.created_at DESC",
            [$uid]
        );
    }
}
