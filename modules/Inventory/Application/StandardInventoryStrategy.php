<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Modules\Inventory\Contracts\InventoryStrategy;

final class StandardInventoryStrategy implements InventoryStrategy
{
    public const string CODE = 'standard';

    public function code(): string
    {
        return self::CODE;
    }

    public function adjust(array $standardAts): array
    {
        return $standardAts;
    }
}
