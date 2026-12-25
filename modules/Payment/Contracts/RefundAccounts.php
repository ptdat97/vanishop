<?php

declare(strict_types=1);

namespace Modules\Payment\Contracts;

use Modules\Payment\Contracts\Data\RefundAccountData;

/**
 * Tài khoản ngân hàng khách nhận tiền hoàn, một tài khoản mỗi đơn (docs/10-payment/payment.md §5, L152).
 */
interface RefundAccounts
{
    public const string SOURCE_CUSTOMER = 'customer';

    public const string SOURCE_STAFF = 'staff';

    /**
     * Khoản hoàn của đơn phải chuyển khoản tay (COD, chuyển khoản, cổng không hoàn được) nên cần hỏi tài khoản của khách.
     */
    public function neededFor(int $orderId): bool;

    public function forOrder(int $orderId): ?RefundAccountData;

    /**
     * Lưu tài khoản của đơn, thay tài khoản cũ nếu có. Nhật ký chỉ ghi số đã che.
     *
     * @param  self::SOURCE_*  $source
     */
    public function save(int $orderId, RefundAccountData $account, string $source): void;
}
