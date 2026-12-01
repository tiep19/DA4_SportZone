<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Services\AdminException;
use App\Services\SettingsService;

/** Cài đặt website. Quyền: settings.manage. */
final class SettingsController
{
    public function index(Request $r): string
    {
        $svc = new SettingsService();
        return view('admin/settings/index', ['title' => 'Cài đặt website', 'values' => $svc->current(), 'fields' => SettingsService::FIELDS], 'layouts/admin');
    }

    public function save(Request $r): Response
    {
        $in = [];
        foreach (array_keys(SettingsService::FIELDS) as $k) {
            $v = $r->post($k);
            $in[$k] = is_string($v) ? $v : '';
        }
        try {
            (new SettingsService())->save($in, (int) auth()->id());
            toast('success', 'Đã lưu cài đặt website.');
        } catch (AdminException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/admin/settings');
    }
}
