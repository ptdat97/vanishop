<?php

declare(strict_types=1);

namespace Modules\Promotion\Application\Actions;

final class PercentOffProductAction extends PercentOffAction
{
    public function type(): string
    {
        return 'percent_off_product';
    }

    public function label(): string
    {
        return __('promotion::texts.discount_types.percent_off_product');
    }
}
