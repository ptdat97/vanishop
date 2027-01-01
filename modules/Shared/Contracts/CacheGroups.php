<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Modules\Shared\Contracts\Data\CacheGroup;

/**
 * Service contract (chỉ giữa module): danh mục phần cache xoá riêng được trong Admin. Module khai lúc boot trong
 * `callAfterResolving(CacheGroups::class, …)` để không tốn gì ở request không mở trang này. Extension cài đặt và dựng trang.
 */
interface CacheGroups
{
    public function define(CacheGroup $group): void;
}
