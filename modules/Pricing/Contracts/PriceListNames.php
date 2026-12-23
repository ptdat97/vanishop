<?php

declare(strict_types=1);

namespace Modules\Pricing\Contracts;

/**
 * Service contract: tên bảng giá theo mã — để màn hình Admin của module khác hiện tên thay cho mã kỹ thuật
 * (`vani-pricing-campaign-1`).
 */
interface PriceListNames
{
    /**
     * @param  list<string>  $codes
     * @return array<string, string> mã => tên (bảng giá đã xoá thì vắng)
     */
    public function names(array $codes): array;
}
