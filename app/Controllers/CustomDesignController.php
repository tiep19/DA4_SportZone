<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\JerseyRepository;
use App\Services\DesignService;
use App\Services\PrintingException;
use App\Services\PrintingService;

/** Bước 9: dịch vụ in áo theo yêu cầu cho khách (thiết kế Canvas, logo, yêu cầu báo giá). Trang giới thiệu công khai; còn lại cần đăng nhập. */
final class CustomDesignController
{
    private JerseyRepository $repo;

    public function __construct()
    {
        if (!feature('custom_design')) { throw new HttpException(404, 'Không tìm thấy trang'); }
        $this->repo = new JerseyRepository();
    }

    private static function str(Request $r, string $k): string { return is_string($v = $r->post($k)) ? $v : ''; }

    // ---------------------------------------------------------------- công khai
    public function index(Request $r): string
    {
        return view('custom-design/index', ['title' => 'Thiết kế áo theo yêu cầu', 'templates' => $this->repo->templates()]);
    }

    // ---------------------------------------------------------------- trình thiết kế
    public function designer(Request $r, string $slug): string
    {
        $t = $this->repo->templateBySlug($slug);
        if (!$t) { throw new HttpException(404, 'Không tìm thấy mẫu áo'); }
        $mats = $this->repo->materials(); $cols = $this->repo->collars();
        $state = ['name' => 'Thiết kế ' . $t['name'], 'template_id' => (int) $t['id'], 'material_id' => (int) ($mats[0]['id'] ?? 0), 'collar_id' => (int) ($cols[0]['id'] ?? 0),
            'primary' => '#2563EB', 'secondary' => '#FFFFFF', 'team' => '', 'back_name' => '', 'number' => '10', 'front_number' => false, 'logo_position' => 'chest_left', 'logo_scale' => 100, 'logo_url' => null];
        return $this->designerView($t, null, $state, 'Thiết kế mới');
    }

    public function edit(Request $r, string $id): string
    {
        $d = $this->repo->design((int) $id, (int) auth()->id());
        if (!$d) { throw new HttpException(404, 'Không tìm thấy thiết kế'); }
        $t = $d['template_id'] ? $this->repo->template((int) $d['template_id']) : null;
        if (!$t) { throw new HttpException(404, 'Mẫu áo của thiết kế này không còn được cung cấp'); }
        $locked = (int) \App\Core\Database::value('SELECT COUNT(*) FROM printing_requests WHERE design_id = ?', [$d['id']]) > 0;
        $j = json_decode((string) $d['design_json'], true) ?: [];
        $asset = $this->repo->assets((int) $d['id'])[0] ?? null;
        $state = ['name' => $d['name'], 'template_id' => (int) $d['template_id'], 'material_id' => (int) $d['material_id'], 'collar_id' => (int) $d['collar_id'],
            'primary' => $d['primary_color'], 'secondary' => $d['secondary_color'], 'team' => (string) ($j['text']['team'] ?? $d['team_name'] ?? ''),
            'back_name' => (string) ($j['text']['back_name'] ?? ''), 'number' => (string) ($j['text']['number'] ?? '10'), 'front_number' => (bool) ($j['text']['front_number'] ?? false),
            'logo_position' => $asset['position'] ?? ($j['logo']['position'] ?? 'chest_left'), 'logo_scale' => (int) ($j['logo']['scale'] ?? 100), 'logo_url' => $asset ? upload_url($asset['stored_path']) : null];
        return $this->designerView($t, (int) $d['id'], $state, $d['name'], $locked);
    }

    private function designerView(array $t, ?int $designId, array $state, string $title, bool $locked = false): string
    {
        $cfg = [
            'designId' => $designId, 'saveUrl' => url('/custom-design/designs'), 'requestUrl' => $designId ? url('/custom-design/designs/' . $designId . '/request') : null,
            'state' => $state, 'positions' => DesignService::POSITIONS,
            'templates' => array_map(fn($x) => ['id' => (int) $x['id'], 'name' => $x['name'], 'style' => $x['style'], 'price' => (float) $x['base_price'], 'preview_image' => $x['preview_image'] ?? null, 'back_image' => $x['back_image'] ?? null], $this->repo->templates()),
            'materials' => array_map(fn($x) => ['id' => (int) $x['id'], 'name' => $x['name'], 'adjust' => (float) $x['price_adjust']], $this->repo->materials()),
            'collars' => array_map(fn($x) => ['id' => (int) $x['id'], 'code' => $x['code'], 'name' => $x['name'], 'adjust' => (float) $x['price_adjust']], $this->repo->collars()),
        ];
        return view('custom-design/designer', ['title' => $title, 'cfg' => $cfg, 'template' => $t, 'locked' => $locked, 'designId' => $designId]);
    }

    /** Lưu (tạo mới hoặc cập nhật) bằng fetch + FormData; trả JSON. */
    public function save(Request $r): Response
    {
        $id = filter_var($r->post('design_id'), FILTER_VALIDATE_INT);
        $in = [];
        foreach (['name', 'template_id', 'material_id', 'collar_id', 'primary_color', 'secondary_color', 'team_name', 'back_name', 'number', 'front_number', 'logo_position', 'logo_scale', 'remove_logo'] as $k) { $in[$k] = $r->post($k); }
        try {
            $res = (new DesignService())->save((int) auth()->id(), $id === false || $id === null ? null : $id, $in, $r->file('logo'), is_string($p = $r->post('preview')) ? $p : null);
        } catch (PrintingException $e) {
            return json_response(['ok' => false, 'message' => $e->getMessage(), 'errors' => $e->errors], 422);
        }
        return json_response(['ok' => true, 'id' => $res['id'], 'message' => 'Đã lưu thiết kế.', 'edit_url' => url('/custom-design/designs/' . $res['id']), 'request_url' => url('/custom-design/designs/' . $res['id'] . '/request')]);
    }

