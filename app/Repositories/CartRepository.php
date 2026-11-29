<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

/** Truy vấn SQL cho giỏ hàng (chỉ prepared statements). Giỏ của khách vãng lai gắn session_key, giỏ của thành viên gắn user_id. */
final class CartRepository
{
    public function findByUser(int $userId): ?array
    {
        return Database::first('SELECT * FROM carts WHERE user_id = ?', [$userId]);
    }

    public function findBySession(string $key): ?array
    {
        return Database::first('SELECT * FROM carts WHERE session_key = ? AND user_id IS NULL', [$key]);
    }

    public function find(int $id): ?array
    {
        return Database::first('SELECT * FROM carts WHERE id = ?', [$id]);
    }

    public function create(?int $userId, ?string $sessionKey): array
    {
        $id = Database::insert('carts', ['user_id' => $userId, 'session_key' => $sessionKey]);
        return $this->find($id) ?? [];
    }

    /** Biến giỏ khách thành giỏ của thành viên (khi thành viên chưa có giỏ). */
    public function attachToUser(int $cartId, int $userId): void
    {
        Database::update('carts', ['user_id' => $userId, 'session_key' => null], 'id = ?', [$cartId]);
    }

    public function delete(int $cartId): void { Database::execute('DELETE FROM carts WHERE id = ?', [$cartId]); }

    public function setCoupon(int $cartId, ?string $code): void
    {
        Database::update('carts', ['coupon_code' => $code], 'id = ?', [$cartId]);
    }

    public function count(int $cartId): int
    {
        return (int) Database::value('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE cart_id = ?', [$cartId]);
    }

    public function quantityOf(int $cartId, int $variantId): int
    {
        return (int) Database::value('SELECT quantity FROM cart_items WHERE cart_id = ? AND variant_id = ?', [$cartId, $variantId]);
    }

    public function item(int $cartId, int $itemId): ?array
    {
        return Database::first('SELECT * FROM cart_items WHERE id = ? AND cart_id = ?', [$itemId, $cartId]);
    }

    /** Thêm biến thể vào giỏ; nếu đã có thì đặt số lượng mới (đã được Service tính và kiểm tra tồn kho). */
    public function setQuantityForVariant(int $cartId, int $variantId, int $qty): void
    {
        Database::execute(
            'INSERT INTO cart_items (cart_id, variant_id, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)',
            [$cartId, $variantId, $qty]);
        Database::execute('UPDATE carts SET updated_at = NOW() WHERE id = ?', [$cartId]);
    }

    public function setQuantity(int $itemId, int $qty): void { Database::update('cart_items', ['quantity' => $qty], 'id = ?', [$itemId]); }

    public function remove(int $cartId, int $itemId): int
    {
        return Database::execute('DELETE FROM cart_items WHERE id = ? AND cart_id = ?', [$itemId, $cartId]);
    }

    public function clear(int $cartId): void { Database::execute('DELETE FROM cart_items WHERE cart_id = ?', [$cartId]); }

    /** Các dòng giỏ kèm thông tin sản phẩm/biến thể để hiển thị và tính tiền (giá luôn lấy từ DB). */
    public function lines(int $cartId): array
    {
        return Database::select(
            "SELECT ci.id AS item_id, ci.variant_id, ci.quantity,
                    v.sku, v.price AS v_price, v.sale_price AS v_sale, v.stock_qty, v.is_active AS v_active, v.low_stock_threshold,
                    p.id AS product_id, p.name, p.slug, p.base_price, p.sale_price AS p_sale, p.status AS p_status, p.deleted_at AS p_deleted,
                    s.name AS size_name, c.name AS color_name,
                    COALESCE(
                      (SELECT i.path FROM product_images i WHERE i.product_id = p.id AND i.color_id = v.color_id ORDER BY i.is_primary DESC, i.sort_order LIMIT 1),
                      (SELECT i.path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_primary DESC, i.sort_order LIMIT 1)) AS image
             FROM cart_items ci
             JOIN product_variants v ON v.id = ci.variant_id
             JOIN products p ON p.id = v.product_id
             JOIN sizes s ON s.id = v.size_id
             JOIN colors c ON c.id = v.color_id
             WHERE ci.cart_id = ? ORDER BY ci.id", [$cartId]);
    }

    /** Thông tin biến thể để kiểm tra khi thêm vào giỏ. */
    public function variant(int $variantId): ?array
    {
        return Database::first(
            "SELECT v.id, v.stock_qty, v.is_active, p.name, p.status AS p_status, p.deleted_at AS p_deleted
             FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ?", [$variantId]);
    }
}
