<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Services\ReportService;

/** Bước 11: báo cáo và xuất CSV. Quyền kiểm tra ở route: reports.view. */
final class ReportController
{
    private ReportService $svc;

    public function __construct()
    {
        $this->svc = new ReportService();
    }

    public function index(Request $r): string
    {
        $range = ReportService::parseRange($r->query('from'), $r->query('to'));
        return view('admin/reports/index', [
            'title' => 'Báo cáo', 'range' => $range, 'o' => $this->svc->overview($range),
        ], 'layouts/admin');
    }

    public function ordersCsv(Request $r): Response
    {
        $range = ReportService::parseRange($r->query('from'), $r->query('to'));
        return $this->csv($this->svc->ordersCsv($range), 'don-hang_' . $range['from'] . '_' . $range['to'] . '.csv');
    }

    public function stockCsv(Request $r): Response
    {
        return $this->csv($this->svc->stockCsv(), 'ton-kho_' . date('Y-m-d') . '.csv');
    }

    private function csv(string $body, string $filename): Response
    {
        return new Response($body, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
