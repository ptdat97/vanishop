<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Storefront;

use Closure;
use InvalidArgumentException;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Contracts\StorefrontToasts;

/**
 * Toast do plugin khai báo (`storefrontToast()`); khai báo sai báo lỗi ngay lúc boot.
 */
final class StorefrontToastRegistry implements StorefrontToasts
{
    /** @var array<string, array<string, array{message: string, type: string, duration: ?int}>> plugin id → key → khai báo */
    private array $toasts = [];

    /**
     * @param  Closure(): PluginActivation  $activation
     */
    public function __construct(private readonly Closure $activation) {}

    public function add(string $plugin, string $key, string $message, string $type = 'success', ?int $duration = null): void
    {
        if (preg_match('/^[a-z][a-z0-9_-]*$/', $key) !== 1) {
            throw new InvalidArgumentException("storefrontToast: khoá [{$key}] của plugin [{$plugin}] chỉ gồm chữ thường, số, '-' và '_', bắt đầu bằng chữ.");
        }
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("storefrontToast: loại [{$type}] của toast [{$plugin}:{$key}] không hợp lệ (".implode(', ', self::TYPES).').');
        }
        if ($duration !== null && $duration < 0) {
            throw new InvalidArgumentException("storefrontToast: thời gian của toast [{$plugin}:{$key}] không được âm.");
        }
        $this->toasts[$plugin][$key] = compact('message', 'type', 'duration');
    }

    /**
     * @return array<string, array{message: string, type: string, duration: ?int}>
     */
    public function active(): array
    {
        $active = [];
        foreach ($this->toasts as $plugin => $toasts) {
            if (! ($this->activation)()->isActive($plugin)) {
                continue;
            }
            foreach ($toasts as $key => $toast) {
                $active["{$plugin}:{$key}"] = $toast;
            }
        }

        return $active;
    }
}
