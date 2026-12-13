<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

use Modules\Shared\Contracts\PluginApi;

/** Resolve image sources for editorial content in Blade and Storefront API. */
#[PluginApi]
interface ContentImages
{
    /**
     * @param  array<int|string, array{desktop: int, mobile?: int}>  $pairs
     * @param  list<string>  $presets
     * @return array<int|string, array{desktop: array{url: string, srcset: string, width: ?int, height: ?int}, mobile?: array{url: string, srcset: string, width: ?int, height: ?int}}>
     */
    public function resolve(array $pairs, array $presets = []): array;
}
