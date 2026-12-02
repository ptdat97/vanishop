<?php

declare(strict_types=1);

namespace Modules\Cart\Contracts\Data;

final readonly class CartLineUpdate
{
    /**
     * @param  CartLineView  $line  dòng sau khi đổi; số lượng 0 → dòng vừa xoá (như trước khi xoá)
     */
    public function __construct(
        public CartView $cart,
        public CartLineView $line,
        public int $previousQuantity,
    ) {}
}
