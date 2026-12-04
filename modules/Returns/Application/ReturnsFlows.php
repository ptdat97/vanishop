<?php

declare(strict_types=1);

namespace Modules\Returns\Application;

use Modules\Extension\Contracts\Data\FlowStep;

/**
 * Chốt ③ (ADR-046) cho `vani:flows`: CSKH duyệt yêu cầu đổi/trả ({@see ReturnService::transition()}). Tự duyệt của
 * `ReturnPolicy` lúc tạo yêu cầu qua cùng hook chặn. Thứ tự hook được test đối chiếu (ReturnsFlowsTest).
 */
final class ReturnsFlows
{
    public const string APPROVE = 'returns.approve';

    private const string KEY = 'returns::texts.flows.';

    /**
     * @return list<FlowStep>
     */
    public function approve(): array
    {
        return [
            FlowStep::core(self::KEY.'lock_return', true),
            FlowStep::hook('vani.service.returns.view', true),
            FlowStep::hook('vani.returns.before_approve', true),
            FlowStep::core(self::KEY.'move_approved', true),
        ];
    }
}
