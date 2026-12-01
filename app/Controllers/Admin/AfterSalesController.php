<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\AfterSalesRepository;
use App\Services\AfterSalesException;
use App\Services\AfterSalesService;

/** Bước 10: admin xử lý đổi trả và bảo hành. Quyền kiểm tra ở route: returns.manage. */
final class AfterSalesController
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
        $type = $r->query('type', 'returns') === 'warranty' ? 'warranty' : 'returns';
        $status = is_string($v = $r->query('status', '')) ? $v : '';
        $statuses = $type === 'warranty' ? AfterSalesRepository::WARRANTY_STATUSES : AfterSalesRepository::RETURN_STATUSES;
        $status = isset($statuses[$status]) ? $status : '';
        $page = filter_var($r->query('page', 1), FILTER_VALIDATE_INT) ?: 1;
        return view('admin/returns/index', [
            'title' => 'Đổi trả và bảo hành', 'type' => $type, 'status' => $status, 'statuses' => $statuses,
            'res' => $this->repo->search($type, $status, $page), 'counts' => $this->repo->statusCounts($type),
        ], 'layouts/admin');
    }

    public function returnStatus(Request $r, string $id): Response
    {
        return $this->act($r, fn(string $action, string $note) => $this->svc->setReturnStatus((int) $id, $action, $note, (int) auth()->id()), 'returns');
    }

    public function warrantyStatus(Request $r, string $id): Response
    {
        return $this->act($r, fn(string $action, string $note) => $this->svc->setWarrantyStatus((int) $id, $action, $note, (int) auth()->id()), 'warranty');
    }

    private function act(Request $r, callable $fn, string $type): Response
    {
        $action = is_string($v = $r->post('action')) ? $v : '';
        $note = is_string($v = $r->post('note')) ? $v : '';
        try {
            $fn($action, $note);
            toast('success', 'Đã cập nhật yêu cầu.');
        } catch (AfterSalesException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/admin/returns?type=' . $type);
    }
}
