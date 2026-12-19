<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Modules\Catalog\Contracts\CategoryDirectory;
use Modules\Catalog\Contracts\Data\VariantData;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Customer\Contracts\Data\CustomerSegment;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\OrderReader;

/**
 * Đọc lại dữ liệu của đối tượng qua contract, mỗi thứ một lần cho một lượt xét.
 */
final class SubjectReader
{
    private ?OrderData $order = null;

    /** @var list<int>|null */
    private ?array $variantIds = null;

    /** @var array{orders_count: int, total_spent: int, first_order_at: ?string, last_order_at: ?string}|null */
    private ?array $stats = null;

    private ?CustomerSegment $segment = null;

    private bool $orderLoaded = false;

    public function __construct(
        public readonly RunSubject $subject,
        private readonly OrderReader $orders,
        private readonly CustomerSegments $segments,
        private readonly VariantDirectory $variants,
        private readonly CategoryDirectory $categories,
    ) {}

    public function order(): ?OrderData
    {
        if (! $this->orderLoaded) {
            $this->order = $this->subject->orderId === null ? null : $this->orders->find($this->subject->orderId);
            $this->orderLoaded = true;
        }

        return $this->order;
    }

    /**
     * @return list<int>
     */
    public function variantIds(): array
    {
        return $this->variantIds ??= $this->subject->orderId === null ? [] : array_values(array_unique(array_map(
            fn (OrderLineData $line): int => $line->variantId, $this->orders->lines($this->subject->orderId))));
    }

    /**
     * @return list<int>
     */
    public function categoryIds(): array
    {
        $productIds = array_values(array_unique($this->variants->productIdsOf($this->variantIds())));

        return array_values(array_unique(array_merge([], ...array_values($this->categories->idsForProducts($productIds)))));
    }

    /**
     * @return list<int>
     */
    public function brandIds(): array
    {
        return array_values(array_unique(array_filter(array_map(fn (VariantData $variant): ?int => $variant->brandId, $this->variants->find($this->variantIds())))));
    }

    /**
     * @return array{orders_count: int, total_spent: int, first_order_at: ?string, last_order_at: ?string}|null
     */
    public function customerStats(): ?array
    {
        return $this->subject->customerId === null ? null : ($this->stats ??= $this->orders->customerStats($this->subject->customerId));
    }

    public function segment(): ?CustomerSegment
    {
        return $this->subject->customerId === null ? null : ($this->segment ??= $this->segments->segmentOf($this->subject->customerId));
    }
}
