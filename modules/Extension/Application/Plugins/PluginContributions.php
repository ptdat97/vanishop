<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Plugins;

use Modules\Extension\Application\Admin\AdminExtensions;

/**
 * Plugin đóng góp gì vào Core ngoài hook: implementation theo tag extension point, phần mở rộng màn hình Admin, domain
 * event đang nghe. Chỉ biết khi provider của plugin đã nạp (plugin đã cài/bật). Dùng cho Admin → Plugin và `vani:plugin:hooks`.
 */
final class PluginContributions
{
    public function __construct(
        private readonly ScopedExtensions $extensions,
        private readonly AdminExtensions $admin,
        private readonly PluginEventListeners $events,
    ) {}

    /**
     * @return array{extension_points: list<array{tag: string, implementation: string}>, admin: list<array{type: string, resource: string, key: string}>, events: list<string>}
     */
    public function of(string $pluginId): array
    {
        $points = [];
        foreach ($this->extensions->contributionsOf($pluginId) as $tag => $implementations) {
            foreach ($implementations as $implementation) {
                $points[] = ['tag' => $tag, 'implementation' => class_basename($implementation)];
            }
        }

        return [
            'extension_points' => $points,
            'admin' => $this->admin->contributionsOf($pluginId),
            'events' => array_map(fn (string $event): string => class_basename($event), $this->events->eventsOf($pluginId)),
        ];
    }
}
