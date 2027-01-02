<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Plugins;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Modules\Extension\Application\Checkout\CheckoutFieldRegistry;
use Modules\Extension\Application\Storefront\StorefrontFeatureNames;
use Modules\Extension\Application\Storefront\StorefrontFeatureRegistry;
use Modules\Extension\Contracts\Data\PluginInfo;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Shared\Contracts\Settings;
use Throwable;

final class PluginDirectoryService implements PluginDirectory
{
    /** Kiểu cài đặt không bao giờ công khai: bí mật, id media nội bộ. */
    private const array PRIVATE_SETTING_TYPES = ['secret', 'media'];

    public function __construct(
        private readonly ManifestRepository $manifests,
        private readonly PluginActivation $activation,
        private readonly PluginAssets $assets,
        private readonly StorefrontFeatureRegistry $storefront,
        private readonly Settings $settings,
        private readonly CheckoutFieldRegistry $checkoutFields,
        private readonly StorefrontFeatureNames $names,
    ) {}

    public function find(string $pluginId): ?PluginInfo
    {
        $manifest = $this->manifests->find($pluginId);
        if ($manifest === null) {
            return null;
        }

        return new PluginInfo(
            id: $manifest->id,
            name: $manifest->name[App::getLocale()] ?? $manifest->name['*'] ?? (string) (array_values($manifest->name)[0] ?? $manifest->id),
            version: $manifest->version,
            kind: $manifest->kind,
            enabled: $this->activation->isActive($pluginId),
            author: $manifest->author,
        );
    }

    public function asset(string $pluginId, string $path): ?string
    {
        return $this->assets->url($pluginId, $path);
    }

    public function storefrontFeatures(): array
    {
        $features = [];
        foreach ($this->storefront->all() as $pluginId => $keys) {
            if (! $this->activation->isActive($pluginId)) {
                continue;
            }
            $public = [];
            foreach ($this->settings->definitions($pluginId) as $definition) {
                if (in_array($definition->key, $keys, true) && ! in_array($definition->type, self::PRIVATE_SETTING_TYPES, true)) {
                    $public[$definition->key] = $this->settings->get($pluginId, $definition->key);
                }
            }
            $features[$this->names->of($pluginId)] = $public;
        }
        ksort($features);

        return $features;
    }

    public function featureOf(string $pluginId): string
    {
        return $this->names->of($pluginId);
    }

    public function pluginOf(string $feature): string
    {
        return $this->names->plugin($feature);
    }

    public function byFeature(array $byPlugin): array
    {
        return array_combine(array_map($this->featureOf(...), array_keys($byPlugin)), $byPlugin);
    }

    public function byPlugin(array $byFeature): array
    {
        return array_combine(array_map($this->pluginOf(...), array_keys($byFeature)), $byFeature);
    }

    public function storefrontResources(string $pluginId): ?array
    {
        return $this->names->resources($pluginId);
    }

    public function checkoutFields(?object $context = null): array
    {
        $fields = [];
        foreach ($this->checkoutFields->plugins() as $pluginId) {
            if (! $this->activation->isActive($pluginId)) {
                continue;
            }
            try {
                $resolved = $this->checkoutFields->resolve($pluginId, $context);
            } catch (Throwable $exception) {
                // Lỗi của một plugin không làm hỏng checkout: bỏ trường của plugin đó ở lần này.
                report($exception);
                Log::warning('Trường checkout của plugin lỗi — bỏ qua.', ['plugin' => $pluginId]);

                continue;
            }
            if ($resolved !== []) {
                $fields[$pluginId] = $resolved;
            }
        }
        ksort($fields);

        return $fields;
    }
}
