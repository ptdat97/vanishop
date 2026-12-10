<?php

declare(strict_types=1);

namespace Modules\Promotion\Contracts\Data;

use Modules\Promotion\Contracts\VoucherPromotions;
use Modules\Shared\Contracts\PluginApi;

/**
 * Một khuyến mãi cần mã ({@see VoucherPromotions}). `status`: `active` | `inactive`. `running` = đang chạy tại thời điểm
 * hỏi (đang bật, trong thời gian và khung giờ lặp). `usable` = đang bật và chưa kết thúc — mã phát ra còn dùng được về sau.
 * `managedBy` = id plugin quản lý khuyến mãi (null = tạo ở Admin).
 */
#[PluginApi]
final readonly class VoucherPromotion
{
    public function __construct(
        public int $id,
        public string $name,
        public string $status,
        public ?int $startsAt,
        public ?int $endsAt,
        public bool $running,
        public bool $usable,
        public ?string $managedBy = null,
    ) {}
}
