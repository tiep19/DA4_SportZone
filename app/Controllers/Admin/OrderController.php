<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\OrderRepository;
use App\Services\OrderException;
use App\Services\OrderService;

/** Bước 8: quản lý đơn hàng. Quyền kiểm tra ở route: xem = orders.view, đổi trạng thái = orders.update, hủy = orders.cancel. */
final class OrderController
{
    private OrderRepository $repo;
    public function __construct() { $this->repo = new OrderRepository(); }

    /** Làm sạch bộ lọc từ URL: chỉ nhận giá trị nằm trong danh sách cho phép / đúng định dạng ngày. */
    private function filters(Request $r): array
    {
        $s = static fn(string $k, int $max = 80): string => is_string($v = $r->query($k, '')) ? mb_substr(trim($v), 0, $max) : '';
        $date = static fn(string $k): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v = $s($k, 10)) && strtotime($v) !== false ? $v : '';
        $status = $s('status', 20); $pay = $s('pay', 20);
        return [
            'status' => isset(ORDER_STATUSES[$status]) ? $status : '',
            'pay' => in_array($pay, ['unpaid', 'paid', 'failed', 'refunded'], true) ? $pay : '',
            'q' => $s('q'), 'from' => $date('from'), 'to' => $date('to'),
        ];
    }

    public function index(Request $r): string
    {
        $f = $this->filters($r);
        $page = filter_var($r->query('page', 1), FILTER_VALIDATE_INT) ?: 1;
        $res = $this->repo->search($f, $page);
        return view('admin/orders/index', ['title' => 'Đơn hàng', 'f' => $f, 'res' => $res, 'counts' => $this->repo->statusCounts()], 'layouts/admin');
    }

    public function show(Request $r, string $id): string
    {
        $o = $this->repo->find((int) $id);
        if (!$o) { throw new HttpException(404, 'Không tìm thấy đơn hàng'); }
        return view('admin/orders/show', [
            'title' => 'Đơn ' . $o['order_code'], 'o' => $o, 'items' => $this->repo->items((int) $o['id']),
            'history' => $this->repo->history((int) $o['id']), 'payments' => $this->repo->payments((int) $o['id']),
        ], 'layouts/admin');
    }

    /** Chỉ nhận chuỗi; mảng hoặc kiểu lạ thành chuỗi rỗng (tránh lỗi "Array to string"). */
    private static function str(Request $r, string $k): string { return is_string($v = $r->post($k)) ? $v : ''; }

    public function status(Request $r, string $id): Response
    {
        $to = self::str($r, 'to'); $from = self::str($r, 'from');
        $note = is_string($n = $r->post('note')) ? mb_substr(trim($n), 0, 255) : '';
        try {
            $res = (new OrderService())->advance((int) $id, $from, $to, $note !== '' ? $note : null, (int) auth()->id());
            toast('success', 'Đơn ' . $res['order_code'] . ' đã chuyển sang "' . order_status_label($to) . '".');
        } catch (OrderException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/orders/' . (int) $id);
    }

    public function cancel(Request $r, string $id): Response
    {
        $reason = self::str($r, 'reason');
        if (!in_array($reason, OrderService::CANCEL_REASONS, true)) { $reason = ''; }
        $detail = is_string($d = $r->post('detail')) ? trim($d) : '';
        $text = $reason === 'Lý do khác' ? $detail : trim($reason . ($detail !== '' ? ': ' . $detail : ''));
        try {
            $res = (new OrderService())->cancel((int) $id, self::str($r, 'from'), $text, (int) auth()->id());
            toast('success', 'Đã hủy đơn ' . $res['order_code'] . ' và hoàn kho.');
        } catch (OrderException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/orders/' . (int) $id);
    }
}
