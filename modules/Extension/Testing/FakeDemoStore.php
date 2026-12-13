<?php

declare(strict_types=1);

namespace Modules\Extension\Testing;

use Modules\Extension\Contracts\DemoStore;

/**
 * `DemoStore` cho test `DemoContent` của plugin: truyền sẵn dữ liệu cần, không phụ thuộc seeder của dự án.
 *
 *   app(MyDemoContent::class)->seed(new FakeDemoStore(products: ['VS-1' => $product->id], categories: ['dam' => $id]));
 */
final readonly class FakeDemoStore implements DemoStore
{
    /**
     * @param  array<string, int>  $products  mã sản phẩm đang bán => id
     * @param  array<string, list<int>>  $images  mã sản phẩm => id ảnh
     * @param  array<string, int>  $categories  slug => id
     * @param  array<string, int>  $customers  email => id
     * @param  array<string, int>  $groups  mã nhóm khách => id
     */
    public function __construct(
        private array $products = [],
        private array $images = [],
        private array $categories = [],
        private array $customers = [],
        private array $groups = [],
    ) {}

    public function productIds(): array
    {
        return array_values($this->products);
    }

    public function activeProductIds(array $codes): array
    {
        return array_intersect_key($this->products, array_flip($codes));
    }

    public function productImages(): array
    {
        return array_filter($this->images, fn (array $ids): bool => $ids !== []);
    }

    public function covers(int $count, int $offset = 0): array
    {
        return array_slice(array_map(fn (array $ids): int => $ids[0], array_values($this->productImages())), $offset, $count);
    }

    public function categoryId(string $slug): ?int
    {
        return $this->categories[$slug] ?? null;
    }

    public function customerId(string $email): ?int
    {
        return $this->customers[$email] ?? null;
    }

    public function customerGroupId(string $code): ?int
    {
        return $this->groups[$code] ?? null;
    }
}
