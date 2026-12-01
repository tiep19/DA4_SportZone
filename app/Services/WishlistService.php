<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Repositories\WishlistRepository;

/** Bước 10: bật/tắt yêu thích. Trả về true nếu sau thao tác sản phẩm nằm trong danh sách. */
final class WishlistService
{
    private static ?array $wishedCache = null;

    /** Mã sản phẩm mà khách hiện tại đã yêu thích (một truy vấn cho cả trang). */
    public static function wishedIds(): array
    {
        if (self::$wishedCache !== null) { return self::$wishedCache; }
        $uid = (int) (auth()->id() ?? 0);
        self::$wishedCache = $uid > 0
            ? array_map('intval', array_column(Database::select('SELECT product_id FROM wishlists WHERE user_id = ?', [$uid]), 'product_id'))
            : [];
        return self::$wishedCache;
    }

    private WishlistRepository $repo;

    public function __construct(?WishlistRepository $repo = null)
    {
        $this->repo = $repo ?? new WishlistRepository();
    }

    public function toggle(int $uid, int $productId): bool
    {
        if ($this->repo->has($uid, $productId)) {
            $this->repo->remove($uid, $productId);
            return false;
        }
        $this->repo->add($uid, $productId);
        ActivityLogger::log('wishlist.added', 'product', $productId, 'Thêm vào yêu thích', $uid);
        return true;
    }

    public function isWished(int $uid, int $productId): bool
    {
        return $this->repo->has($uid, $productId);
    }

    public function listFor(int $uid): array
    {
        return $this->repo->listFor($uid);
    }
}
