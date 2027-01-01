<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use LogicException;
use Modules\Shared\Contracts\CacheGroups;
use Modules\Shared\Contracts\Data\CacheGroup;

/**
 * Danh mục phần cache do module khai (CacheGroups). Mã trùng là lỗi lập trình.
 */
final class CacheGroupRegistry implements CacheGroups
{
    /** @var array<string, CacheGroup> */
    private array $groups = [];

    public function define(CacheGroup $group): void
    {
        if (isset($this->groups[$group->key])) {
            throw new LogicException("Phần cache [{$group->key}] đã được khai.");
        }
        $this->groups[$group->key] = $group;
    }

    /**
     * Xếp theo nhóm hiển thị.
     *
     * @return array<string, CacheGroup>
     */
    public function all(): array
    {
        $order = array_flip(CacheGroup::SECTIONS);
        $groups = $this->groups;
        uasort($groups, fn (CacheGroup $a, CacheGroup $b): int => $order[$a->section] <=> $order[$b->section]);

        return $groups;
    }
}
