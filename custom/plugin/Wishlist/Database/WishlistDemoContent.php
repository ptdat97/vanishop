<?php

declare(strict_types=1);

namespace Plugin\Wishlist\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Plugin\Wishlist\Infrastructure\Wishlists;

/** Danh sách yêu thích của khách demo `lan.nguyen@example.com`, có cả mẫu đang hết hàng để thử báo có hàng lại. */
final class WishlistDemoContent implements DemoContent
{
    public function __construct(private readonly Wishlists $wishlists) {}

    public function seed(DemoStore $store): void
    {
        $customerId = $store->customerId('lan.nguyen@example.com');
        if ($customerId !== null && $this->wishlists->ids($customerId) === []) {
            $this->wishlists->add($customerId, array_values($store->activeProductIds(['VS-D02', 'VS-D06', 'VS-S04', 'VS-A05'])));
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
