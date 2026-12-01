<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\AddressException;
use App\Services\AddressService;

/** Sổ địa chỉ của khách. */
final class AddressController
{
    public function index(Request $r): string
    {
        $svc = new AddressService();
        $uid = (int) auth()->id();
        $editId = filter_var($r->query('edit'), FILTER_VALIDATE_INT) ?: 0;
        $edit = $editId > 0 ? $svc->find($uid, $editId) : null;
        return view('account/addresses', [
            'title' => 'Sổ địa chỉ', 'items' => $svc->list($uid), 'edit' => $edit,
            'provinces' => Database::select('SELECT id, name FROM provinces ORDER BY name'),
            'max' => AddressService::MAX,
        ]);
    }

    public function save(Request $r): Response
    {
        $id = filter_var($r->post('id'), FILTER_VALIDATE_INT) ?: null;
        $in = [];
        foreach (['receiver_name', 'phone', 'province_id', 'ward_text', 'address_line'] as $k) {
            $v = $r->post($k);
            $in[$k] = is_string($v) ? $v : '';
        }
        $in['is_default'] = $r->post('is_default') ? '1' : '';
        try {
            (new AddressService())->save((int) auth()->id(), $id, $in);
            toast('success', $id ? 'Đã cập nhật địa chỉ.' : 'Đã lưu địa chỉ mới.');
            return redirect('/account/addresses');
        } catch (AddressException $e) {
            toast('danger', $e->getMessage());
            return redirect($id ? '/account/addresses?edit=' . $id : '/account/addresses');
        }
    }

    public function makeDefault(Request $r, string $id): Response
    {
        try {
            (new AddressService())->makeDefault((int) auth()->id(), (int) $id);
            toast('success', 'Đã đặt làm địa chỉ mặc định.');
        } catch (AddressException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/account/addresses');
    }

    public function delete(Request $r, string $id): Response
    {
        try {
            (new AddressService())->delete((int) auth()->id(), (int) $id);
            toast('success', 'Đã xóa địa chỉ.');
        } catch (AddressException $e) {
            toast('danger', $e->getMessage());
        }
        return redirect('/account/addresses');
    }
}
