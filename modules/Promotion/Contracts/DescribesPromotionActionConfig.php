<?php

declare(strict_types=1);

namespace Modules\Promotion\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Cho phép action của plugin cung cấp ví dụ cấu hình trên form Promotion của Admin.
 */
#[PluginApi]
interface DescribesPromotionActionConfig extends PromotionAction
{
    /** @return array<string, mixed> */
    public function configExample(): array;
}
