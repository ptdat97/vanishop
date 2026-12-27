<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Catalog\Contracts\Data\VariantData;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Pricing\Contracts\Data\PriceDecision;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\Data\ResolvedPrice;
use Modules\Pricing\Contracts\PriceListNames;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Giải thích giá đang bán của SKU cho nhân viên: cùng PriceResolver với giỏ/checkout, chỉ đọc. Giá đã chụp của đơn xem ở trang đơn.
 */
final readonly class PriceExplanations
{
    public function __construct(
        private PriceVariantSearch $search,
        private VariantDirectory $variants,
        private PriceResolver $prices,
        private PriceListNames $lists,
        private MoneyFormatter $money,
    ) {}

    /**
     * SKU khớp `$text` (SKU, mã hoặc tên sản phẩm), mỗi dòng kèm lý do có giá.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(string $text, ?int $customerGroupId, int $perPage): LengthAwarePaginator
    {
        $page = $this->search->ordered($this->search->matching($text))->select('i.variant_id')->paginate($perPage)->withQueryString();
        $ids = $page->getCollection()->map(fn (object $row): int => (int) $row->variant_id)->all();
        $found = $this->variants->find($ids);
        $prices = $this->prices->forVariants($ids, new PricingContext(time(), customerGroupId: $customerGroupId));
        $names = $this->lists->names($this->codes($prices));

        return $page->setCollection(collect(array_values(array_map(
            fn (int $id): array => $this->row($id, $found[$id] ?? null, $prices[$id] ?? null, $names),
            $ids,
        ))));
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function row(int $id, ?VariantData $variant, ?ResolvedPrice $price, array $names): array
    {
        return [
            'id' => $id,
            'sku' => $variant->sku ?? "#{$id}",
            'product' => $variant === null ? null : trim($variant->productName.' '.VariantOptionsText::label($variant->options)),
            ...$this->explain($price, $names),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return array{price: ?string, compare_at: ?string, reason: string, candidates: list<array<string, mixed>>, excluded: list<string>}
     */
    private function explain(?ResolvedPrice $price, array $names): array
    {
        if ($price === null) {
            return ['price' => null, 'compare_at' => null, 'reason' => __('pricing::labels.explain.no_price'), 'candidates' => [], 'excluded' => []];
        }
        $decision = $price->decision ?? new PriceDecision('', PriceDecision::REASON_STRATEGY);
        $name = fn (string $code): string => $names[$code] ?? $code;

        return [
            'price' => $this->money->format($price->amount),
            'compare_at' => $price->compareAt === null ? null : $this->money->format($price->compareAt),
            'reason' => __("pricing::texts.explain.reason.{$decision->reason}", ['list' => $name($price->priceListCode), 'strategy' => $decision->strategy]),
            'candidates' => array_map(fn (array $candidate): array => [
                'code' => $candidate['price_list_code'],
                'name' => $name($candidate['price_list_code']),
                'priority' => $candidate['priority'],
                'amount' => $this->money->formatAmount($candidate['amount'], $price->amount->currency->code),
                'selected' => $candidate['outcome'] === PriceDecision::OUTCOME_SELECTED,
                'outcome' => __("pricing::texts.explain.outcome.{$candidate['outcome']}"),
            ], $decision->candidates),
            'excluded' => array_map(fn (array $excluded): string => __("pricing::texts.explain.excluded.{$excluded['reason']}", ['list' => $name($excluded['price_list_code'])]), $decision->excluded),
        ];
    }

    /**
     * @param  array<int, ResolvedPrice>  $prices
     * @return list<string>
     */
    private function codes(array $prices): array
    {
        return array_values(array_unique(array_merge(...array_values(array_map(fn (ResolvedPrice $price): array => [
            $price->priceListCode,
            ...array_column($price->decision->candidates ?? [], 'price_list_code'),
            ...array_column($price->decision->excluded ?? [], 'price_list_code'),
        ], $prices)))));
    }
}
