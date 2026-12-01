<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Integrations\Mail\MailerFactory;
use App\Repositories\JerseyRepository;
use PDOException;
use Throwable;

/**
 * Yêu cầu in áo (Bước 9). Quy trình:
 *   submitted → reviewing → quoted → customer_approved → in_production → completed
 *   Khách hủy được khi submitted / reviewing / quoted. Nhân viên từ chối được khi submitted / reviewing / quoted.
 * Mọi chuyển trạng thái chạy trong transaction, khóa dòng yêu cầu và so khớp trạng thái "từ" người dùng đang thấy (chống bấm đúp / trang cũ).
 * Tiền báo giá: server tự tính tổng = đơn giá × số lượng, không nhận tổng từ trình duyệt.
 */
final class PrintingService
{
    public const STATUS = [
        'submitted' => ['Đã gửi', 'warn'], 'reviewing' => ['Đang xem xét', 'info'], 'quoted' => ['Đã báo giá', 'blue'],
        'customer_approved' => ['Khách đã đồng ý', 'info'], 'in_production' => ['Đang sản xuất', 'blue'], 'completed' => ['Hoàn thành', 'ok'],
        'rejected' => ['Bị từ chối', 'bad'], 'cancelled' => ['Đã hủy', 'bad'],
    ];
    public const OPEN = ['submitted', 'reviewing', 'quoted', 'customer_approved', 'in_production'];
    public const MAX_TOTAL_QTY = 1000;

    private JerseyRepository $repo;
    public function __construct() { $this->repo = new JerseyRepository(); }

    public static function label(string $s): string { return self::STATUS[$s][0] ?? $s; }
    public static function badge(string $s): string { return '<span class="sz-badge is-' . e(self::STATUS[$s][1] ?? 'info') . '">' . e(self::label($s)) . '</span>'; }

