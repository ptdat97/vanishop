<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Infrastructure;

use RuntimeException;

/** Không nhận đăng ký; `$reason` là mã lỗi trả cho client. */
final class SubscriptionRejected extends RuntimeException
{
    public const string ALREADY_IN_STOCK = 'already_in_stock';

    public const string VARIANT_UNAVAILABLE = 'variant_unavailable';

    public const string TOO_MANY = 'too_many_subscriptions';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
