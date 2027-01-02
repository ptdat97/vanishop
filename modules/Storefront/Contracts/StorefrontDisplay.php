<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts;

use Modules\Shared\Contracts\PluginApi;
use Modules\Storefront\Contracts\Data\Badge;
use Modules\Storefront\Contracts\Data\Notice;

/**
 * Extension point (tag `vani.storefront.display`, ADR-065 §4): nhãn và thông báo **chỉ để hiện**. Blade, headless và app in
 * theo một khuôn chung nên plugin thêm nhãn mà không client nào phải sửa. Cần nút bấm hay bố cục riêng thì dùng slot và
 * endpoint; cần số liệu thô cho client thì dùng {@see StorefrontEnricher}.
 *
 * Chạy sau enricher, nên đọc được `extensions` mà plugin vừa gắn. Nhận cả danh sách một lần (tránh N+1). Lỗi → Core bỏ
 * phần của plugin đó.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
interface StorefrontDisplay
{
    public const string TAG = 'vani.storefront.display';

    /** Tài nguyên → loại phần tử nhận được. */
    public const array RESOURCES = [
        'product_card' => [Badge::class],
        'product' => [Badge::class, Notice::class],
        'cart' => [Notice::class],
    ];

    /**
     * @return list<string> khoá của {@see self::RESOURCES}
     */
    public function resources(): array;

    /**
     * @param  list<array<string, mixed>>  $items  như `StorefrontEnricher::enrich()`, kèm `extensions`
     * @return array<int|string, list<Badge|Notice>> id → phần tử cần hiện (bỏ qua phần tử không có gì)
     */
    public function display(string $resource, array $items, string $locale): array;
}