    // ------------------------------------------------------------------ khách gửi yêu cầu
    /**
     * @param array $in contact_name, contact_phone, contact_email|null, customer_note|null, players: list of {name, number, size_id, qty}
     * @throws PrintingException
     */
    public function submit(int $userId, int $designId, array $in): array
    {
        $design = $this->repo->design($designId, $userId);
        if (!$design || $design['status'] !== 'saved') { throw new PrintingException('Không tìm thấy thiết kế.'); }

        $err = []; $rows = []; $total = 0;
        $sizes = array_column($this->repo->apparelSizes(), 'id');
        $players = is_array($in['players'] ?? null) ? array_values($in['players']) : [];
        if (!$players) { $err['players'] = 'Hãy thêm ít nhất một dòng cầu thủ / số lượng áo.'; }
        if (count($players) > 60) { $err['players'] = 'Tối đa 60 dòng trong một yêu cầu (gộp các áo cùng size nếu cần).'; $players = []; }
        foreach ($players as $i => $p) {
            $p = is_array($p) ? $p : [];
            $name = is_string($p['name'] ?? null) ? trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $p['name'])) : '';
            $num = is_string($p['number'] ?? null) ? trim($p['number']) : '';
            $size = filter_var($p['size_id'] ?? null, FILTER_VALIDATE_INT);
            $qty = filter_var($p['qty'] ?? null, FILTER_VALIDATE_INT);
            $n = $i + 1;
            if (mb_strlen($name) > 40) { $err["players.$i"] = "Dòng $n: tên tối đa 40 ký tự."; continue; }
            if ($num !== '' && !preg_match('/^\d{1,3}$/', $num)) { $err["players.$i"] = "Dòng $n: số áo gồm 1–3 chữ số."; continue; }
            if ($size === false || !in_array($size, array_map('intval', $sizes), true)) { $err["players.$i"] = "Dòng $n: size không hợp lệ."; continue; }
            if ($qty === false || $qty < 1 || $qty > 200) { $err["players.$i"] = "Dòng $n: số lượng từ 1 đến 200."; continue; }
            $rows[] = ['player_name' => $name !== '' ? mb_strtoupper($name) : null, 'player_number' => $num !== '' ? $num : null, 'size_id' => $size, 'quantity' => $qty];
            $total += $qty;
        }
        $min = max(1, (int) ($design['min_quantity'] ?? 1));
        if (!isset($err['players']) && !array_filter($err, fn($k) => str_starts_with($k, 'players.'), ARRAY_FILTER_USE_KEY)) {
            if ($total < $min) { $err['players'] = 'Mẫu này nhận in từ ' . $min . ' áo trở lên (hiện có ' . $total . ').'; }
            if ($total > self::MAX_TOTAL_QTY) { $err['players'] = 'Tối đa ' . self::MAX_TOTAL_QTY . ' áo mỗi yêu cầu.'; }
        }
        $name = trim((string) ($in['contact_name'] ?? '')); $phone = preg_replace('/[\s.\-]/', '', (string) ($in['contact_phone'] ?? ''));
        $email = trim((string) ($in['contact_email'] ?? '')); $note = trim((string) ($in['customer_note'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) { $err['contact_name'] = 'Họ tên từ 2 đến 120 ký tự.'; }
        if (!preg_match('/^(\+84|0)\d{8,10}$/', $phone)) { $err['contact_phone'] = 'Số điện thoại không đúng định dạng.'; }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) { $err['contact_email'] = 'Email không hợp lệ.'; }
        if (mb_strlen($note) > 1000) { $err['customer_note'] = 'Ghi chú tối đa 1000 ký tự.'; }
        if ($err) { throw new PrintingException('Vui lòng kiểm tra lại thông tin yêu cầu.', $err); }

        $res = Database::transaction(function () use ($userId, $designId, $name, $phone, $email, $note, $rows, $total) {
            Database::first('SELECT id FROM jersey_designs WHERE id = ? FOR UPDATE', [$designId]);   // hai lần bấm gửi cùng lúc: chỉ một yêu cầu được tạo
            if ($open = $this->repo->openRequestForDesign($designId)) { throw new PrintingException('Thiết kế này đã có yêu cầu đang xử lý (' . $open['request_code'] . ').'); }
            $prefix = 'IN' . date('ymd') . '-';
            $last = Database::value('SELECT MAX(request_code) FROM printing_requests WHERE request_code LIKE ?', [$prefix . '%']);
            $seq = $last ? (int) substr((string) $last, -3) + 1 : 1; $id = 0; $code = '';
            for ($try = 0; $try < 25; $try++, $seq++) {
                $code = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
                try {
                    $id = Database::insert('printing_requests', ['request_code' => $code, 'user_id' => $userId, 'design_id' => $designId, 'contact_name' => $name, 'contact_phone' => $phone,
                        'contact_email' => $email !== '' ? $email : null, 'quantity' => $total, 'customer_note' => $note !== '' ? $note : null, 'status' => 'submitted']);
                    break;
                } catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) !== 1062 || $try === 24) { throw $e; } }
            }
            foreach ($rows as $r) { Database::insert('printing_request_items', ['request_id' => $id] + $r); }
            Database::insert('print_status_history', ['request_id' => $id, 'from_status' => null, 'to_status' => 'submitted', 'note' => 'Khách gửi yêu cầu', 'changed_by' => $userId]);
            return ['id' => $id, 'code' => $code, 'quantity' => $total];
        });
        $this->after('print.submitted', $res['id'], $res['code'], $userId, 'Khách gửi yêu cầu in ' . $res['quantity'] . ' áo', $email !== '' ? $email : null, $name,
            'đã được tiếp nhận. Chúng tôi sẽ xem xét thiết kế và gửi báo giá sớm nhất.');
        return $res;
    }

    // ------------------------------------------------------------------ khách
    public function customerApprove(int $id, int $userId): void
    {
        $this->transition($id, $userId, null, ['quoted'], 'customer_approved', function (array $r) {
            if ($r['quote_valid_until'] !== null && $r['quote_valid_until'] < date('Y-m-d')) { throw new PrintingException('Báo giá đã hết hạn, vui lòng liên hệ cửa hàng để được báo giá lại.'); }
            if ($r['quoted_total'] === null) { throw new PrintingException('Yêu cầu chưa có báo giá.'); }
        }, null, 'Khách đồng ý báo giá', $userId, 'đã được bạn đồng ý báo giá. Cửa hàng sẽ sớm bắt đầu sản xuất.');
    }

    public function customerCancel(int $id, int $userId, string $note = ''): void
    {
        $note = mb_substr(trim($note), 0, 255);
        $this->transition($id, $userId, null, ['submitted', 'reviewing', 'quoted'], 'cancelled', null, null, $note !== '' ? $note : 'Khách hủy yêu cầu', $userId, 'đã được hủy theo yêu cầu của bạn.');
    }

    // ------------------------------------------------------------------ nhân viên (kèm trạng thái "từ" mà nhân viên đang nhìn thấy)
    public function review(int $id, string $from, int $by): void
    {
        $this->transition($id, null, $from, ['submitted'], 'reviewing', null, null, 'Bắt đầu xem xét thiết kế', $by, 'đang được cửa hàng xem xét.');
    }

    public function quote(int $id, string $from, mixed $unit, string $note, string $validUntil, int $by): void
    {
        $price = filter_var($unit, FILTER_VALIDATE_INT);
        if ($price === false || $price < 1000 || $price > 10000000) { throw new PrintingException('Đơn giá báo từ 1.000 đến 10.000.000 ₫ mỗi áo.'); }
        $ts = preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil) ? strtotime($validUntil) : false;
        if ($ts === false || $validUntil < date('Y-m-d') || $validUntil > date('Y-m-d', strtotime('+90 days'))) { throw new PrintingException('Hạn báo giá phải từ hôm nay đến tối đa 90 ngày sau.'); }
        $note = mb_substr(trim($note), 0, 500);
        $this->transition($id, null, $from, ['reviewing', 'quoted'], 'quoted', null, function (array $r) use ($price, $note, $validUntil) {
            Database::update('printing_requests', ['quoted_unit_price' => $price, 'quoted_total' => $price * (int) $r['quantity'], 'quote_note' => $note !== '' ? $note : null, 'quote_valid_until' => $validUntil], 'id = ?', [(int) $r['id']]);
        }, 'Báo giá ' . number_format($price, 0, ',', '.') . ' ₫/áo, hiệu lực đến ' . date('d/m/Y', $ts), $by, 'đã có báo giá. Vui lòng xem và xác nhận trên website.');
    }

    public function reject(int $id, string $from, string $reason, int $by): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) { throw new PrintingException('Vui lòng nhập lý do từ chối.'); }
        $reason = mb_substr($reason, 0, 255);
        $this->transition($id, null, $from, ['submitted', 'reviewing', 'quoted'], 'rejected', null,
            fn(array $r) => Database::update('printing_requests', ['admin_note' => $reason], 'id = ?', [(int) $r['id']]),
            'Từ chối: ' . $reason, $by, 'chưa thể thực hiện (lý do: ' . $reason . ').');
    }

    public function produce(int $id, string $from, int $by): void
    {
        $this->transition($id, null, $from, ['customer_approved'], 'in_production', null, null, 'Bắt đầu sản xuất', $by, 'đã bắt đầu sản xuất.');
    }

    public function complete(int $id, string $from, int $by): void
    {
        $this->transition($id, null, $from, ['in_production'], 'completed', null, null, 'Hoàn thành, sẵn sàng giao khách', $by, 'đã hoàn thành. Cửa hàng sẽ liên hệ để giao áo cho bạn.');
    }

    /**
     * Lõi chuyển trạng thái. $owner != null: chỉ chủ yêu cầu thao tác được (khách). $expectFrom: trạng thái nhân viên đang thấy trên màn hình.
     * $validate chạy trước khi ghi (ném lỗi nếu không hợp lệ); $apply ghi thêm các cột kèm theo trong cùng transaction.
     */
    private function transition(int $id, ?int $owner, ?string $expectFrom, array $allowedFrom, string $to, ?callable $validate, ?callable $apply, ?string $note, int $by, string $emailMsg): void
    {
        $r = Database::transaction(function () use ($id, $owner, $expectFrom, $allowedFrom, $to, $validate, $apply, $note, $by) {
            $r = Database::first('SELECT * FROM printing_requests WHERE id = ? FOR UPDATE', [$id]);
            if (!$r || ($owner !== null && (int) $r['user_id'] !== $owner)) { throw new PrintingException('Không tìm thấy yêu cầu in.'); }
            if ($expectFrom !== null && $r['status'] !== $expectFrom) {
                throw new PrintingException('Yêu cầu vừa được cập nhật (hiện là "' . self::label($r['status']) . '"). Hãy xem lại rồi thao tác tiếp.');
            }
            if (!in_array($r['status'], $allowedFrom, true)) {
                throw new PrintingException('Yêu cầu đang ở trạng thái "' . self::label($r['status']) . '", không thể chuyển sang "' . self::label($to) . '".');
            }
            if ($validate) { $validate($r); }
            Database::update('printing_requests', $owner === null ? ['status' => $to, 'handled_by' => $by] : ['status' => $to], 'id = ?', [$id]);
            if ($apply) { $apply($r); }
            Database::insert('print_status_history', ['request_id' => $id, 'from_status' => $r['status'], 'to_status' => $to, 'note' => $note, 'changed_by' => $by]);
            return $r;
        });
        $this->after('print.' . $to, $id, $r['request_code'], $by, ($note ?? self::label($to)), $r['contact_email'], $r['contact_name'], $emailMsg);
    }

    private function after(string $action, int $id, string $code, ?int $by, string $desc, ?string $email, string $name, string $msg): void
    {
        try { ActivityLogger::log($action, 'printing_request', $id, $code . ': ' . $desc, $by); } catch (Throwable) {}
        if (!$email) { return; }
        try {
            MailerFactory::make()->send($email, 'Yêu cầu in áo ' . $code . ' – SPORTZONE', '<p>Xin chào ' . e($name) . ',</p><p>Yêu cầu in áo <b>' . e($code) . '</b> của bạn ' . e($msg) . '</p>');
        } catch (Throwable $e) { \App\Core\Logger::error('Không gửi được email in áo: ' . $e->getMessage()); }
    }
}
