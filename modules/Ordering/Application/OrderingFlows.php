<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Modules\Extension\Contracts\Data\FlowStep;
use Modules\Ordering\Events\OrderConfirmed;

/**
 * Chốt ① (ADR-046) cho `vani:flows`: xác nhận đơn ({@see OrderCommands::confirm()}) — nhân viên, hàng loạt và tự động hoá
 * của plugin đi chung lệnh này. Thứ tự hook được test đối chiếu với lần xác nhận thật (OrderingFlowsTest).
 */
final class OrderingFlows
{
    public const string CONFIRM = 'ordering.confirm';

    private const string KEY = 'ordering::texts.flows.';

    /**
     * @return list<FlowStep>
     */
    public function confirm(): array
    {
        return [
            FlowStep::core(self::KEY.'read_order', false),
            FlowStep::hook('vani.order.before_confirm', false),
            FlowStep::core(self::KEY.'transition', true),
            FlowStep::core(self::KEY.'audit', false),
            FlowStep::event(OrderConfirmed::class),
        ];
    }
}
