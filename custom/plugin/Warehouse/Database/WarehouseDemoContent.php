<?php

declare(strict_types=1);

namespace Plugin\Warehouse\Database;

use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Modules\Inventory\Contracts\Data\LocationData;
use Modules\Inventory\Contracts\LocationRegistry;
use Plugin\Warehouse\Application\TransferService;
use Plugin\Warehouse\Persistence\Transfer;

/** Bốn phiếu chuyển từ kho online ra cửa hàng: đã nhận (thiếu một cái), đang trên đường, chờ gửi, đã huỷ. */
final class WarehouseDemoContent implements DemoContent
{
    private const string REFERENCE = 'DEMO-CK-';

    public function __construct(private readonly TransferService $transfers, private readonly LocationRegistry $locations, private readonly VariantDirectory $variants) {}

    public function seed(DemoStore $store): void
    {
        $active = array_filter($this->locations->all(), fn (LocationData $location): bool => $location->status === 'active' && $location->managesOnHand());
        $warehouse = array_find($active, fn (LocationData $location): bool => $location->shipsOnlineOrders);
        $shop = array_find($active, fn (LocationData $location): bool => $location->type === 'store');
        $productId = array_values($store->activeProductIds(['VS-A02']))[0] ?? null;
        $variantIds = $productId === null ? [] : $this->variants->variantIdsOf([$productId])[$productId] ?? [];
        if ($warehouse === null || $shop === null || $warehouse->id === $shop->id || $variantIds === [] || Transfer::query()->where('reference', 'like', self::REFERENCE.'%')->exists()) {
            return;
        }
        $create = fn (int $number, int $quantity, string $note): Transfer => $this->transfers->create($warehouse, $shop, array_fill_keys($variantIds, $quantity), $note, self::REFERENCE.$number);

        $received = $create(1, 2, 'Bổ sung áo polo cho cửa hàng');
        $this->transfers->ship($received);
        $this->transfers->receive($received->refresh(), [$variantIds[0] => 1]);
        $this->transfers->ship($create(2, 1, 'Cửa hàng xin thêm size bán chạy'));
        $create(3, 2, 'Chuẩn bị trưng bày cuối tuần');
        $this->transfers->cancel($create(4, 1, 'Tạo nhầm cửa hàng nhận'), 'Tạo nhầm cửa hàng nhận');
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
