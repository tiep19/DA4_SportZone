<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

final class OrderRepository
{
    public const PER_PAGE = 20;

    /** Escape ký tự đặc biệt của LIKE để "%" và "_" người dùng gõ vào chỉ là chữ thường. */
    private static function like(string $q): string { return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%'; }

    /** @param array{status:string,pay:string,q:string,from:string,to:string} $f (đã được Controller làm sạch) */
    public function search(array $f, int $page): array
    {
        [$where, $p] = $this->where($f);
        $total = (int) Database::value("SELECT COUNT(*) FROM orders o WHERE $where", $p);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $items = Database::select(
            "SELECT o.id, o.order_code, o.customer_name, o.customer_phone, o.total, o.status, o.payment_status, o.placed_at,
                    (SELECT COALESCE(SUM(i.quantity), 0) FROM order_items i WHERE i.order_id = o.id) AS qty
             FROM orders o WHERE $where ORDER BY o.placed_at DESC, o.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $p);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    private function where(array $f): array
    {
        $w = ['1=1']; $p = [];
        if ($f['status'] !== '') { $w[] = 'o.status = ?'; $p[] = $f['status']; }
        if ($f['pay'] !== '') { $w[] = 'o.payment_status = ?'; $p[] = $f['pay']; }
        if ($f['q'] !== '') {
            $l = self::like($f['q']);
            $w[] = '(o.order_code LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ? OR o.customer_email LIKE ?)';
            array_push($p, $l, $l, $l, $l);
        }
        if ($f['from'] !== '') { $w[] = 'o.placed_at >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
        if ($f['to'] !== '') { $w[] = 'o.placed_at <= ?'; $p[] = $f['to'] . ' 23:59:59'; }
        return [implode(' AND ', $w), $p];
    }

    public function statusCounts(): array { return array_column(Database::select('SELECT status, COUNT(*) AS n FROM orders GROUP BY status'), 'n', 'status'); }

    public function find(int $id): ?array
    {
        return Database::first(
            'SELECT o.*, sm.name AS ship_name, pm.name AS pay_name, u.full_name AS account_name
             FROM orders o LEFT JOIN shipping_methods sm ON sm.id = o.shipping_method_id LEFT JOIN payment_methods pm ON pm.id = o.payment_method_id
             LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$id]);
    }

    public function items(int $id): array { return Database::select('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id]); }

    public function history(int $id): array
    {
        return Database::select('SELECT h.*, u.full_name FROM order_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.order_id = ? ORDER BY h.id', [$id]);
    }

    public function payments(int $id): array { return Database::select('SELECT * FROM payments WHERE order_id = ? ORDER BY id', [$id]); }
}
