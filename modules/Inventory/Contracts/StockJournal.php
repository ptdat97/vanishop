<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\Shared\Contracts\PluginApi;

/** Đọc sổ biến động tồn. */
#[PluginApi]
interface StockJournal
{
    public const int MAX_ENTRIES = 1000;

    /**
     * Biến động của một SKU, mới nhất trước.
     *
     * @return list<array{id: int, at: ?string, location: string, type: string, on_hand_delta: int, reserved_delta: int, on_hand_after: int, reserved_after: int, reason: ?string, reference: ?string, actor: ?string}>
     */
    public function movements(int $variantId, int $limit = 100, ?int $locationId = null): array;

    /**
     * Biến động làm tăng tồn có phát `StockAdjusted` (nhập kho, chỉnh tay, kiểm kê), cũ nhất trước, từ sau mã `$afterMovementId`.
     * Dùng để bù khi sự kiện bị mất: so `id` với `StockAdjusted::$movementId` đã xử lý.
     *
     * @return list<array{id: int, variant_id: int, type: string, on_hand_delta: int}>
     */
    public function increases(int $afterMovementId, int $limit = self::MAX_ENTRIES): array;
}
