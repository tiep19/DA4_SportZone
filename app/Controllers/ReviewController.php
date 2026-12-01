<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\ReviewException;
use App\Services\ReviewService;

/** Bước 10: khách gửi đánh giá từ trang chi tiết sản phẩm. */
final class ReviewController
{
    public function store(Request $r, string $slug): Response
    {
        $product = Database::first('SELECT id FROM products WHERE slug = ?', [$slug]);
        if (!$product) { throw new HttpException(404, 'Không tìm thấy sản phẩm'); }

        $s = static fn(mixed $v): string => is_string($v) ? $v : '';
        try {
            (new ReviewService())->submit((int) auth()->id(), (int) $product['id'], [
                'rating' => $s($r->post('rating')), 'title' => $s($r->post('title')), 'content' => $s($r->post('content')),
            ]);
            toast('success', 'Cảm ơn bạn! Đánh giá sẽ hiển thị sau khi được duyệt.');
        } catch (ReviewException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/products/' . $slug . '#pdReviews');
    }
}
