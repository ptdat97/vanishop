<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature\Fixtures;

use Modules\Notification\Contracts\Data\PendingNotification;
use Modules\Notification\Contracts\RelevanceCheck;
use RuntimeException;

final class FakeRelevanceCheck implements RelevanceCheck
{
    /** @var list<PendingNotification> */
    public static array $asked = [];

    /** `null` = kiểm bị lỗi. */
    public static ?bool $answer = true;

    public function stillRelevant(PendingNotification $notification): bool
    {
        self::$asked[] = $notification;

        return self::$answer ?? throw new RuntimeException('Không đọc được giỏ');
    }
}
