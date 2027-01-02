<?php

declare(strict_types=1);

namespace Modules\Cart\Application;

use Modules\Cart\Contracts\Data\CartLineView;
use Modules\Cart\Contracts\Data\CartView;
use Modules\Cart\Persistence\Models\Cart;
use Modules\Cart\Persistence\Models\CartLine;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\SellableVariant;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\Data\ResolvedPrice;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\StoreCurrency;

/**
 * Ghép dòng giỏ với catalog, giá hiện tại và số có thể bán của kênh.
 */
final class CartViewBuilder
{
    /** @var array<string, CartView> giỏ đã dựng trong request (scoped), theo trạng thái giỏ */
    private array $built = [];

    /** @var array<int, array<int, int>> tồn kho theo snapshot CartView */
    private array $stockByView = [];

    public function __construct(
        private readonly CatalogReader $catalog,
        private readonly PriceResolver $prices,
        private readonly AvailabilityReader $availability,
    ) {}

    /**
     * Giỏ đã dựng trong request này nếu giỏ chưa đổi: trang giỏ, tính mã giảm giá và báo giá checkout cùng đọc giỏ trong một
     * request. Khoá gồm `lock_version` (mọi thay đổi giỏ đều tăng, đọc mới từ DB mỗi lần), trạng thái, khách, ngôn ngữ, phút.
     */
    public function cached(Cart $cart, string $locale, int $now): CartView
    {
        return $this->built[self::key($cart, $locale, $now)] ?? $this->build($cart, $locale, $now);
    }

    /**
     * Dựng mới (sau khi sửa giỏ, khi khoá giỏ để đặt hàng: luôn kiểm giá và tồn tại thời điểm đó). Bản dựng được nhớ cho
     * các lần đọc sau trong request với cùng trạng thái giỏ: thêm vào giỏ rồi trả giỏ mini/mã giảm giá không dựng lại.
     *
     * `$known`: SKU vừa đọc trong cùng thao tác (kiểm dòng trước khi thêm) — chỉ tra phần còn thiếu.
     *
     * @param  array{sellable?: array<int, SellableVariant>, prices?: array<int, ResolvedPrice>, stock?: array<int, int>, checked?: list<int>}  $known  `checked`: SKU đã tra (vắng trong kết quả = không bán được/không giá)
     */
    public function build(Cart $cart, string $locale, int $now, array $known = []): CartView
    {
        /** @var list<CartLine> $lines */
        $lines = $cart->lines()->get()->all();
        $variantIds = array_values(array_unique(array_map(fn (CartLine $line): int => $line->variant_id, $lines)));
        // Cùng variant có thể nằm ở nhiều dòng (khác tuỳ chọn): đủ hàng xét theo tổng số lượng của variant.
        $variantQuantities = [];
        foreach ($lines as $line) {
            $variantQuantities[$line->variant_id] = ($variantQuantities[$line->variant_id] ?? 0) + $line->quantity;
        }

        $sellable = self::fill($known['sellable'] ?? [], $known['checked'] ?? [], $variantIds, fn (array $ids): array => $this->catalog->sellableVariants($ids, $locale, $now));
        // Giỏ của khách đăng nhập → giá theo nhóm khách (giá thành viên); giỏ vãng lai → giá chung.
        $prices = self::fill($known['prices'] ?? [], $known['checked'] ?? [], $variantIds, fn (array $ids): array => $this->prices->forVariants($ids, new PricingContext($now, customerId: $cart->customer_id, currencyCode: $cart->currency_code)));
        $stock = self::fill($known['stock'] ?? [], $known['checked'] ?? [], $variantIds, fn (array $ids): array => $this->availability->forVariants($ids));

        $subtotal = Money::zero($cart->currency_code);
        $itemCount = 0;
        $views = [];

        foreach ($lines as $line) {
            $variant = $sellable[$line->variant_id] ?? null;
            $price = $prices[$line->variant_id] ?? null;
            $snapshot = $line->unit_price_snapshot === null ? null : Money::of($line->unit_price_snapshot, $cart->currency_code);
            $issues = [];

            if ($variant === null || $price === null) {
                $issues[] = CartLineView::ISSUE_UNAVAILABLE;
                if ($variant !== null && $cart->currency_code !== StoreCurrency::code()) {
                    $issues[] = CartLineView::ISSUE_NOT_IN_MARKET;
                }
            } elseif (($stock[$line->variant_id] ?? 0) < $variantQuantities[$line->variant_id]) {
                $issues[] = CartLineView::ISSUE_INSUFFICIENT_STOCK;
            }
            if ($price !== null && $snapshot !== null && ! $price->amount->equals($snapshot)) {
                $issues[] = CartLineView::ISSUE_PRICE_CHANGED;
            }

            $lineTotal = $price?->amount->multiply($line->quantity);
            if ($lineTotal !== null && $variant !== null) {
                $subtotal = $subtotal->add($lineTotal);
                $itemCount += $line->quantity;
            }

            $views[] = new CartLineView(
                id: $line->id,
                variantId: $line->variant_id,
                quantity: $line->quantity,
                variant: $variant,
                unitPrice: $price?->amount,
                compareAt: $price?->compareAt,
                snapshotPrice: $snapshot,
                lineTotal: $lineTotal,
                issues: $issues,
                options: (array) ($line->meta['options'] ?? []),
                priceListCode: $price?->priceListCode,
                selected: $line->selected && ! in_array(CartLineView::ISSUE_UNAVAILABLE, $issues, true),
                priceDecision: $price?->decision,
            );
        }

        $view = new CartView($cart->public_id, $cart->status->value, $cart->currency_code, $views, $subtotal, $itemCount, (array) ($cart->voucher_codes ?? []), $cart->lock_version);
        $this->built[self::key($cart, $locale, $now)] = $view;
        $this->stockByView[spl_object_id($view)] = $stock;

        return $view;
    }

