<?php

declare(strict_types=1);

namespace Modules\Cart\Contracts;

use Modules\Cart\Contracts\Data\CartKey;
use Modules\Cart\Contracts\Data\CartRemoval;

interface CartLineRemover
{
    public function removeLineWithDetails(CartKey $key, int $lineId): CartRemoval;
}
