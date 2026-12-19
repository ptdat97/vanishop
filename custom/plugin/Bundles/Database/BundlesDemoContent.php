<?php

declare(strict_types=1);

namespace Plugin\Bundles\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Plugin\Bundles\Application\Bundles;
use Plugin\Bundles\Persistence\Bundle;

/** Combo demo: khách chọn biến thể từng món, mua đủ bộ thì giảm (khác set bán một SKU của Core). */
final class BundlesDemoContent implements DemoContent
{
    public function __construct(private readonly Bundles $bundles) {}

    public function seed(DemoStore $store): void
    {
        $sets = [
            ['combo-ao-thun-vay-xoe', 'Áo thun và váy xoè', 'Tự chọn màu, size, chất liệu từng món, mua đủ đôi giảm 10%.', 10, ['VS-A03', 'VS-V02']],
            ['combo-cuoi-tuan-3-mon', 'Cuối tuần 3 món', 'Áo polo, chân váy jean và khăn lụa, mua đủ bộ giảm 15%.', 15, ['VS-A02', 'VS-V03', 'VS-K01']],
        ];
        $covers = $store->productImages();
        foreach ($sets as $position => [$slug, $name, $description, $percent, $codes]) {
            if (Bundle::query()->where('slug', $slug)->exists()) {
                continue;
            }
            $ids = $store->activeProductIds($codes);
            if (count($ids) !== count($codes)) {
                continue;
            }
            $items = array_map(fn (string $code): array => ['product_id' => $ids[$code], 'quantity' => 1], $codes);
            $this->bundles->save([
                'slug' => $slug, 'name' => $name, 'description' => $description, 'image_media_id' => $covers[$codes[0]][0] ?? null,
                'discount_percent' => $percent, 'active' => true, 'starts_at' => null, 'ends_at' => null,
                'position' => $position, 'items' => $items,
            ]);
        }
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [];
    }
}
