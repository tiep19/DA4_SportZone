<?php
declare(strict_types=1);
namespace App\Integrations\Payment;

/**
 * Thẻ Visa/Mastercard. Đồ án 4 KHÔNG thu thông tin thẻ và không gọi cổng thanh toán:
 * đơn ghi nhận phương thức thẻ ở trạng thái chờ thanh toán, nhân viên xác nhận thủ công.
 * Khi tích hợp cổng thật (giai đoạn sau), chỉ cần thay lớp này bằng cài đặt cổng.
 */
final class VisaGateway implements PaymentGatewayInterface
{
    public function code(): string { return 'visa'; }

    public function initiate(array $order): array
    {
        return ['status' => 'pending', 'provider_txn_no' => null, 'redirect_url' => null];
    }
}
