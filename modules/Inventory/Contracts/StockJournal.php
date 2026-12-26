<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use DateTimeInterface;
use Modules\Shared\Contracts\PluginApi;

/** Đọc sổ biến động tồn. */
#[PluginApi]
interface StockJournal
{
    public const int MAX_ENTRIES = 1000;

    /**
     * Biến động của một SKU, mới nhất trước.
     *
     * @return list<array{id: int, at: ?string, location: string, type: string, on_hand_delta: int, reserved_delta: int, on_hand_after: int, reserved_after: int, cause: ?string, reason: ?string, reference: ?string, actor: ?string}>
     */
    public function movements(int $variantId, int $limit = 100, ?int $locationId = null): array;

    /**
     * Biến động làm tăng tồn có phát `StockAdjusted` (nhập kho, chỉnh tay, kiểm kê), cũ nhất trước, từ sau mã `$afterMovementId`.
     * Dùng để bù khi sự kiện bị mất: so `id` với `StockAdjusted::$movementId` đã xử lý.
     *
     * @return list<array{id: int, variant_id: int, type: string, on_hand_delta: int}>
     */
    public function increases(int $afterMovementId, int $limit = self::MAX_ENTRIES): array;

    /**
     * Số lượng tồn giảm trong [from, to) mà không do bán, chuyển kho hay nguồn ngoài đồng bộ, cộng theo SKU và loại lý do:
     * `damaged` hỏng, `lost` mất, `sample` hàng mẫu, `count` đếm lại ra ít hơn, `other` khác. Chỉ tính phần giảm: đếm lại ra
     * nhiều hơn không bù trừ vào đây.
     *
     * @return array<int, array<string, int>> variant id => loại lý do => số lượng (> 0)
     */
    public function reductions(DateTimeInterface $from, DateTimeInterface $to): array;
}