    /**
     * Reuses catalog and price data while recalculating stock issues for the remaining quantities.
     */
    public function withoutLine(Cart $cart, CartView $view, int $lineId, string $locale, int $now): CartView
    {
        $stock = $this->stockByView[spl_object_id($view)] ?? throw new \LogicException('The cart view has no stock snapshot.');
        $lines = array_values(array_filter($view->lines, fn (CartLineView $line): bool => $line->id !== $lineId));
        if (count($lines) === count($view->lines)) {
            throw new \LogicException('The cart view does not contain the removed line.');
        }

        $variantQuantities = [];
        foreach ($lines as $line) {
            $variantQuantities[$line->variantId] = ($variantQuantities[$line->variantId] ?? 0) + $line->quantity;
        }

        $lines = array_map(function (CartLineView $line) use ($stock, $variantQuantities): CartLineView {
            $issues = array_values(array_filter($line->issues, fn (string $issue): bool => $issue !== CartLineView::ISSUE_INSUFFICIENT_STOCK));
            if ($line->variant !== null && ($stock[$line->variantId] ?? 0) < $variantQuantities[$line->variantId]) {
                $position = array_search(CartLineView::ISSUE_PRICE_CHANGED, $issues, true);
                array_splice($issues, $position === false ? count($issues) : $position, 0, [CartLineView::ISSUE_INSUFFICIENT_STOCK]);
            }

            return new CartLineView(
                id: $line->id,
                variantId: $line->variantId,
                quantity: $line->quantity,
                variant: $line->variant,
                unitPrice: $line->unitPrice,
                compareAt: $line->compareAt,
                snapshotPrice: $line->snapshotPrice,
                lineTotal: $line->lineTotal,
                issues: $issues,
                options: $line->options,
                priceListCode: $line->priceListCode,
                selected: $line->selected,
                priceDecision: $line->priceDecision,
            );
        }, $lines);

        $subtotal = Money::zero($cart->currency_code);
        $itemCount = 0;
        foreach ($lines as $line) {
            if ($line->lineTotal !== null && $line->variant !== null) {
                $subtotal = $subtotal->add($line->lineTotal);
                $itemCount += $line->quantity;
            }
        }

        $updated = new CartView($cart->public_id, $cart->status->value, $cart->currency_code, $lines, $subtotal, $itemCount, $view->voucherCodes, $cart->lock_version);
        $this->built[self::key($cart, $locale, $now)] = $updated;
        $this->stockByView[spl_object_id($updated)] = $stock;

        return $updated;
    }

    /** Bản dựng `$view` của giỏ sau khi chỉ đổi danh sách mã giảm giá. */
    public function withVoucherCodes(Cart $cart, CartView $view, string $locale, int $now): CartView
    {
        $updated = new CartView($view->id, $view->status, $view->currencyCode, $view->lines, $view->subtotal, $view->itemCount, (array) ($cart->voucher_codes ?? []), $cart->lock_version);
        $this->built[self::key($cart, $locale, $now)] = $updated;
        $this->stockByView[spl_object_id($updated)] = $this->stockByView[spl_object_id($view)] ?? throw new \LogicException('The cart view has no stock snapshot.');

        return $updated;
    }

    /**
     * Khoá gồm `lock_version` (mọi thay đổi giỏ đều tăng), trạng thái, khách, ngôn ngữ, phút.
     */
    private static function key(Cart $cart, string $locale, int $now): string
    {
        return implode('|', [$cart->id, $cart->lock_version, $cart->status->value, (int) $cart->customer_id, $locale, intdiv($now, 60)]);
    }

    /**
     * Giá trị đã biết của SKU trong giỏ, tra thêm SKU còn thiếu (một truy vấn cho cả phần thiếu).
     *
     * @template T
     *
     * @param  array<int, T>  $known
     * @param  list<int>  $checked  SKU đã tra, không có trong `$known` = không có giá trị
     * @param  list<int>  $variantIds
     * @param  \Closure(list<int>): array<int, T>  $load
     * @return array<int, T>
     */
    private static function fill(array $known, array $checked, array $variantIds, \Closure $load): array
    {
        $known = array_intersect_key($known, array_flip($variantIds));
        $missing = array_values(array_diff($variantIds, array_keys($known), $checked));

        return $missing === [] ? $known : $known + $load($missing);
    }
}
