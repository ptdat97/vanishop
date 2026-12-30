<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Support\Facades\App;
use Modules\Cart\Contracts\CartRejected;
use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Cart\Contracts\Data\CartLineView;
use Modules\Cart\Contracts\Data\CartSettings;
use Modules\Cart\Contracts\Data\CartView;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\Data\PromotionLine;
use Modules\Promotion\Contracts\PromotionEngine;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreCurrency;
use Modules\Shared\Support\StoreLocale;

/**
 * Link giỏ dựng sẵn: nhân viên chọn món và mã giảm giá, gửi khách một link; khách xem rồi tự thêm vào giỏ (ADR-033 mục 6).
 * Danh sách món nằm trọn trong link (`items=<variant>:<số lượng>,…&voucher=<mã>`), không lưu ở server và không mang giá: giá,
 * tồn, điều kiện của mã luôn tính tại lúc khách mở và lúc thêm. Trang Blade, Storefront API và Admin cùng đi qua đây.
 */
final readonly class CartLink
{
    /** Số món khác nhau tối đa trong một link. */
    public const int MAX_ITEMS = 10;

    public function __construct(
        private Carts $carts,
        private CartVoucher $vouchers,
        private CatalogReader $catalog,
        private PriceResolver $prices,
        private AvailabilityReader $availability,
        private PromotionEngine $promotions,
        private SetLineItems $setItems,
        private MoneyFormatter $money,
        private CurrentContext $context,
        private Settings $settings,
    ) {}

    /**
     * URL gửi khách, ở ngôn ngữ mặc định của cửa hàng.
     *
     * @param  array<int, int>  $quantities  variant id => số lượng
     */
    public function url(array $quantities, ?string $voucher): string
    {
        $items = implode(',', array_map(fn (int $id, int $quantity): string => "{$id}:{$quantity}", array_keys($quantities), $quantities));

        // Giữ `:` và `,` để link gửi qua tin nhắn đọc được; hai ký tự này hợp lệ trong query.
        return LocalizedUrls::route('storefront.cart.link', locale: StoreLocale::default()).'?items='.$items
            .($voucher === null ? '' : '&voucher='.rawurlencode($voucher));
    }

    /**
     * Món trong link với giá và tình trạng hàng hiện tại. Không tạo và không đổi giỏ. `issue` khác null thì món không thêm được.
     *
     * @param  array<int, int>  $quantities
     * @return array{items: list<array<string, mixed>>, subtotal: array<string, mixed>, addable: bool, voucher_code: string|null}
     */
    public function preview(array $quantities, ?string $voucher): array
    {
        $currency = $this->context->currencyCode();
        $now = now()->getTimestamp();
        $quantities = $this->withinLimit($quantities);
        $ids = array_keys($quantities);
        $variants = $this->catalog->sellableVariants($ids, App::getLocale(), $now);
        $prices = $this->prices->forVariants($ids, new PricingContext($now, customerId: $this->customerId(), currencyCode: $currency));
        $stock = $this->availability->forVariants($ids);
        $components = $this->setItems->forLines(array_combine($ids, array_map(fn (int $id): array => ['variant_id' => $id, 'quantity' => $quantities[$id]], $ids)));

        $subtotal = Money::zero($currency);
        $items = [];
        foreach ($quantities as $id => $quantity) {
            $variant = $variants[$id] ?? null;
            $price = $prices[$id] ?? null;
            $issue = match (true) {
                $variant === null => CartLineView::ISSUE_UNAVAILABLE,
                $price === null => $currency === StoreCurrency::code() ? CartLineView::ISSUE_UNAVAILABLE : CartLineView::ISSUE_NOT_IN_MARKET,
                ($stock[$id] ?? 0) < $quantity => CartLineView::ISSUE_INSUFFICIENT_STOCK,
                default => null,
            };
            $total = $price?->amount->multiply($quantity);
            if ($issue === null && $total !== null) {
                $subtotal = $subtotal->add($total);
            }
            $items[] = [
                'variant_id' => $id,
                'quantity' => $quantity,
                'sku' => $variant?->sku,
                'product' => $variant === null ? null : [
                    'slug' => $variant->slug,
                    'name' => $variant->name,
                    'variant_options' => $variant->options,
                    'variant_label' => VariantOptionsText::label($variant->options),
                    'image_url' => $variant->imageUrl,
                ],
                'unit_price' => $price === null ? null : $this->money->toArray($price->amount),
                'compare_at' => $price?->compareAt === null ? null : $this->money->toArray($price->compareAt),
                'line_total' => $total === null ? null : $this->money->toArray($total),
                'issue' => $issue,
                'components' => $components[$id] ?? [],
            ];
        }

        return [
            'items' => $items,
            // Tạm tính của các món thêm được, chưa trừ mã.
            'subtotal' => $this->money->toArray($subtotal),
            'addable' => in_array(null, array_column($items, 'issue'), true),
            'voucher_code' => $voucher,
        ];
    }

    /**
     * Lý do mã không dùng được với các món của link, tính như khách vãng lai; null = dùng được. Cho nhân viên lúc tạo link.
     *
     * @param  array<int, int>  $quantities
     */
    public function voucherProblem(array $quantities, string $voucher): ?string
    {
        $currency = $this->context->currencyCode();
        $now = now()->getTimestamp();
        $ids = array_keys($quantities);
        $variants = $this->catalog->sellableVariants($ids, App::getLocale(), $now);
        $prices = $this->prices->forVariants($ids, new PricingContext($now, currencyCode: $currency));
        $lines = [];
        foreach ($quantities as $id => $quantity) {
            if (isset($variants[$id], $prices[$id])) {
                $price = $prices[$id];
                $lines[] = new PromotionLine($id, $variants[$id]->brandId, $variants[$id]->productId, $quantity, $price->amount,
                    $price->amount->multiply($quantity), $id, $price->compareAt, $price->priceListCode);
            }
        }
        $rejected = $this->promotions->evaluate(new PromotionContext(null, $currency, $lines, [$voucher], $now, deferShippingVouchers: true))->rejectedVouchers;

        return $rejected === [] ? null : CartVoucher::describe($rejected[0]);
    }

    /**
     * Thêm các món của link vào giỏ rồi áp mã. Món đang có trong giỏ giữ nguyên, chỉ thêm phần còn thiếu so với link, nên bấm
     * hai lần không nhân đôi số lượng. Món không thêm được (hết hàng, ngừng bán, plugin chặn) nằm ở `rejected`, các món khác
     * vẫn vào giỏ.
     *
     * @param  array<int, int>  $quantities
     * @return array{cart: CartView, added: array<int, int>, rejected: list<array{variant_id: int, name: string|null, message: string}>, voucher_rejection: string|null}
     */
    public function addTo(CartKey $key, array $quantities, ?string $voucher): array
    {
        $cart = $this->carts->view($key);
        $missing = $this->withinLimit($quantities);
        foreach ($cart->lines as $line) {
            if ($line->options === [] && isset($missing[$line->variantId])) {
                $missing[$line->variantId] = max(0, $missing[$line->variantId] - $line->quantity);
            }
        }
        $missing = array_filter($missing);

        $rejected = [];
        while ($missing !== []) {
            try {
                $cart = $this->carts->addLines($key, array_map(fn (int $id, int $quantity): array => ['variant_id' => $id, 'quantity' => $quantity], array_keys($missing), $missing));
                break;
            } catch (CartRejected $rejection) {
                // Giỏ chưa đổi (addLines thêm tất cả hoặc không món nào): bỏ đúng món bị từ chối rồi thêm phần còn lại.
                $id = $rejection->details()['variant_id'] ?? null;
                if (! is_int($id) || ! isset($missing[$id])) {
                    throw $rejection;
                }
                $rejected[$id] = $rejection->getMessage();
                unset($missing[$id]);
            }
        }

        $voucherRejection = null;
        if ($voucher !== null && $cart->lines !== []) {
            $voucherRejection = $this->vouchers->add($key, $voucher);
            $cart = $this->carts->view($key);
        }

        $names = $rejected === [] ? [] : $this->catalog->sellableVariants(array_keys($rejected), App::getLocale(), now()->getTimestamp());

        return [
            'cart' => $cart,
            'added' => $missing,
            'rejected' => array_map(fn (int $id, string $message): array => [
                'variant_id' => $id,
                'name' => isset($names[$id]) ? trim($names[$id]->name.' '.VariantOptionsText::label($names[$id]->options)) : null,
                'message' => $message,
            ], array_keys($rejected), $rejected),
            'voucher_rejection' => $voucherRejection,
        ];
    }

    /**
     * Số lượng trong link không vượt giới hạn mỗi dòng giỏ của cửa hàng.
     *
     * @param  array<int, int>  $quantities
     * @return array<int, int>
     */
    private function withinLimit(array $quantities): array
    {
        $max = max(1, (int) $this->settings->get('core', CartSettings::MAX_LINE_QUANTITY));

        return array_map(fn (int $quantity): int => min($quantity, $max), $quantities);
    }

    private function customerId(): ?int
    {
        $actor = $this->context->actor();

        return $actor->type === ActorType::Customer ? $actor->id : null;
    }
}
