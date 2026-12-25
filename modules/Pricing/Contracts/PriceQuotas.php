<?php

declare(strict_types=1);

namespace Modules\Pricing\Contracts;

use Modules\Pricing\Contracts\Data\PriceQuotaRule;
use Modules\Pricing\Contracts\Data\PriceQuotaStatus;
use Modules\Pricing\Contracts\Data\QuotaLine;
use Modules\Pricing\Contracts\Data\QuotaViolation;
use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract (0.5.117): suất giá của bảng giá — flash sale 100 suất, mỗi khách tối đa 2. Hết suất (hoặc khách đã dùng hết
 * lượt) → mức giá đó không tham gia giải giá (giá về giá thường). Checkout kiểm `check` trước khi đặt đơn, `consume` trong
 * transaction đặt hàng; huỷ đơn / huỷ một phần hoàn lại (Pricing nghe `OrderCancelled`, `OrderLinesCancelled`).
 */
#[PluginApi]
interface PriceQuotas
{
    /**
     * Thay toàn bộ suất của bảng giá; suất cùng (phạm vi, id) giữ số đã bán.
     *
     * @param  list<PriceQuotaRule>  $rules
     */
    public function define(int $priceListId, array $rules): void;

    /**
     * @return list<PriceQuotaStatus>
     */
    public function status(int $priceListId): array;

    /**
     * Suất của nhiều bảng giá trong một truy vấn (danh sách Admin). Bảng giá không có suất vẫn có khoá, giá trị rỗng.
     *
     * @param  list<int>  $priceListIds
     * @return array<int, list<PriceQuotaStatus>>
     */
    public function statuses(array $priceListIds): array;

    /**
     * Số lượng trong giỏ vượt suất còn lại / giới hạn mỗi khách (khách null = chưa biết, bỏ qua giới hạn mỗi khách).
     *
     * @param  list<QuotaLine>  $lines
     * @return list<QuotaViolation>
     */
    public function check(array $lines, ?int $customerId): array;

    /**
     * Trừ suất (UPDATE có điều kiện) — phải chạy TRONG transaction đặt hàng; hết suất → PriceQuotaExceeded.
     *
     * @param  list<QuotaLine>  $lines
     */
    public function consume(int $orderId, ?int $customerId, array $lines): void;

    /** Huỷ đơn: hoàn mọi suất của đơn (idempotent). */
    public function revert(int $orderId): void;

    /**
     * Huỷ một phần: hoàn suất theo số lượng huỷ của từng dòng. Chỉ hoàn suất thuộc bảng giá của dòng — cùng SKU có thể nằm ở
     * hai dòng, một dòng giá ưu đãi và một dòng giá thường (L117).
     *
     * @param  list<QuotaLine>  $lines  số lượng = phần huỷ
     */
    public function release(int $orderId, array $lines): void;

    /**
     * Đổi size/màu giữ nguyên giá: lượt đã dùng đi theo variant mới để huỷ sau đó vẫn hoàn được. Số đã bán không đổi — đơn vẫn
     * hưởng giá của suất cũ, kể cả suất đặt riêng cho variant cũ. `$from`: variant cũ, bảng giá của dòng và số lượng đổi.
     */
    public function move(int $orderId, QuotaLine $from, int $toVariantId): void;
}
