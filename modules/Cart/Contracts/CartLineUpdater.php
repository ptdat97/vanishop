<?php

declare(strict_types=1);

namespace Modules\Cart\Contracts;

use Modules\Cart\Contracts\Data\CartKey;
use Modules\Cart\Contracts\Data\CartLineUpdate;

interface CartLineUpdater
{
    /**
     * Như `Carts::updateLine` (0 = xoá dòng) nhưng trả kèm dòng và số lượng trước khi đổi — nơi cần báo thay đổi (giỏ mini)
     * không phải dựng giỏ trước khi sửa.
     *
     * @throws CartRejected
     */
    public function updateLineWithDetails(CartKey $key, int $lineId, int $quantity): CartLineUpdate;
}
