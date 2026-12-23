<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts\Data;

/**
 * Việc nhân viên được làm với hàng giữ mồ côi.
 */
enum HeldAction: string
{
    /** Bỏ giữ, hàng bán lại được. */
    case Release = 'release';

    /** Ghi hàng đã rời kho (trừ tồn). */
    case Commit = 'commit';
}
