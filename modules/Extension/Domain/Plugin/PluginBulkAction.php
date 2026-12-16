<?php

declare(strict_types=1);

namespace Modules\Extension\Domain\Plugin;

enum PluginBulkAction: string
{
    case Install = 'install';
    case Enable = 'enable';
    case Disable = 'disable';
    case Uninstall = 'uninstall';
    case Upgrade = 'upgrade';

    /** Trạng thái cho phép thao tác; Upgrade còn cần manifest mới hơn bản đã cài (`BulkPluginOperations`, `PluginOverview`). */
    public function supports(?PluginStatus $status): bool
    {
        return match ($this) {
            self::Install => $status === null,
            self::Enable => in_array($status, [PluginStatus::Installed, PluginStatus::Disabled, PluginStatus::Draining], true),
            self::Disable => in_array($status, [PluginStatus::Enabled, PluginStatus::Draining], true),
            self::Uninstall => in_array($status, [PluginStatus::Installed, PluginStatus::Disabled, PluginStatus::Failed], true),
            self::Upgrade => $status !== null,
        };
    }
}
