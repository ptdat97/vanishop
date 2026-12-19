<?php

declare(strict_types=1);

namespace Modules\Returns\Domain;

/**
 * Tình trạng hàng trả khi CSKH nhận: bán được → nhập lại kho (location của vận đơn đã giao); hỏng → không nhập kho.
 * Không ghi gì → coi là bán được. `partial` chỉ dùng cho set (ADR-059): món hỏng không nhập, món còn tốt nhập lại kho.
 */
enum ReturnCondition: string
{
    case Sellable = 'sellable';
    case Damaged = 'damaged';
    case Partial = 'partial';

    public static function fromInput(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Sellable;
    }

    public function restocks(): bool
    {
        return $this !== self::Damaged;
    }
}
