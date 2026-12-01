<?php
declare(strict_types=1);
namespace App\Integrations\Payment;

final class PaymentGatewayFactory
{
    /** Trả về null nếu phương thức chưa được hỗ trợ (vd 'vnpay' ở Đồ án 4) => đơn bị từ chối với thông báo rõ ràng. */
    public static function make(string $code): ?PaymentGatewayInterface
    {
        return match ($code) {
            'cod'           => new CodGateway(),
            'bank_transfer' => new BankTransferGateway(),
            'visa'          => new VisaGateway(),
            default => null,
        };
    }
}
