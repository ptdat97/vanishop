<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Headless;

use Modules\Extension\Contracts\PluginDirectory;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Storefront\Application\PageCache\PageKind;

/**
 * Tag cache trang (ADR-051, nội bộ) → tài nguyên Storefront API mà storefront ngoài phải làm mới (ADR-065). Tên tài nguyên là
 * đoạn đầu đường dẫn sau `/api/storefront/v1/`: client gắn nhãn mỗi GET đã lưu bằng đoạn đó, không cần biết tag hay plugin.
 * Tag không rõ nguồn thì trả `*`: thà làm mới thừa còn hơn hiện dữ liệu cũ.
 */
final class StaleResources
{
    public const string ALL = '*';

    /** Nơi hiện thẻ sản phẩm, giá, danh mục; cộng thêm mọi tính năng đang bật (combo, lookbook…). */
    private const array CATALOG = ['products', 'categories', 'brands', 'collections', 'pages', 'menus', 'search'];

    private const array CATALOG_FAMILIES = ['product', 'category', 'collection', 'brand', 'catalog', 'media'];

    public function __construct(private readonly PluginDirectory $plugins) {}

    /**
     * @param  list<string>  $tags
     * @return list<string>
     */
    public function of(array $tags): array
    {
        $resources = [];
        foreach ($tags as $tag) {
            // Số tồn đổi mà nhãn còn hàng giữ nguyên: storefront ngoài không có gì để làm mới.
            if (str_starts_with($tag, PageCacheTags::STOCK)) {
                continue;
            }
            $stale = $this->ofTag($tag);
            if ($stale === null) {
                return [self::ALL];
            }
            $resources += array_fill_keys($stale, true);
        }

        return array_keys($resources);
    }

    /**
     * @return list<string>|null null = mọi tài nguyên
     */
    private function ofTag(string $tag): ?array
    {
        [$family, $qualifier] = [...explode(':', $tag, 3), ''];

        return match (true) {
            $tag === PageCacheTags::SITEMAP => ['sitemap'],
            in_array($family, self::CATALOG_FAMILIES, true) => $this->catalog(),
            $family === 'builder' => ['pages'],
            $family === 'menu' => ['menus'],
            // Nhân viên làm mới một loại trang: trang chủ, sản phẩm, danh sách luôn đi kèm tag dữ liệu của chúng.
            $family === 'pages' => match (PageKind::tryFrom($qualifier)) {
                PageKind::Api, null => null,
                PageKind::Content => $this->features(),
                default => [],
            },
            $family === 'settings' => ($stale = $this->ofPlugin($qualifier)) === null ? null : ['store', ...$stale],
            default => $this->ofPlugin($family),
        };
    }

    /**
     * @return list<string>|null
     */
    private function ofPlugin(string $pluginId): ?array
    {
        $resources = $this->plugins->storefrontResources($pluginId);

        // Dữ liệu hiện trên thẻ sản phẩm thì có ở mọi nơi có thẻ.
        return $resources !== null && in_array('products', $resources, true) ? [...$resources, ...$this->catalog()] : $resources;
    }

    /**
     * @return list<string>
     */
    private function catalog(): array
    {
        return [...self::CATALOG, ...$this->features()];
    }

    /**
     * Đoạn đường dẫn của mọi tính năng đang bật; plugin chưa khai tên đều nằm dưới `x`.
     *
     * @return list<string>
     */
    private function features(): array
    {
        return array_values(array_unique(array_map(
            fn (string $feature): string => str_contains($feature, '.') ? 'x' : str_replace('_', '-', $feature),
            array_keys($this->plugins->storefrontFeatures()),
        )));
    }
}
