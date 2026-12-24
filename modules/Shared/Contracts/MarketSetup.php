<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use DateTimeInterface;
use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Domain\Money\ExchangeRate;

/**
 * Ghi cấu hình thị trường và tỷ giá (Admin → Cài đặt → Thị trường).
 */
interface MarketSetup
{
    /**
     * Lưu nước giao tới và trạng thái của một thị trường không mặc định. Bật cần có nước, tỷ giá và ngôn ngữ đang hỗ trợ.
     *
     * @param  list<string>  $countries
     *
     * @throws BusinessRuleViolation
     */
    public function save(string $code, array $countries, bool $active): void;

    /** Thêm một tỷ giá có hiệu lực từ bây giờ; tỷ giá cũ giữ nguyên để tra lại. */
    public function addRate(ExchangeRate $rate): void;

    /**
     * Các tỷ giá đã nhập, mới nhất trước.
     *
     * @return list<array{rate: ExchangeRate, effective_at: DateTimeInterface}>
     */
    public function rateHistory(string $currencyCode, int $limit = 10): array;
}
