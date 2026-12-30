<?php

declare(strict_types=1);

namespace Modules\Cart\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract, chỉ đọc: kiểm lại một đợt bỏ quên đã nhận qua `CartAbandoned`, trước khi nhắc khách.
 */
#[PluginApi]
interface AbandonedCarts
{
    /**
     * Giỏ vẫn mở, còn hàng và khách chưa động vào từ `$lastActivityAt`. Hai tham số lấy nguyên từ event `CartAbandoned`.
     */
    public function isStillAbandoned(string $cartPublicId, string $lastActivityAt): bool;
}
