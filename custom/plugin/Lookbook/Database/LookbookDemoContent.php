<?php

declare(strict_types=1);

namespace Plugin\Lookbook\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Modules\Shared\Support\StoreLocale;
use Plugin\Lookbook\Infrastructure\Lookbooks;
use Plugin\Lookbook\Persistence\Lookbook;

/** Hai lookbook demo từ ảnh sản phẩm có sẵn; lookbook đã có (theo slug) không bị ghi đè. */
final class LookbookDemoContent implements DemoContent
{
    public function __construct(private readonly Lookbooks $lookbooks) {}

    public function seed(DemoStore $store): void
    {
        $images = $store->productImages();
        $looks = [
            'he-ruc-ro' => ['Hè rực rỡ', 'Linen, voan hoa và những khoảng trời **xanh**.', 'dam', ['VS-D03', 'VS-S01', 'VS-S02']],
            'cong-so-thanh-lich' => ['Công sở thanh lịch', 'Những bộ đồ mặc từ sáng thứ Hai tới chiều thứ Sáu.', 'set-do', ['VS-S04', 'VS-D02', 'VS-D01', 'VS-S03']],
        ];
        $position = 0;
        foreach ($looks as $slug => [$name, $description, $category, $codes]) {
            $pictures = array_slice(array_merge(...array_map(fn (string $code): array => $images[$code] ?? [], $codes)), 0, 10);
            if ($pictures === [] || Lookbook::query()->where('slug', $slug)->exists()) {
                continue;
            }
            $this->lookbooks->save(null, [
                'slug' => $slug, 'translations' => [StoreLocale::default() => ['name' => $name, 'description' => $description]],
                'cover_media_id' => $pictures[0], 'category_id' => $store->categoryId($category),
                'position' => $position++, 'active' => true,
                'images' => array_map(fn (int $id): array => ['media_id' => $id], $pictures),
            ]);
        }
    }

    public function links(): array
    {
        return ['lookbook' => ['type' => 'url', 'value' => '/lookbook']];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [['type' => 'lookbook_latest', 'config' => ['title' => 'Lookbook', 'limit' => 3], 'position' => 70]];
    }
}
