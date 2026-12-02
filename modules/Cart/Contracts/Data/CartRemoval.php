<?php

declare(strict_types=1);

namespace Modules\Cart\Contracts\Data;

final readonly class CartRemoval
{
    public function __construct(
        public CartView $cart,
        public CartLineView $removedLine,
    ) {}
}
