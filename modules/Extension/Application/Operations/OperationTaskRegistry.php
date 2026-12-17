<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use LogicException;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\OperationTasks;

/**
 * Danh mục tác vụ vận hành do module và plugin khai (OperationTasks). Mã trùng là lỗi lập trình.
 */
final class OperationTaskRegistry implements OperationTasks
{
    /** @var array<string, OperationTask> */
    private array $tasks = [];

    /** @var array<string, string> mã tác vụ => id plugin */
    private array $plugins = [];

    public function define(OperationTask $task, ?string $pluginId = null): void
    {
        if (isset($this->tasks[$task->key])) {
            throw new LogicException("Tác vụ vận hành [{$task->key}] đã được khai.");
        }
        $this->tasks[$task->key] = $task;
        if ($pluginId !== null) {
            $this->plugins[$task->key] = $pluginId;
        }
    }

    /**
     * @return array<string, OperationTask>
     */
    public function all(): array
    {
        return $this->tasks;
    }

    public function find(string $key): ?OperationTask
    {
        return $this->tasks[$key] ?? null;
    }

    public function pluginOf(string $key): ?string
    {
        return $this->plugins[$key] ?? null;
    }

    /**
     * Tác vụ ứng với một lượt chạy lệnh: cùng tên lệnh và lượt chạy có mọi tuỳ chọn cố định của tác vụ. Nhiều tác vụ khớp
     * (vd. `flush` và `flush --compact`) thì tác vụ nhiều tuỳ chọn hơn thắng.
     *
     * @param  callable(string): bool  $hasOption
     */
    public function match(string $commandName, callable $hasOption): ?OperationTask
    {
        $best = null;
        foreach ($this->tasks as $task) {
            if ($task->commandName() !== $commandName) {
                continue;
            }
            foreach ($task->options() as $option) {
                if (! $hasOption($option)) {
                    continue 2;
                }
            }
            if ($best === null || count($task->options()) > count($best->options())) {
                $best = $task;
            }
        }

        return $best;
    }
}
