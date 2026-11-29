<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Request;

final class DashboardController
{
    public function index(Request $r): string
    {
        $d = ['title' => 'Dashboard'];
        $statusRows = Database::select('SELECT status, COUNT(*) AS n FROM orders GROUP BY status');
        $byStatus = array_column($statusRows, 'n', 'status');
        $d['totals'] = [
            'orders'     => array_sum($byStatus),
            'processing' => ($byStatus['pending'] ?? 0) + ($byStatus['confirmed'] ?? 0) + ($byStatus['processing'] ?? 0) + ($byStatus['shipping'] ?? 0),
            'delivered'  => $byStatus['delivered'] ?? 0,
            'customers'  => (int) Database::value("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'customer' AND u.deleted_at IS NULL"),
            'products'   => (int) Database::value("SELECT COUNT(*) FROM products WHERE deleted_at IS NULL"),
            'low_stock'  => (int) Database::value("SELECT COUNT(*) FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.deleted_at IS NULL AND v.is_active = 1 AND v.stock_qty <= v.low_stock_threshold"),
        ];
        $d['byStatus'] = $byStatus;
        // Chỉ người có quyền xem báo cáo mới thấy số liệu doanh thu
        if (can('reports.view')) {
            $d['revenue_total'] = (float) Database::value("SELECT COALESCE(SUM(total), 0) FROM orders WHERE status = 'delivered'");
            $d['revenue_30'] = (float) Database::value("SELECT COALESCE(SUM(total), 0) FROM orders WHERE status = 'delivered' AND placed_at >= ?", [date('Y-m-d', strtotime('-29 days'))]);
            $rows = Database::select("SELECT DATE(placed_at) AS d, SUM(total) AS revenue FROM orders WHERE status = 'delivered' AND placed_at >= ? GROUP BY DATE(placed_at)", [date('Y-m-d', strtotime('-29 days'))]);
            $map = array_column($rows, 'revenue', 'd');
            $labels = []; $values = [];
            for ($i = 29; $i >= 0; $i--) { $day = date('Y-m-d', strtotime("-$i days")); $labels[] = date('d/m', strtotime($day)); $values[] = (float) ($map[$day] ?? 0); }
            $d['chart_revenue'] = ['labels' => $labels, 'values' => $values];
            $d['top_products'] = Database::select("SELECT p.name, p.code, p.sold_count FROM products p WHERE p.deleted_at IS NULL ORDER BY p.sold_count DESC LIMIT 5");
        }
        if (can('orders.view')) {
            $d['latest_orders'] = Database::select('SELECT order_code, customer_name, total, status, placed_at FROM orders ORDER BY placed_at DESC LIMIT 6');
        }
        if (can('inventory.view')) {
            $d['low_variants'] = Database::select("SELECT v.sku, v.stock_qty, p.name FROM product_variants v JOIN products p ON p.id = v.product_id
                WHERE p.deleted_at IS NULL AND v.is_active = 1 AND v.stock_qty <= v.low_stock_threshold ORDER BY v.stock_qty ASC, p.name LIMIT 6");
        }
        return view('admin/dashboard', $d, 'layouts/admin');
    }
}
