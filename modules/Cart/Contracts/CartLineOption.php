<?php

declare(strict_types=1);

namespace Modules\Cart\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.cart.line_options`, ADR-030 W4): plugin nhận tuỳ chọn trên dòng giỏ (lời chúc gói quà,
 * chữ khắc…). Khách gửi `options.<tính năng>.<field>` khi thêm dòng (ADR-065); Core gọi implementation của đúng plugin đó,
 * lưu giá trị đã chuẩn hoá trên dòng giỏ và chụp sang dòng đơn (bất biến).
 *
 * Cùng variant khác tuỳ chọn là hai dòng. Tuỳ chọn **không đổi giá**; phụ thu theo tuỳ chọn do plugin trả qua
 * `Modules\Checkout\Contracts\FeeProvider` (đọc `TotalsLine::$options`, 0.5.185).
 * Không I/O mạng (chạy khi khoá giỏ).
 */
#[PluginApi]
interface CartLineOption
{
    public const string TAG = 'vani.cart.line_options';

    /**
     * Kiểm tra + chuẩn hoá tuỳ chọn của plugin cho variant. Trả mảng rỗng = coi như không có tuỳ chọn.
     *
     * @param  array<string, mixed>  $values  dữ liệu khách gửi dưới `options.<tính năng>`
     * @return array<string, scalar|null> giá trị lưu trên dòng (JSON được)
     *
     * @throws InvalidCartLineOption
     */
    public function normalize(int $variantId, array $values): array;
}
