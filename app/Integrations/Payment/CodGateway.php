<?php
declare(strict_types=1);
namespace App\Integrations\Payment;

/** Thanh toán khi nhận hàng: đơn tạo ra ở trạng thái chưa thanh toán; nhân viên đánh dấu đã thu tiền khi giao xong (Bước 8). */
final class CodGateway implements PaymentGatewayInterface
{
    public function code(): string { return 'cod'; }

    public function initiate(array $order): array
    {
        return ['status' => 'pending', 'provider_txn_no' => null, 'redirect_url' => null];
    }
}
