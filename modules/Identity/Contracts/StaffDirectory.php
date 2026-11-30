<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface StaffDirectory
{
    /** @return array<int, string> */
    public function eligibleFor(string $permission): array;
}
