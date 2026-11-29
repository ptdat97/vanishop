<?php

declare(strict_types=1);

namespace Modules\Promotion\Application\Actions;

use Modules\Promotion\Contracts\OrderPromotionAction;

final class AmountOffOrderAction extends AmountOffAction implements OrderPromotionAction
{
    public function type(): string
    {
        return 'amount_off_order';
    }

    public function label(): string
    {
        return __('promotion::texts.discount_types.amount_off_order');
    }
}
