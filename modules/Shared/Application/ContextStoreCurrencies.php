<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Contracts\StoreCurrencies;

final readonly class ContextStoreCurrencies implements StoreCurrencies
{
    public function __construct(private CurrentContext $context, private Markets $markets) {}

    public function current(): string
    {
        return $this->context->currencyCode();
    }

    public function all(): array
    {
        return $this->markets->currencies();
    }
}
