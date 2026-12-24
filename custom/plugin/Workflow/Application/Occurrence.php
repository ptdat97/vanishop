<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Carbon\CarbonImmutable;
use Plugin\Workflow\Domain\Triggers;

/**
 * Một lần sự kiện đã xảy ra, dựng lại từ dữ liệu của Core.
 */
final readonly class Occurrence
{
    public function __construct(
        public string $trigger,
        public RunSubject $subject,
        public string $subjectKey,
        public CarbonImmutable $at,
    ) {}

    /** Luật + đối tượng của sự kiện, không phụ thuộc giới hạn số lần hay khách hiện tại của đơn. */
    public static function identity(int $ruleId, string $trigger, RunSubject $subject): string
    {
        $target = match ($trigger) {
            Triggers::CUSTOMER_REGISTERED => "customer:{$subject->customerId}",
            Triggers::SHIPMENT_STATUS_CHANGED => "shipment:{$subject->shipmentId}|to:".($subject->data['shipment_to'] ?? ''),
            Triggers::RETURN_REQUESTED, Triggers::RETURN_RESOLVED => 'return:'.($subject->data['return_id'] ?? ''),
            default => "order:{$subject->orderId}",
        };

        return "{$ruleId}|{$trigger}|{$target}";
    }
}
