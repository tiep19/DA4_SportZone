<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\InventoryRepository;
use App\Services\InventoryService;
use App\Services\OrderException;

/** Bước 8: quản lý kho. Xem = inventory.view; nhập kho / điều chỉnh = inventory.adjust. */
final class InventoryController
{
    private InventoryRepository $repo;
    public function __construct() { $this->repo = new InventoryRepository(); }

    public function index(Request $r): string
    {
        $s = static fn(string $k, int $max = 80): string => is_string($v = $r->query($k, '')) ? mb_substr(trim($v), 0, $max) : '';
        $state = $s('state', 10);
        $f = ['q' => $s('q'), 'state' => in_array($state, ['out', 'low', 'ok'], true) ? $state : ''];
        $res = $this->repo->search($f, filter_var($r->query('page', 1), FILTER_VALIDATE_INT) ?: 1);
        return view('admin/inventory/index', ['title' => 'Kho', 'f' => $f, 'res' => $res, 'sum' => $this->repo->summary()], 'layouts/admin');
    }

    public function show(Request $r, string $id): string
    {
        $v = $this->repo->variant((int) $id);
        if (!$v) { throw new HttpException(404, 'Không tìm thấy biến thể'); }
        $page = filter_var($r->query('page', 1), FILTER_VALIDATE_INT) ?: 1;
        return view('admin/inventory/show', ['title' => 'Kho – ' . $v['sku'], 'v' => $v, 'led' => $this->repo->ledger((int) $v['id'], $page)], 'layouts/admin');
    }

    private static function int(mixed $v): int { return is_scalar($v) && filter_var($v, FILTER_VALIDATE_INT) !== false ? (int) $v : -1; }

    public function receive(Request $r, string $id): Response
    {
        try {
            $after = (new InventoryService())->receive((int) $id, self::int($r->post('quantity')), is_string($n = $r->post('note')) ? $n : null, (int) auth()->id());
            toast('success', 'Đã nhập kho. Tồn hiện tại: ' . $after . '.');
        } catch (OrderException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/inventory/' . (int) $id);
    }

    public function adjust(Request $r, string $id): Response
    {
        try {
            $after = (new InventoryService())->adjust((int) $id, self::int($r->post('new_quantity')), is_string($n = $r->post('reason')) ? $n : '', (int) auth()->id());
            toast('success', 'Đã điều chỉnh tồn kho. Tồn hiện tại: ' . $after . '.');
        } catch (OrderException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/inventory/' . (int) $id);
    }
}
