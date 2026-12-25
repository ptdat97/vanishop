<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Modules\Customer\Events\CustomerMerged;
use Modules\Notification\Application\CustomerMessages;

/**
 * Hồ sơ khách gộp → nhật ký gửi tin chuyển sang hồ sơ được giữ.
 */
final class MoveMergedMessages
{
    public function __construct(private readonly CustomerMessages $messages) {}

    public function handle(CustomerMerged $event): void
    {
        $this->messages->reassign($event->sourceId, $event->targetId);
    }
}
