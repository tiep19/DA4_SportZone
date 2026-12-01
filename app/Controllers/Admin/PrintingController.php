<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\JerseyRepository;
use App\Services\PrintingException;
use App\Services\PrintingService;

/** Bước 9 (admin): xem yêu cầu in áo = printing.view; xem xét, báo giá, từ chối, sản xuất = printing.manage. */
final class PrintingController
{
    private JerseyRepository $repo;
    public function __construct() { $this->repo = new JerseyRepository(); }

    private static function str(Request $r, string $k): string { return is_string($v = $r->post($k)) ? $v : ''; }

    public function index(Request $r): string
    {
        $s = static fn(string $k, int $max = 80): string => is_string($v = $r->query($k, '')) ? mb_substr(trim($v), 0, $max) : '';
        $status = $s('status', 20);
        $f = ['status' => isset(PrintingService::STATUS[$status]) ? $status : '', 'q' => $s('q')];
        $res = $this->repo->search($f, filter_var($r->query('page', 1), FILTER_VALIDATE_INT) ?: 1);
        return view('admin/printing/index', ['title' => 'Dịch vụ in áo', 'f' => $f, 'res' => $res, 'counts' => $this->repo->statusCounts()], 'layouts/admin');
    }

    public function show(Request $r, string $id): string
    {
        $q = $this->repo->request((int) $id);
        if (!$q) { throw new HttpException(404, 'Không tìm thấy yêu cầu'); }
        return view('admin/printing/show', [
            'title' => 'Yêu cầu ' . $q['request_code'], 'q' => $q, 'items' => $this->repo->requestItems((int) $q['id']),
            'history' => $this->repo->requestHistory((int) $q['id']), 'asset' => $this->repo->assets((int) $q['design_id'])[0] ?? null,
        ], 'layouts/admin');
    }

    /** Một endpoint cho các hành động của nhân viên; kiểu hành động nằm trong danh sách cố định. */
    public function act(Request $r, string $id, string $action): Response
    {
        $svc = new PrintingService(); $by = (int) auth()->id(); $rid = (int) $id; $from = self::str($r, 'from');
        try {
            match ($action) {
                'review'   => $svc->review($rid, $from, $by),
                'quote'    => $svc->quote($rid, $from, $r->post('unit_price'), self::str($r, 'quote_note'), self::str($r, 'valid_until'), $by),
                'reject'   => $svc->reject($rid, $from, self::str($r, 'reason'), $by),
                'produce'  => $svc->produce($rid, $from, $by),
                'complete' => $svc->complete($rid, $from, $by),
                default    => throw new HttpException(404, 'Không có thao tác này'),
            };
            toast('success', 'Đã cập nhật yêu cầu.');
        } catch (PrintingException $e) { toast('danger', $e->getMessage()); }
        return redirect('/admin/printing/' . $rid);
    }
}
