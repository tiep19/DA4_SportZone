<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\ReviewRepository;
use App\Services\ReviewException;
use App\Services\ReviewService;

/** Bước 10: admin kiểm duyệt và phản hồi đánh giá. Quyền kiểm tra ở route: reviews.moderate. */
final class ReviewController
{
    private ReviewRepository $repo;
    private ReviewService $svc;

    public function __construct()
    {
        $this->repo = new ReviewRepository();
        $this->svc = new ReviewService($this->repo);
    }

    public function index(Request $r): string
    {
        $status = is_string($v = $r->query('status', '')) ? $v : '';
        $f = ['status' => in_array($status, ['pending', 'approved', 'rejected'], true) ? $status : ''];
        $page = filter_var($r->query('page', 1), FILTER_VALIDATE_INT) ?: 1;
        return view('admin/reviews/index', [
            'title' => 'Đánh giá sản phẩm', 'f' => $f, 'res' => $this->repo->search($f, $page),
            'counts' => $this->repo->statusCounts(),
        ], 'layouts/admin');
    }

    public function moderate(Request $r, string $id): Response
    {
        $action = is_string($v = $r->post('action')) ? $v : '';
        try {
            $this->svc->moderate((int) $id, $action, (int) auth()->id());
            toast('success', $action === 'approve' ? 'Đã hiển thị đánh giá.' : 'Đã ẩn đánh giá.');
        } catch (ReviewException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/admin/reviews');
    }

    public function reply(Request $r, string $id): Response
    {
        $text = is_string($v = $r->post('reply')) ? $v : '';
        try {
            $this->svc->reply((int) $id, $text, (int) auth()->id());
            toast('success', 'Đã lưu phản hồi.');
        } catch (ReviewException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/admin/reviews');
    }
}
