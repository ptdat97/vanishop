<?php

declare(strict_types=1);

namespace Modules\Extension\Console;

use Illuminate\Console\Command;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Extension\Application\Hooks\HookRegistry;
use Modules\Extension\Application\Plugins\PluginContributions;

final class PluginHooksCommand extends Command
{
    protected $signature = 'vani:plugin:hooks {plugin? : Chỉ hiển thị hook mà plugin này nghe, kèm phần plugin đóng góp (extension point, Admin, event)}';

    protected $description = 'Liệt kê hook đã khai báo và listener (Core/plugin)';

    public function handle(HookRegistry $registry, HookManager $hooks, PluginContributions $contributions): int
    {
        $owners = $hooks->listenerOwners();
        $filter = $this->argument('plugin');
        $rows = [];

        // Hook cụ thể có listener nhưng chỉ được bao bởi khai báo mẫu (điểm tự động) cũng được liệt kê.
        $definitions = $registry->all();
        foreach (array_keys($owners) as $name) {
            $definitions[$name] ??= $registry->get($name);
        }
        ksort($definitions);

        foreach (array_filter($definitions) as $name => $definition) {
            $listeners = array_map(fn (?string $owner): string => $owner ?? 'core', $owners[$name] ?? []);

            if ($filter !== null && ! in_array($filter, $listeners, true)) {
                continue;
            }

            $rows[] = [$name, $definition->type->value, $definition->public ? 'public' : 'internal', $definition->stability, $definition->transaction ? 'yes' : '-', $definition->since, implode(', ', $listeners) ?: '-'];
        }

        $this->table(['Hook', 'Type', 'Visibility', 'Stability', 'Transaction', 'Since', 'Listeners'], $rows);

        if ($filter !== null) {
            $this->contributions($contributions->of($filter));
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{extension_points: list<array{tag: string, implementation: string}>, admin: list<array{type: string, resource: string, key: string}>, events: list<string>}  $contributed
     */
    private function contributions(array $contributed): void
    {
        $rows = [
            ...array_map(fn (array $point): array => ['extension point', $point['tag'], $point['implementation']], $contributed['extension_points']),
            ...array_map(fn (array $item): array => ['admin', "{$item['resource']}.{$item['type']}", $item['key']], $contributed['admin']),
            ...array_map(fn (string $event): array => ['event', $event, 'onEvent'], $contributed['events']),
        ];
        $this->line('');
        $this->table(['Đóng góp', 'Điểm', 'Implementation / khoá'], $rows === [] ? [['-', '-', '-']] : $rows);
    }
}
