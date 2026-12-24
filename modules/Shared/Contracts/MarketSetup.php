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
     * Thêm thị trường nước ngoài, chưa có nước và chưa bật. Tiền tệ phải khác tiền tệ cửa hàng.
     *
     * @return string mã thị trường
     *
     * @throws BusinessRuleViolation
     */
    public function create(string $currencyCode, string $locale): string;

    /**
     * Lưu một thị trường không mặc định. Bật cần có nước, tỷ giá và ngôn ngữ đang hỗ trợ. Tiền tệ, ngôn ngữ null thì giữ nguyên;
     * chỉ đổi được tiền tệ khi thị trường đang tắt.
     *
     * @param  list<string>  $countries
     *
     * @throws BusinessRuleViolation
     */
    public function save(string $code, array $countries, bool $active, ?string $currencyCode = null, ?string $locale = null): void;

    /**
     * Đặt làm thị trường mặc định của ngôn ngữ nó dùng, khi nhiều thị trường cùng ngôn ngữ.
     *
     * @throws BusinessRuleViolation
     */
    public function prefer(string $code): void;

    /**
     * Xoá thị trường đang tắt. Đơn, bảng giá và tỷ giá đã có giữ nguyên.
     *
     * @throws BusinessRuleViolation
     */
    public function delete(string $code): void;

    /** Thêm một tỷ giá có hiệu lực từ bây giờ; tỷ giá cũ giữ nguyên để tra lại. */
    public function addRate(ExchangeRate $rate): void;

    /**
     * Các tỷ giá đã nhập, mới nhất trước.
     *
     * @return list<array{rate: ExchangeRate, effective_at: DateTimeInterface}>
     */
    public function rateHistory(string $currencyCode, int $limit = 10): array;
}
