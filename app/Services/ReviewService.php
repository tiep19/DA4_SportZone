<?php
declare(strict_types=1);
namespace App\Services;

use App\Repositories\ReviewRepository;
use App\Services\ActivityLogger;

/**
 * Bước 10: đánh giá sản phẩm.
 *  - Khách: chỉ đánh giá khi có đơn đã giao chứa sản phẩm; mỗi sản phẩm một đánh giá; chờ admin duyệt.
 *  - Admin: duyệt (hiển thị) hoặc ẩn; phản hồi đánh giá. Điểm trung bình được đồng bộ sau mỗi lần duyệt.
 */
final class ReviewService
{
    public const MIN_CONTENT = 10;
    public const MAX_CONTENT = 2000;
    public const MAX_TITLE = 150;

    private ReviewRepository $repo;

    public function __construct(?ReviewRepository $repo = null)
    {
        $this->repo = $repo ?? new ReviewRepository();
    }

    public function submit(int $userId, int $productId, array $in): int
    {
        if ($this->repo->findByUserProduct($userId, $productId)) {
            throw new ReviewException('Bạn đã đánh giá sản phẩm này rồi.');
        }
        $order = $this->repo->deliveredOrderFor($userId, $productId);
        if (!$order) {
            throw new ReviewException('Chỉ khách đã nhận hàng mới có thể đánh giá sản phẩm này.');
        }
        $rating = (int) ($in['rating'] ?? 0);
        if ($rating < 1 || $rating > 5) {
            throw new ReviewException('Vui lòng chọn số sao từ 1 đến 5.');
        }
        $title = mb_substr(trim((string) ($in['title'] ?? '')), 0, self::MAX_TITLE);
        $content = trim((string) ($in['content'] ?? ''));
        if (mb_strlen($content) < self::MIN_CONTENT) {
            throw new ReviewException('Nội dung đánh giá cần ít nhất ' . self::MIN_CONTENT . ' ký tự.');
        }
        $content = mb_substr($content, 0, self::MAX_CONTENT);

        $id = $this->repo->create([
            'product_id' => $productId, 'user_id' => $userId, 'order_id' => (int) $order['id'],
            'rating' => $rating, 'title' => $title !== '' ? $title : null, 'content' => $content,
            'status' => 'pending',
        ]);
        ActivityLogger::log('review.submitted', 'review', $id, 'Gửi đánh giá ' . $rating . ' sao', $userId);
        return $id;
    }

    public function moderate(int $id, string $action, int $adminId): void
    {
        $rv = $this->repo->find($id);
        if (!$rv) { throw new ReviewException('Không tìm thấy đánh giá.'); }
        $status = match ($action) {
            'approve' => 'approved',
            'reject' => 'rejected',
            default => throw new ReviewException('Thao tác không hợp lệ.'),
        };
        $this->repo->updateFields($id, ['status' => $status]);
        $this->repo->refreshRating((int) $rv['product_id']);
        ActivityLogger::log('review.' . $status, 'review', $id, 'Đánh giá ' . $rv['rating'] . ' sao', $adminId);
    }

    public function reply(int $id, string $text, int $adminId): void
    {
        if (!$this->repo->find($id)) { throw new ReviewException('Không tìm thấy đánh giá.'); }
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 1000) {
            throw new ReviewException('Nội dung phản hồi cần từ 1 đến 1000 ký tự.');
        }
        $this->repo->updateFields($id, ['admin_reply' => $text, 'replied_by' => $adminId, 'replied_at' => now()]);
        ActivityLogger::log('review.replied', 'review', $id, 'Phản hồi đánh giá', $adminId);
    }
}
