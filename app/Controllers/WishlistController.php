<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\WishlistService;

/** Bước 10: khách bật/tắt yêu thích và xem danh sách. */
final class WishlistController
{
    public function toggle(Request $r, string $slug): Response
    {
        $product = Database::first('SELECT id FROM products WHERE slug = ?', [$slug]);
        if (!$product) { throw new HttpException(404, 'Không tìm thấy sản phẩm'); }
        $on = (new WishlistService())->toggle((int) auth()->id(), (int) $product['id']);
        toast('success', $on ? 'Đã thêm vào danh sách yêu thích.' : 'Đã bỏ khỏi danh sách yêu thích.');
        return back('/products/' . $slug);
    }

    public function index(Request $r): string
    {
        return view('account/wishlist', [
            'title' => 'Sản phẩm yêu thích',
            'items' => (new WishlistService())->listFor((int) auth()->id()),
        ]);
    }
}
