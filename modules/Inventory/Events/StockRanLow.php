<?php

declare(strict_types=1);

namespace Modules\Inventory\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Có thêm SKU đang bán xuống tới ngưỡng "sắp hết hàng" hoặc hết hàng kể từ lần quét trước (`vani:inventory:notice-low-stock`).
 */
final readonly class StockRanLow implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  string  $batchId  ULID của lần quét, dùng làm khoá chống gửi trùng
     * @param  array<int, int>  $sellable  variant id => số bán được, hết hàng đứng trước
     */
    public function __construct(public string $batchId, public array $sellable) {}
}