    public function mine(Request $r): string
    {
        return view('custom-design/mine', ['title' => 'Thiết kế của tôi', 'designs' => $this->repo->designsOf((int) auth()->id())]);
    }

    public function delete(Request $r, string $id): Response
    {
        try { (new DesignService())->delete((int) auth()->id(), (int) $id); toast('success', 'Đã xóa thiết kế.'); }
        catch (PrintingException $e) { toast('danger', $e->getMessage()); }
        return redirect('/custom-design/designs');
    }

    // ---------------------------------------------------------------- gửi yêu cầu in
    public function requestForm(Request $r, string $id): string|Response
    {
        $d = $this->repo->design((int) $id, (int) auth()->id());
        if (!$d) { throw new HttpException(404, 'Không tìm thấy thiết kế'); }
        if ($open = $this->repo->openRequestForDesign((int) $d['id'])) { toast('warning', 'Thiết kế này đã có yêu cầu đang xử lý.'); return redirect('/custom-design/requests/' . $open['id']); }
        $u = auth()->user();
        $mat = null; $col = null;
        foreach ($this->repo->materials() as $m) { if ((int) $m['id'] === (int) $d['material_id']) { $mat = $m; } }
        foreach ($this->repo->collars() as $c) { if ((int) $c['id'] === (int) $d['collar_id']) { $col = $c; } }
        $tpl = $d['template_id'] ? $this->repo->template((int) $d['template_id']) : null;
        $j = json_decode((string) $d['design_json'], true) ?: [];
        return view('custom-design/request-form', [
            'title' => 'Gửi yêu cầu in áo', 'd' => $d, 'sizes' => $this->repo->apparelSizes(), 'min' => max(1, (int) ($d['min_quantity'] ?? 1)),
            'estimate' => $tpl ? (new DesignService())->estimate($tpl, $mat, $col) : null,
            'prefill' => ['contact_name' => $u['full_name'] ?? '', 'contact_phone' => $u['phone'] ?? '', 'contact_email' => $u['email'] ?? '',
                          'name' => (string) ($j['text']['back_name'] ?? ''), 'number' => (string) ($j['text']['number'] ?? '')],
        ]);
    }

    public function submitRequest(Request $r, string $id): Response
    {
        $body = $r->body();
        $in = ['contact_name' => $body['contact_name'] ?? '', 'contact_phone' => $body['contact_phone'] ?? '', 'contact_email' => $body['contact_email'] ?? '',
               'customer_note' => $body['customer_note'] ?? '', 'players' => [] ];
        foreach (['contact_name', 'contact_phone', 'contact_email', 'customer_note'] as $k) { if (!is_string($in[$k])) { $in[$k] = ''; } }
        $pl = $body['players'] ?? [];
        if (is_array($pl)) { foreach ($pl as $row) { $in['players'][] = is_array($row) ? ['name' => $row['name'] ?? '', 'number' => $row['number'] ?? '', 'size_id' => $row['size_id'] ?? '', 'qty' => $row['qty'] ?? ''] : []; } }
        try {
            $res = (new PrintingService())->submit((int) auth()->id(), (int) $id, $in);
        } catch (PrintingException $e) {
            if ($e->errors) { Session::flashInput($body, $e->errors); } else { toast('danger', $e->getMessage()); }
            return redirect('/custom-design/designs/' . (int) $id . '/request');
        }
        toast('success', 'Đã gửi yêu cầu ' . $res['code'] . '. Cửa hàng sẽ xem xét và báo giá cho bạn.');
        return redirect('/custom-design/requests/' . $res['id']);
    }

    // ---------------------------------------------------------------- yêu cầu của tôi
    public function requests(Request $r): string
    {
        return view('custom-design/requests', ['title' => 'Yêu cầu in áo của tôi', 'rows' => $this->repo->requestsOf((int) auth()->id())]);
    }

    public function requestShow(Request $r, string $id): string
    {
        $q = $this->repo->request((int) $id);
        if (!$q || (int) $q['user_id'] !== (int) auth()->id()) { throw new HttpException(404, 'Không tìm thấy yêu cầu'); }
        return view('custom-design/request-show', [
            'title' => 'Yêu cầu ' . $q['request_code'], 'q' => $q, 'items' => $this->repo->requestItems((int) $q['id']), 'history' => $this->repo->requestHistory((int) $q['id']),
            'asset' => $this->repo->assets((int) $q['design_id'])[0] ?? null,
        ]);
    }

    public function approve(Request $r, string $id): Response
    {
        try { (new PrintingService())->customerApprove((int) $id, (int) auth()->id()); toast('success', 'Bạn đã đồng ý báo giá. Cửa hàng sẽ sớm bắt đầu sản xuất.'); }
        catch (PrintingException $e) { toast('danger', $e->getMessage()); }
        return redirect('/custom-design/requests/' . (int) $id);
    }

    public function cancel(Request $r, string $id): Response
    {
        try { (new PrintingService())->customerCancel((int) $id, (int) auth()->id(), self::str($r, 'note')); toast('success', 'Đã hủy yêu cầu in áo.'); }
        catch (PrintingException $e) { toast('danger', $e->getMessage()); }
        return redirect('/custom-design/requests/' . (int) $id);
    }
}
