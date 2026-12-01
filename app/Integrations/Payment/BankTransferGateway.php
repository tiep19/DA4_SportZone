<?php
declare(strict_types=1);
namespace App\Integrations\Payment;

/** Chuyển khoản ngân hàng: đơn tạo ở trạng thái chờ thanh toán; khách chuyển theo thông tin tài khoản hiển thị sau khi đặt. */
final class BankTransferGateway implements PaymentGatewayInterface
{
    public function code(): string { return 'bank_transfer'; }

    public function initiate(array $order): array
    {
        return ['status' => 'pending', 'provider_txn_no' => null, 'redirect_url' => null];
    }
}
