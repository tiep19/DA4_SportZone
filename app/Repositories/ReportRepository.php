<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

/** Bước 11: truy vấn số liệu báo cáo và dữ liệu xuất CSV. Mọi truy vấn nhận khoảng thời gian [$from, $to] (đã có giờ). */
final class ReportRepository
{
    public const EXPORT_LIMIT = 20000;

    public function summary(string $from, string $to): array
    {
        return Database::first(
            "SELECT COUNT(*) AS orders,
                    COALESCE(SUM(CASE WHEN status = 'delivered' THEN total ELSE 0 END), 0) AS revenue,
                    COALESCE(SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END), 0) AS delivered,
                    COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled,
                    COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total ELSE 0 END), 0) AS paid_amount,
                    COUNT(DISTINCT user_id) AS buyers
             FROM orders WHERE placed_at BETWEEN ? AND ?",
            [$from, $to]
        ) ?? [];
    }

    public function statusCounts(string $from, string $to): array
    {
        return array_column(Database::select(
            'SELECT status, COUNT(*) AS n FROM orders WHERE placed_at BETWEEN ? AND ? GROUP BY status', [$from, $to]), 'n', 'status');
    }

    /** Sản phẩm bán chạy trong khoảng thời gian (không tính đơn đã hủy). */
    public function topProducts(string $from, string $to, int $limit = 10): array
    {
        return Database::select(
            "SELECT oi.product_name, oi.sku, SUM(oi.quantity) AS qty, SUM(oi.line_total) AS amount
             FROM order_items oi JOIN orders o ON o.id = oi.order_id
             WHERE o.placed_at BETWEEN ? AND ? AND o.status <> 'cancelled'
             GROUP BY oi.sku, oi.product_name
             ORDER BY qty DESC, amount DESC
             LIMIT " . max(1, $limit),
            [$from, $to]
        );
    }

    public function ordersForExport(string $from, string $to): array
    {
        return Database::select(
            "SELECT order_code, placed_at, customer_name, customer_email, customer_phone, status, payment_status,
                    subtotal, shipping_fee, discount_amount, total, coupon_code, ship_province_name
             FROM orders WHERE placed_at BETWEEN ? AND ? ORDER BY placed_at LIMIT " . self::EXPORT_LIMIT,
            [$from, $to]
        );
    }

    public function stockForExport(): array
    {
        return Database::select(
            "SELECT p.name AS product_name, v.sku, s.name AS size_name, c.name AS color_name,
                    v.stock_qty, v.low_stock_threshold, v.is_active
             FROM product_variants v
             JOIN products p ON p.id = v.product_id
             JOIN sizes s ON s.id = v.size_id
             JOIN colors c ON c.id = v.color_id
             ORDER BY p.name, v.sku LIMIT " . self::EXPORT_LIMIT
        );
    }
}
