<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Modules\Shared\Contracts\Data\OperationTask;

/**
 * Service contract: danh mục tác vụ vận hành (Admin → Hệ thống → Tác vụ vận hành). Module khai tác vụ của mình lúc boot,
 * thường trong `callAfterResolving(OperationTasks::class, …)` để không tốn gì ở request không mở trang này; plugin khai qua
 * `PluginServiceProvider::operationTasks()`. Extension cài đặt, ghi nhận lượt chạy và dựng trang.
 */
interface OperationTasks
{
    /**
     * @param  string|null  $pluginId  plugin sở hữu tác vụ (ẩn khi plugin tắt); null = Core
     */
    public function define(OperationTask $task, ?string $pluginId = null): void;
}
