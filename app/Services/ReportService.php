<?php
declare(strict_types=1);
namespace App\Services;

use App\Repositories\ReportRepository;

/** Bước 11: báo cáo tổng hợp và xuất CSV (UTF-8 có BOM để Excel đọc đúng tiếng Việt). */
final class ReportService
{
    private ReportRepository $repo;

    public function __construct(?ReportRepository $repo = null)
    {
        $this->repo = $repo ?? new ReportRepository();
    }

    /** Chuẩn hóa khoảng ngày từ tham số URL. Mặc định: đầu tháng đến hôm nay. */
    public static function parseRange(mixed $from, mixed $to): array
    {
        $d = static function (mixed $v): ?\DateTimeImmutable {
            if (!is_string($v) || $v === '') { return null; }
            $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            return $dt && $dt->format('Y-m-d') === $v ? $dt : null;
        };
        $today = new \DateTimeImmutable('today');
        $f = $d($from) ?? $today->modify('first day of this month');
        $t = $d($to) ?? $today;
        if ($f > $t) { [$f, $t] = [$t, $f]; }
        return [
            'from' => $f->format('Y-m-d'), 'to' => $t->format('Y-m-d'),
            'startSql' => $f->format('Y-m-d') . ' 00:00:00', 'endSql' => $t->format('Y-m-d') . ' 23:59:59',
        ];
    }

    public function overview(array $range): array
    {
        $s = $this->repo->summary($range['startSql'], $range['endSql']);
        $orders = (int) ($s['orders'] ?? 0);
        $delivered = (int) ($s['delivered'] ?? 0);
        return [
            'orders' => $orders,
            'revenue' => (float) ($s['revenue'] ?? 0),
            'delivered' => $delivered,
            'cancelled' => (int) ($s['cancelled'] ?? 0),
            'paid_amount' => (float) ($s['paid_amount'] ?? 0),
            'buyers' => (int) ($s['buyers'] ?? 0),
            'avg_order' => $delivered > 0 ? (float) ($s['revenue'] ?? 0) / $delivered : 0.0,
            'statuses' => $this->repo->statusCounts($range['startSql'], $range['endSql']),
            'top' => $this->repo->topProducts($range['startSql'], $range['endSql']),
        ];
    }

    public function ordersCsv(array $range): string
    {
        $rows = array_map(static fn(array $r) => [
            $r['order_code'], $r['placed_at'], $r['customer_name'], $r['customer_email'], $r['customer_phone'],
            $r['status'], $r['payment_status'], $r['subtotal'], $r['shipping_fee'], $r['discount_amount'],
            $r['total'], $r['coupon_code'], $r['ship_province_name'],
        ], $this->repo->ordersForExport($range['startSql'], $range['endSql']));
        return self::csv(['Mã đơn', 'Ngày đặt', 'Khách hàng', 'Email', 'Điện thoại', 'Trạng thái', 'Thanh toán',
            'Tạm tính', 'Phí ship', 'Giảm giá', 'Tổng', 'Mã giảm giá', 'Tỉnh/TP'], $rows);
    }

    public function stockCsv(): string
    {
        $rows = array_map(static fn(array $r) => [
            $r['product_name'], $r['sku'], $r['size_name'], $r['color_name'],
            $r['stock_qty'], $r['low_stock_threshold'], (int) $r['is_active'] === 1 ? 'Có' : 'Không',
        ], $this->repo->stockForExport());
        return self::csv(['Sản phẩm', 'SKU', 'Size', 'Màu', 'Tồn kho', 'Ngưỡng cảnh báo', 'Đang bán'], $rows);
    }

    /** Chống CSV injection: ô chữ bắt đầu bằng = + - @ được thêm dấu ' phía trước. Số giữ nguyên. */
    public static function csvCell(mixed $v): string
    {
        $s = $v === null ? '' : (string) $v;
        if ($s !== '' && !is_numeric($s) && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $s = "'" . $s;
        }
        return '"' . str_replace('"', '""', $s) . '"';
    }

    public static function csv(array $header, array $rows): string
    {
        $out = "\xEF\xBB\xBF" . implode(',', array_map([self::class, 'csvCell'], $header)) . "\r\n";
        foreach ($rows as $r) {
            $out .= implode(',', array_map([self::class, 'csvCell'], $r)) . "\r\n";
        }
        return $out;
    }
}
