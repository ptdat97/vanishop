<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use RuntimeException;

/** Không nhận đánh giá; `$reason` là mã lỗi trả cho client. */
final class ReviewRejected extends RuntimeException
{
    public const string ALREADY_REVIEWED = 'already_reviewed';

    public const string REVIEW_CLOSED = 'review_window_closed';

    public const string EDIT_CLOSED = 'edit_window_closed';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
