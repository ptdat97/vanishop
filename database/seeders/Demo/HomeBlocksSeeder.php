<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Modules\Storefront\Application\PageBlocks;
use RuntimeException;

/**
 * Bố cục trang chủ demo: khối "Hàng mới về" của Core cộng khối demo mà plugin đang bật khai báo
 * (`DemoContent::homeBlocks()`), xếp theo `position`. Ghi đè bố cục đã lưu.
 */
final class HomeBlocksSeeder extends Seeder
{
    public function run(CurrentContext $context, BuilderEngine $builder, PageBlocks $blocks, Extensions $extensions, SeededDemoStore $store): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('HomeBlocksSeeder không chạy ở production.');
        }

        $context->runAs(ContextScope::system('demo home blocks seeder'), fn () => $builder->save($this->homeBlocks($blocks, $extensions, $store)));
    }

    /** @return list<array{type: string, config: array<string, mixed>}> */
    private function homeBlocks(PageBlocks $blocks, Extensions $extensions, SeededDemoStore $store): array
    {
        $candidates = [['type' => 'product_grid', 'config' => ['title' => 'Hàng mới về', 'source' => 'category', 'slug' => CatalogSeeder::NEW_ARRIVALS, 'limit' => 8], 'position' => 30]];
        foreach ($extensions->tagged(DemoContent::TAG) as $content) {
            if ($content instanceof DemoContent) {
                array_push($candidates, ...$content->homeBlocks($store));
            }
        }
        $available = $blocks->types();
        $candidates = array_values(array_filter($candidates, fn (array $block): bool => isset($available[$block['type']])));
        usort($candidates, fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return array_map(fn (array $block): array => ['type' => $block['type'], 'config' => $block['config']], $candidates);
    }
}
