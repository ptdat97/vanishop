<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Modules\Catalog\Application\AdminQueries;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Extension\Contracts\AdminSearchProvider;
use Modules\Extension\Contracts\Data\SearchResult;

/**
 * Nhóm "Sản phẩm" của bảng lệnh Ctrl+K: tìm như danh sách sản phẩm (tên, mã — không dấu), mới sửa trước.
 */
final class ProductAdminSearch implements AdminSearchProvider
{
    public function __construct(private readonly AdminQueries $queries) {}

    public function key(): string
    {
        return 'products';
    }

    public function label(): string
    {
        return __('catalog::texts.admin_search.products');
    }

    public function permission(): string
    {
        return 'catalog.view';
    }

    public function order(): int
    {
        return 20;
    }

    public function search(string $term, int $limit): array
    {
        return $this->queries->products($term, null, [], null, null, $limit)->getCollection()->map(fn (Product $product): SearchResult => new SearchResult(
            $product->translate('name') ?? $product->product_code,
            route('admin.catalog.products.edit', $product),
            implode(' · ', array_filter([$product->product_code, $product->brand?->name, __("catalog::labels.product_status.{$product->status->value}")])),
        ))->values()->all();
    }
}
