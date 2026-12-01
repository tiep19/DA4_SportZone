<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

/** Bước 10: truy vấn đổi trả (return_requests) và bảo hành (warranty_requests). */
final class AfterSalesRepository
{
    public const PER_PAGE = 20;
    public const RETURN_REASONS = ['Sản phẩm lỗi hoặc hư hỏng', 'Giao sai sản phẩm', 'Sai size', 'Không đúng mô tả', 'Khác'];
    public const RETURN_STATUSES = ['requested' => 'Chờ xử lý', 'approved' => 'Đã duyệt', 'completed' => 'Hoàn tất', 'rejected' => 'Từ chối'];
    public const WARRANTY_STATUSES = ['requested' => 'Chờ tiếp nhận', 'accepted' => 'Đã tiếp nhận', 'completed' => 'Hoàn tất', 'rejected' => 'Từ chối'];

    public function userOrders(int $uid): array
    {
        return Database::select('SELECT id, order_code, status, total, placed_at FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$uid]);
    }

    public function userOrder(int $uid, int $orderId): ?array
    {
        return Database::first('SELECT * FROM orders WHERE id = ? AND user_id = ?', [$orderId, $uid]);
    }

    public function items(int $orderId): array
    {
        return Database::select('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$orderId]);
    }

    public function item(int $orderId, int $itemId): ?array
    {
        return Database::first('SELECT * FROM order_items WHERE id = ? AND order_id = ?', [$itemId, $orderId]);
    }

    /** Thời điểm chuyển sang "đã giao" (lấy từ lịch sử trạng thái). */
    public function deliveredAt(int $orderId): ?string
    {
        $v = Database::value("SELECT MAX(created_at) FROM order_status_history WHERE order_id = ? AND to_status = 'delivered'", [$orderId]);
        return $v ? (string) $v : null;
    }

    public function returnsOf(int $orderId): array
    {
        return Database::select('SELECT * FROM return_requests WHERE order_id = ? ORDER BY id DESC', [$orderId]);
    }

    public function warrantiesOf(int $orderId): array
    {
        return Database::select(
            'SELECT w.*, oi.product_name, oi.sku FROM warranty_requests w JOIN order_items oi ON oi.id = w.order_item_id
             WHERE oi.order_id = ? ORDER BY w.id DESC', [$orderId]);
    }

    public function openWarrantyFor(int $itemId): bool
    {
        return (bool) Database::value("SELECT COUNT(*) FROM warranty_requests WHERE order_item_id = ? AND status IN ('requested','accepted')", [$itemId]);
    }

    public function openReturnFor(int $orderId): bool
    {
        return (bool) Database::value("SELECT COUNT(*) FROM return_requests WHERE order_id = ? AND status IN ('requested','approved')", [$orderId]);
    }

    public function createReturn(array $data): int { return Database::insert('return_requests', $data); }
    public function createWarranty(array $data): int { return Database::insert('warranty_requests', $data); }

    public function findReturn(int $id): ?array
    {
        return Database::first('SELECT r.*, o.order_code FROM return_requests r JOIN orders o ON o.id = r.order_id WHERE r.id = ?', [$id]);
    }

    public function findWarranty(int $id): ?array
    {
        return Database::first(
            'SELECT w.*, oi.product_name, oi.sku, o.order_code FROM warranty_requests w
             JOIN order_items oi ON oi.id = w.order_item_id JOIN orders o ON o.id = oi.order_id WHERE w.id = ?', [$id]);
    }

    public function updateReturn(int $id, array $data): void { Database::update('return_requests', $data, 'id = ?', [$id]); }
    public function updateWarranty(int $id, array $data): void { Database::update('warranty_requests', $data, 'id = ?', [$id]); }

    /** Danh sách cho admin. $type: returns | warranty; $status: '' = tất cả. */
    public function search(string $type, string $status, int $page): array
    {
        $table = $type === 'warranty' ? 'warranty_requests' : 'return_requests';
        $p = []; $where = '1=1';
        if ($status !== '') { $where = 't.status = ?'; $p[] = $status; }
        $join = $type === 'warranty'
            ? 'JOIN order_items oi ON oi.id = t.order_item_id JOIN orders o ON o.id = oi.order_id'
            : 'JOIN orders o ON o.id = t.order_id';
        $total = (int) Database::value("SELECT COUNT(*) FROM $table t $join WHERE $where", $p);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $cols = $type === 'warranty' ? 't.*, oi.product_name, oi.sku, o.order_code' : 't.*, o.order_code';
        $items = Database::select(
            "SELECT $cols FROM $table t $join WHERE $where ORDER BY t.id DESC
             LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $p);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function statusCounts(string $type): array
    {
        $table = $type === 'warranty' ? 'warranty_requests' : 'return_requests';
        return array_column(Database::select("SELECT status, COUNT(*) AS n FROM $table GROUP BY status"), 'n', 'status');
    }
}
