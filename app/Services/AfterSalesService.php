<?php
declare(strict_types=1);
namespace App\Services;

use App\Repositories\AfterSalesRepository;

/**
 * Bước 10: đổi trả (cả đơn, trong RETURN_DAYS ngày kể từ khi nhận) và bảo hành (từng sản phẩm, trong WARRANTY_DAYS ngày).
 * Đơn không đổi trạng thái khi có yêu cầu; trạng thái yêu cầu đi theo luồng riêng.
 */
final class AfterSalesService
{
    public const RETURN_DAYS = 7;
    public const WARRANTY_DAYS = 30;
    private const RETURN_FLOW = ['approve' => ['requested', 'approved'], 'reject' => ['requested', 'rejected'], 'complete' => ['approved', 'completed']];
    private const WARRANTY_FLOW = ['approve' => ['requested', 'accepted'], 'reject' => ['requested', 'rejected'], 'complete' => ['accepted', 'completed']];

    private AfterSalesRepository $repo;

    public function __construct(?AfterSalesRepository $repo = null)
    {
        $this->repo = $repo ?? new AfterSalesRepository();
    }

    /** Điều kiện hiện tại của một đơn cho trang khách: có được đổi trả không, bảo hành từng sản phẩm. */
    public function eligibility(array $order): array
    {
        $out = ['delivered' => $order['status'] === 'delivered', 'delivered_at' => null, 'can_return' => false,
                'return_until' => null, 'open_return' => false, 'warranty_items' => [], 'warranty_until' => null];
        if (!$out['delivered']) { return $out; }
        $at = $this->repo->deliveredAt((int) $order['id']);
        if (!$at) { return $out; }
        $out['delivered_at'] = $at;
        $ts = strtotime($at);
        $out['return_until'] = date('Y-m-d H:i', $ts + self::RETURN_DAYS * 86400);
        $out['warranty_until'] = date('Y-m-d H:i', $ts + self::WARRANTY_DAYS * 86400);
        $out['open_return'] = $this->repo->openReturnFor((int) $order['id']);
        $out['can_return'] = !$out['open_return'] && time() <= $ts + self::RETURN_DAYS * 86400;
        if (time() <= $ts + self::WARRANTY_DAYS * 86400) {
            foreach ($this->repo->items((int) $order['id']) as $it) {
                if ($it['product_id'] && !$this->repo->openWarrantyFor((int) $it['id'])) {
                    $out['warranty_items'][(int) $it['id']] = true;
                }
            }
        }
        return $out;
    }

    public function requestReturn(int $uid, int $orderId, string $reason, string $description): int
    {
        $order = $this->repo->userOrder($uid, $orderId);
        if (!$order) { throw new AfterSalesException('Không tìm thấy đơn hàng.'); }
        $e = $this->eligibility($order);
        if (!$e['delivered']) { throw new AfterSalesException('Chỉ đơn đã giao mới có thể yêu cầu đổi trả.'); }
        if (!$e['delivered_at']) { throw new AfterSalesException('Không xác định được ngày nhận hàng để kiểm tra thời hạn.'); }
        if ($e['open_return']) { throw new AfterSalesException('Đơn này đang có yêu cầu đổi trả chờ xử lý.'); }
        if (!$e['can_return']) { throw new AfterSalesException('Đã quá ' . self::RETURN_DAYS . ' ngày kể từ khi nhận hàng nên không thể đổi trả.'); }
        if (!in_array($reason, AfterSalesRepository::RETURN_REASONS, true)) { throw new AfterSalesException('Lý do đổi trả không hợp lệ.'); }
        $description = mb_substr(trim($description), 0, 1000);
        if ($reason === 'Khác' && mb_strlen($description) < 10) {
            throw new AfterSalesException('Vui lòng mô tả lý do (ít nhất 10 ký tự).');
        }
        $id = $this->repo->createReturn([
            'order_id' => $orderId, 'user_id' => $uid, 'reason' => $reason,
            'description' => $description !== '' ? $description : null, 'status' => 'requested',
        ]);
        ActivityLogger::log('return.requested', 'order', $orderId, 'Yêu cầu đổi trả: ' . $reason, $uid);
        return $id;
    }

    public function requestWarranty(int $uid, int $orderId, int $itemId, string $issue): int
    {
        $order = $this->repo->userOrder($uid, $orderId);
        if (!$order) { throw new AfterSalesException('Không tìm thấy đơn hàng.'); }
        $e = $this->eligibility($order);
        if (!$e['delivered'] || !$e['delivered_at']) { throw new AfterSalesException('Chỉ đơn đã giao mới có thể yêu cầu bảo hành.'); }
        $item = $this->repo->item($orderId, $itemId);
        if (!$item) { throw new AfterSalesException('Sản phẩm không thuộc đơn hàng này.'); }
        if (!isset($e['warranty_items'][$itemId])) {
            throw new AfterSalesException('Sản phẩm này đã hết thời hạn bảo hành hoặc đang có yêu cầu chờ xử lý.');
        }
        $issue = trim($issue);
        if (mb_strlen($issue) < 10) { throw new AfterSalesException('Vui lòng mô tả tình trạng sản phẩm (ít nhất 10 ký tự).'); }
        $id = $this->repo->createWarranty([
            'order_item_id' => $itemId, 'user_id' => $uid, 'issue' => mb_substr($issue, 0, 1000), 'status' => 'requested',
        ]);
        ActivityLogger::log('warranty.requested', 'order', $orderId, 'Yêu cầu bảo hành: ' . $item['product_name'], $uid);
        return $id;
    }

    public function setReturnStatus(int $id, string $action, string $note, int $adminId): void
    {
        $r = $this->repo->findReturn($id);
        if (!$r) { throw new AfterSalesException('Không tìm thấy yêu cầu đổi trả.'); }
        [$from, $to] = self::RETURN_FLOW[$action] ?? throw new AfterSalesException('Thao tác không hợp lệ.');
        if ($r['status'] !== $from) { throw new AfterSalesException('Không thể chuyển yêu cầu từ trạng thái hiện tại sang bước này.'); }
        $this->repo->updateReturn($id, ['status' => $to, 'admin_note' => $this->note($note), 'handled_by' => $adminId]);
        ActivityLogger::log('return.' . $to, 'order', (int) $r['order_id'], 'Đổi trả: ' . $to, $adminId);
    }

    public function setWarrantyStatus(int $id, string $action, string $note, int $adminId): void
    {
        $w = $this->repo->findWarranty($id);
        if (!$w) { throw new AfterSalesException('Không tìm thấy yêu cầu bảo hành.'); }
        [$from, $to] = self::WARRANTY_FLOW[$action] ?? throw new AfterSalesException('Thao tác không hợp lệ.');
        if ($w['status'] !== $from) { throw new AfterSalesException('Không thể chuyển yêu cầu từ trạng thái hiện tại sang bước này.'); }
        $this->repo->updateWarranty($id, ['status' => $to, 'admin_note' => $this->note($note), 'handled_by' => $adminId]);
        ActivityLogger::log('warranty.' . $to, 'warranty', $id, 'Bảo hành: ' . $to, $adminId);
    }

    private function note(string $note): ?string
    {
        $n = mb_substr(trim($note), 0, 500);
        return $n !== '' ? $n : null;
    }
}
