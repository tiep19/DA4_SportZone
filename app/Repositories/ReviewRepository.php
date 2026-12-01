<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

/** Bước 10: truy vấn đánh giá sản phẩm (bảng product_reviews). */
final class ReviewRepository
{
    public const PER_PAGE = 20;

    /** Đơn đã giao của khách có chứa sản phẩm này (bằng chứng đã mua), đơn mới nhất trước. */
    public function deliveredOrderFor(int $userId, int $productId): ?array
    {
        return Database::first(
            "SELECT o.id, o.order_code FROM orders o JOIN order_items oi ON oi.order_id = o.id
             WHERE o.user_id = ? AND o.status = 'delivered' AND oi.product_id = ?
             ORDER BY o.id DESC LIMIT 1",
            [$userId, $productId]
        );
    }

    public function findByUserProduct(int $userId, int $productId): ?array
    {
        return Database::first('SELECT * FROM product_reviews WHERE user_id = ? AND product_id = ?', [$userId, $productId]);
    }

    public function create(array $data): int
    {
        return Database::insert('product_reviews', $data);
    }

    public function find(int $id): ?array
    {
        return Database::first(
            "SELECT r.*, u.full_name, p.name AS product_name, p.slug AS product_slug
             FROM product_reviews r JOIN users u ON u.id = r.user_id JOIN products p ON p.id = r.product_id
             WHERE r.id = ?",
            [$id]
        );
    }

    public function updateFields(int $id, array $data): void
    {
        Database::update('product_reviews', $data, 'id = ?', [$id]);
    }

    /** Đồng bộ điểm trung bình và số đánh giá đã duyệt vào sản phẩm (cột rating_avg, rating_count). */
    public function refreshRating(int $productId): void
    {
        Database::execute(
            "UPDATE products p SET
               rating_count = (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.id AND r.status = 'approved'),
               rating_avg = COALESCE((SELECT ROUND(AVG(r.rating), 2) FROM product_reviews r WHERE r.product_id = p.id AND r.status = 'approved'), 0)
             WHERE p.id = ?",
            [$productId]
        );
    }

    /** Danh sách cho admin. $f: status ('' = tất cả). */
    public function search(array $f, int $page): array
    {
        $w = ['1=1']; $p = [];
        if ($f['status'] !== '') { $w[] = 'r.status = ?'; $p[] = $f['status']; }
        $where = implode(' AND ', $w);
        $total = (int) Database::value("SELECT COUNT(*) FROM product_reviews r WHERE $where", $p);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $items = Database::select(
            "SELECT r.*, u.full_name, p.name AS product_name, p.slug AS product_slug
             FROM product_reviews r JOIN users u ON u.id = r.user_id JOIN products p ON p.id = r.product_id
             WHERE $where ORDER BY r.created_at DESC, r.id DESC
             LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $p
        );
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function statusCounts(): array
    {
        return array_column(Database::select('SELECT status, COUNT(*) AS n FROM product_reviews GROUP BY status'), 'n', 'status');
    }
}
