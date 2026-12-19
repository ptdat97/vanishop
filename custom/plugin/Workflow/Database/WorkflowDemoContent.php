<?php

declare(strict_types=1);

namespace Plugin\Workflow\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Plugin\Workflow\Application\RuleService;
use Plugin\Workflow\Persistence\WorkflowRule;

/** Tạo các luật mẫu và bật hai luật không cần chọn thêm gì: ghi chú đơn COD lớn, gắn nhãn khách có đơn hoàn về. */
final class WorkflowDemoContent implements DemoContent
{
    public function __construct(private readonly RuleService $rules) {}

    public function seed(DemoStore $store): void
    {
        // Đã có luật mẫu: cửa hàng tự bật/tắt, không đổi lại.
        if (WorkflowRule::query()->whereNotNull('template')->exists()) {
            return;
        }
        $this->rules->createTemplates();
        foreach (WorkflowRule::query()->whereIn('template', ['high_value_cod', 'returned_shipment'])->get() as $rule) {
            $this->rules->setActive($rule, true);
        }
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [];
    }
}
