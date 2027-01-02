<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Storefront;

use Closure;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Contracts\AccountPages;
use Modules\Shared\Support\LocalizedUrls;

/**
 * Mục do plugin thêm vào menu tài khoản khách của native storefront (`accountPage()`, ADR-030 §4.B).
 */
final class AccountPageRegistry implements AccountPages
{
    /** @var array<string, array{plugin: string, key: string, label: string, route: string, order: int}> */
    private array $pages = [];

    /**
     * @param  Closure(): PluginActivation  $activation
     */
    public function __construct(private readonly Closure $activation) {}

    public function add(string $plugin, string $key, string $label, string $route, int $order = 500): void
    {
        $this->pages["{$plugin}:{$key}"] = compact('plugin', 'key', 'label', 'route', 'order');
    }

    /**
     * @return list<array{key: string, plugin: string, page: string, label: string, order: int, url: string}>
     */
    public function active(): array
    {
        $pages = array_filter($this->pages, fn (array $page): bool => ($this->activation)()->isActive($page['plugin']) && app('router')->has($page['route']));
        usort($pages, fn (array $a, array $b): int => [$a['order'], $a['label']] <=> [$b['order'], $b['label']]);

        return array_map(fn (array $page): array => [
            'key' => "{$page['plugin']}:{$page['key']}", 'plugin' => $page['plugin'], 'page' => $page['key'],
            'label' => $page['label'], 'order' => $page['order'], 'url' => LocalizedUrls::route($page['route']),
        ], $pages);
    }
}
