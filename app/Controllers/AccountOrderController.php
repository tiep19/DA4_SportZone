<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\AfterSalesRepository;
use App\Services\AfterSalesException;
use App\Services\AfterSalesService;

/** Bước 10: khách xem đơn của mình, yêu cầu đổi trả (cả đơn) và bảo hành (từng sản phẩm). */
final class AccountOrderController
{
    private AfterSalesRepository $repo;
    private AfterSalesService $svc;

    public function __construct()
    {
        $this->repo = new AfterSalesRepository();
        $this->svc = new AfterSalesService($this->repo);
    }

    public function index(Request $r): string
    {
        return view('account/orders', [
            'title' => 'Đơn hàng của tôi', 'orders' => $this->repo->userOrders((int) auth()->id()),
        ]);
    }

    public function show(Request $r, string $id): string
    {
        $uid = (int) auth()->id();
        $o = $this->repo->userOrder($uid, (int) $id);
        if (!$o) { throw new HttpException(404, 'Không tìm thấy đơn hàng'); }
        return view('account/order', [
            'title' => 'Đơn ' . $o['order_code'], 'o' => $o,
            'items' => $this->repo->items((int) $o['id']),
            'e' => $this->svc->eligibility($o),
            'returns' => $this->repo->returnsOf((int) $o['id']),
            'warranties' => $this->repo->warrantiesOf((int) $o['id']),
            'returnReasons' => AfterSalesRepository::RETURN_REASONS,
            'returnStatuses' => AfterSalesRepository::RETURN_STATUSES,
            'warrantyStatuses' => AfterSalesRepository::WARRANTY_STATUSES,
        ]);
    }

    public function requestReturn(Request $r, string $id): Response
    {
        $s = static fn(mixed $v): string => is_string($v) ? $v : '';
        try {
            $this->svc->requestReturn((int) auth()->id(), (int) $id, $s($r->post('reason')), $s($r->post('description')));
            toast('success', 'Đã gửi yêu cầu đổi trả. Chúng tôi sẽ liên hệ sớm.');
        } catch (AfterSalesException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/account/orders/' . (int) $id);
    }

    public function requestWarranty(Request $r, string $id, string $item): Response
    {
        $s = static fn(mixed $v): string => is_string($v) ? $v : '';
        try {
            $this->svc->requestWarranty((int) auth()->id(), (int) $id, (int) $item, $s($r->post('issue')));
            toast('success', 'Đã gửi yêu cầu bảo hành.');
        } catch (AfterSalesException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/account/orders/' . (int) $id);
    }
}
