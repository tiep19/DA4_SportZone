<?php
declare(strict_types=1);
namespace App\Integrations\Payment;

/**
 * Điểm mở rộng thanh toán. Đồ án 4 chỉ có CodGateway; VNPay (Đồ án thực tập) sẽ là một lớp mới cài đặt interface này,
 * CheckoutService không phải sửa. Gateway chỉ MÔ TẢ giao dịch; việc ghi DB do CheckoutService làm trong cùng transaction với đơn hàng.
 */
interface PaymentGatewayInterface
{
    public function code(): string;

    /**
     * @param array $order  order_code, total
     * @return array{status:string, provider_txn_no:?string, redirect_url:?string}
     *         status: 'pending' (chờ thanh toán, vd COD) | 'success' | 'failed'; redirect_url dùng cho cổng online.
     */
    public function initiate(array $order): array;
}
