<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Storefront;

use Closure;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Domain\Plugin\StorefrontDeclaration;

/**
 * Đổi qua lại id plugin ↔ tên tính năng trên Storefront API (ADR-065). Bên trong hệ thống dùng id plugin; tên tính năng chỉ ở
 * ranh giới với client. Plugin chưa khai tên thì tên của nó là id plugin.
 */
final class StorefrontFeatureNames
{
    /**
     * @param  Closure(): PluginActivation  $activation
     */
    public function __construct(private readonly ManifestRepository $manifests, private readonly Closure $activation) {}

    public function of(string $pluginId): string
    {
        return $this->declaration($pluginId)->feature ?? $pluginId;
    }

    /** Plugin đang bật cung cấp tính năng; tên lạ trả nguyên (có thể là id của plugin chưa khai tên). */
    public function plugin(string $feature): string
    {
        foreach ($this->manifests->all() as $id => $manifest) {
            if ($manifest->storefront?->feature === $feature && ($this->activation)()->isActive($id)) {
                return $id;
            }
        }

        return $feature;
    }

    /** Đường dẫn của plugin sau `/api/storefront/v1/`: `back-in-stock`, hoặc `x/<plugin>` khi chưa khai tên. */
    public function path(string $pluginId): string
    {
        return $this->declaration($pluginId)?->segment() ?? StorefrontDeclaration::UNNAMED.'/'.str_replace('.', '-', $pluginId);
    }

    /**
     * Tài nguyên hiện dữ liệu của plugin; null = không biết, phải làm mới tất cả.
     *
     * @return list<string>|null
     */
    public function resources(string $pluginId): ?array
    {
        $declaration = $this->declaration($pluginId);

        return $declaration?->refreshes === null ? null : [$declaration->segment(), ...$declaration->refreshes];
    }

    private function declaration(string $pluginId): ?StorefrontDeclaration
    {
        return $this->manifests->find($pluginId)?->storefront;
    }
}
