<?php

declare(strict_types=1);

namespace Modules\Payment\Domain;

/**
 * Luật thu tiền khi giao (COD): nhân viên ghi nhận "Đã thu tiền" cho khoản COD đang chờ có số tiền > 0, đơn chưa huỷ;
 * tổng đơn giảm → trừ vào số cần thu trước, phần vượt là tiền phải hoàn.
 */
final class CodRules
{
    public static function canCollectManually(PaymentStatus $status, int $amount, bool $collectsOnDelivery): bool
    {
        return $status === PaymentStatus::Pending && $amount > 0 && $collectsOnDelivery;
    }

    /**
     * @return array{0: int, 1: int} [còn phải thu, phải hoàn]
     */
    public static function reduce(int $due, int $by): array
    {
        return [max(0, $due - $by), max(0, $by - $due)];
    }
}
