<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

final class InventoryRepository
{
    public const PER_PAGE = 25;
    public const LEDGER_PER_PAGE = 20;

    private const BASE = 'FROM product_variants v JOIN products p ON p.id = v.product_id JOIN sizes s ON s.id = v.size_id JOIN colors c ON c.id = v.color_id WHERE p.deleted_at IS NULL';

    private static function like(string $q): string { return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%'; }

    /** @param array{q:string,state:string} $f state: '' | out | low | ok */
    public function search(array $f, int $page): array
    {
        $w = ''; $p = [];
        if ($f['q'] !== '') { $l = self::like($f['q']); $w .= ' AND (p.name LIKE ? OR p.code LIKE ? OR v.sku LIKE ?)'; array_push($p, $l, $l, $l); }
        $w .= match ($f['state']) {
            'out' => ' AND v.stock_qty = 0',
            'low' => ' AND v.stock_qty > 0 AND v.stock_qty <= v.low_stock_threshold',
            'ok'  => ' AND v.stock_qty > v.low_stock_threshold',
            default => '',
        };
        $total = (int) Database::value('SELECT COUNT(*) ' . self::BASE . $w, $p);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $items = Database::select(
            'SELECT v.id, v.sku, v.stock_qty, v.low_stock_threshold, v.is_active, p.id AS product_id, p.name, p.code, p.slug, s.name AS size_name, c.name AS color_name ' . self::BASE . $w
            . ' ORDER BY (v.stock_qty = 0) DESC, (v.stock_qty <= v.low_stock_threshold) DESC, v.stock_qty, p.name, v.id LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $p);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function summary(): array
    {
        return Database::first(
            'SELECT COUNT(*) AS total, COALESCE(SUM(v.stock_qty), 0) AS units,
                    COALESCE(SUM(v.stock_qty = 0), 0) AS out_n, COALESCE(SUM(v.stock_qty > 0 AND v.stock_qty <= v.low_stock_threshold), 0) AS low_n ' . self::BASE) ?? [];
    }

    public function variant(int $id): ?array
    {
        return Database::first(
            'SELECT v.id, v.sku, v.stock_qty, v.low_stock_threshold, v.is_active, p.id AS product_id, p.name, p.code, p.slug, s.name AS size_name, c.name AS color_name ' . self::BASE . ' AND v.id = ?', [$id]);
    }

    public function ledger(int $variantId, int $page): array
    {
        $total = (int) Database::value('SELECT COUNT(*) FROM inventory_transactions WHERE variant_id = ?', [$variantId]);
        $pages = max(1, (int) ceil($total / self::LEDGER_PER_PAGE));
        $page = min(max(1, $page), $pages);
        $items = Database::select(
            'SELECT t.*, u.full_name, o.order_code FROM inventory_transactions t LEFT JOIN users u ON u.id = t.created_by
             LEFT JOIN orders o ON t.reference_type = \'order\' AND o.id = t.reference_id
             WHERE t.variant_id = ? ORDER BY t.id DESC LIMIT ' . self::LEDGER_PER_PAGE . ' OFFSET ' . (($page - 1) * self::LEDGER_PER_PAGE), [$variantId]);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
}
