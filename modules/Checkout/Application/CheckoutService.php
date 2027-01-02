<?php

declare(strict_types=1);

namespace Modules\Checkout\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Cart\Contracts\Data\CartLineView;
use Modules\Cart\Contracts\Data\CartView;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\CheckoutRejected;
use Modules\Checkout\Contracts\CheckoutValidator;
use Modules\Checkout\Contracts\Data\Adjustment;
use Modules\Checkout\Contracts\Data\CheckoutIssue;
use Modules\Checkout\Contracts\Data\CheckoutQuote;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Contracts\Data\Fee;
use Modules\Checkout\Contracts\Data\PlaceOrderResult;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\Data\VoucherPreviewResult;
use Modules\Checkout\Contracts\VoucherPreview;
use Modules\Checkout\Events\OrderPlacing;
use Modules\Customer\Contracts\CustomerAccounts;
use Modules\Customer\Contracts\Customers;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Facades\Hook;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Ordering\Contracts\Data\OrderAdjustmentDraft;
use Modules\Ordering\Contracts\Data\OrderDraft;
use Modules\Ordering\Contracts\Data\OrderFeeDraft;
use Modules\Ordering\Contracts\Data\OrderLineComponent;
use Modules\Ordering\Contracts\Data\OrderLineDraft;
use Modules\Ordering\Contracts\Data\PlacedOrder;
use Modules\Ordering\Contracts\LineComponents;
use Modules\Ordering\Contracts\OrderWriter;
use Modules\Payment\Contracts\Data\PaymentView;
use Modules\Payment\Contracts\Payments;
use Modules\Pricing\Contracts\Data\QuotaLine;
use Modules\Pricing\Contracts\Data\QuotaViolation;
use Modules\Pricing\Contracts\PriceQuotas;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\Data\PromotionResult;
use Modules\Promotion\Contracts\Data\VoucherRejection;
use Modules\Promotion\Contracts\PromotionEngine;
use Modules\Shared\Application\IdempotencyStore;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Metrics;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\Phones;
use Throwable;

/**
 * PlaceOrder: docs/03-domains/cart-checkout.md §4. Một transaction: khoá giỏ → tính lại tổng → kiểm tra →
 * giữ hàng → tạo đơn → ghi nhận khuyến mãi → đóng giỏ → lưu phản hồi idempotency.
 */
final class CheckoutService implements Checkout, VoucherPreview
{
    public const string GUEST_CHECKOUT = 'storefront.guest_checkout';

    public function __construct(
        private readonly Carts $carts,
        private readonly TotalsPipeline $pipeline,
        private readonly PaymentMethods $payments,
        private readonly InventoryReservation $inventory,
        private readonly OrderWriter $orders,
        private readonly PromotionEngine $promotions,
        private readonly IdempotencyStore $idempotency,
        private readonly Payments $paymentService,
        private readonly Extensions $extensions,
        private readonly Customers $customers,
        private readonly CustomerAccounts $accounts,
        private readonly CurrentContext $currentContext,
        private readonly ShippingAddresses $addresses,
        private readonly Metrics $metrics,
        private readonly Settings $settings,
        private readonly PriceQuotas $quotas,
        private readonly LineComponents $components,
    ) {}

    public function quote(CheckoutRequest $request): CheckoutQuote
    {
        $cart = $this->carts->view($request->cart);
        $context = $this->context($cart, $request, $this->signedInCustomer());
        $totals = $this->pipeline->run($context);

        return new CheckoutQuote($totals, $totals->shippingOptions, $this->payments->available($totals, $request), $cart->isCheckoutReady(), $cart->version);
    }

    public function forCart(CartKey $cart, array $codes): array
    {
        $normalized = [];
        foreach ($codes as $code) {
            $key = strtoupper((string) preg_replace('/\s+/', '', (string) $code));
            if ($key !== '' && ! isset($normalized[$key])) {
                $normalized[$key] = $key;
            }
        }
        $normalized = array_slice(array_values($normalized), 0, VoucherPreview::MAX_CODES);
        if ($normalized === []) {
            return [];
        }

        $view = $this->carts->view($cart);
        $attached = array_map(fn (string $code): string => strtoupper((string) preg_replace('/\s+/', '', $code)), $view->voucherCodes);
        $base = $this->context($view, new CheckoutRequest(
            cart: $cart, contact: null, shippingAddress: null, shippingMethod: null, paymentMethod: null, voucherCodes: [], note: null, expectedTotal: null,
        ), $this->signedInCustomer())->withAttributes([PromotionContext::VOUCHER_LOOKAHEAD => $normalized]);

        // Loại của mã đang gắn (theo báo giá với chính các mã đó): mã ví cùng loại sẽ "đổi sang", không cộng thêm (0.5.194).
        $attachedTypes = $attached === [] ? [] : self::voucherTypes($this->pipeline->run($base->withVoucherCodes($attached)));
        $results = [];
        foreach ($normalized as $code) {
            $totals = $this->pipeline->run($base->withVoucherCodes([$code]));
            $type = self::voucherTypes($totals)[$code] ?? null;
            $replaces = $type === null || in_array($code, $attached, true) ? null : (array_search($type, $attachedTypes, true) ?: null);
            $rejection = null;
            foreach ($totals->rejectedVouchers as $rejected) {
                if (strcasecmp($rejected->code, $code) === 0) {
                    $rejection = $rejected;
                }
            }
            $discount = 0;
            foreach ($totals->promotions->applied ?? [] as $applied) {
                if ($applied->voucherCode !== null && strcasecmp($applied->voucherCode, $code) === 0) {
                    $discount += $applied->total->amount;
                }
            }
            $shippingDiscount = $totals->promotions?->shippingDiscount($totals->currencyCode) ?? Money::zero($totals->currencyCode);
            $results[] = new VoucherPreviewResult($code, Money::of($discount, $totals->currencyCode), $totals->discount->add($shippingDiscount), $rejection, in_array($code, $attached, true), $replaces);
        }

        return $results;
    }

    /**
     * Loại của từng mã đã áp trong báo giá: có giảm phí giao → giảm phí giao, không thì giảm giá sản phẩm.
     *
     * @return array<string, string> mã (chữ hoa) => VoucherRejection::TYPE_*
     */
    private static function voucherTypes(Totals $totals): array
    {
        $types = [];
        foreach ($totals->promotions->applied ?? [] as $applied) {
            if ($applied->voucherCode !== null) {
                $types[strtoupper($applied->voucherCode)] = $applied->shippingDiscount === null ? VoucherRejection::TYPE_PRODUCT : VoucherRejection::TYPE_SHIPPING;
            }
        }

        return $types;
    }

    public function placeOrder(CheckoutRequest $request, string $idempotencyKey): PlaceOrderResult
    {
        // Cảnh báo "checkout lỗi" (observability §7.2) chỉ tính lỗi hệ thống — khách bị từ chối hợp lệ (hết hàng, tổng đổi,
        // dữ liệu sai) không phải sự cố.
        $this->metrics->increment('checkout.attempts');
        try {
            return $this->place($request, $idempotencyKey);
        } catch (CheckoutRejected $rejected) {
            $this->metrics->increment('orders.failed', 1, $rejected->errorCode());

            throw $rejected;
        } catch (BusinessRuleViolation|ValidationException $rejected) {
            throw $rejected;
        } catch (Throwable $error) {
            $this->metrics->increment('checkout.errors', 1, class_basename($error));

            throw $error;
        }
    }

    private function place(CheckoutRequest $request, string $idempotencyKey): PlaceOrderResult
    {
        // Tắt khách vãng lai (`storefront.guest_checkout`, reference-parity §3.2): chặn ở đây cho mọi kênh (web, API, plugin).
        if ($this->signedInCustomer() === null && ! (bool) $this->settings->get('core', self::GUEST_CHECKOUT, true)) {
            throw CheckoutRejected::signInRequired();
        }

        $scope = 'checkout:'.$request->cart->publicId;
        $claim = $this->idempotency->claim($scope, $idempotencyKey, $request->fingerprint());
        if ($claim->replay !== null) {
            return new PlaceOrderResult($claim->replay->status, $claim->replay->body, replayed: true, payment: $this->paymentView($claim->replay->body, replay: true));
        }

        try {
            // Hồ sơ khách theo SĐT được tạo NGOÀI transaction đặt hàng: nhiều đơn cùng SĐT đặt song song có thể
            // deadlock khi chèn khách (MySQL huỷ cả transaction ngoài, savepoint không cứu được) — ở đây tự thử lại.
            // Tạo hồ sơ là idempotent nên đơn bị từ chối sau đó cũng không sao.
            $customerId = $this->customerFor($request);

            $body = DB::transaction(function () use ($request, $customerId, $claim): array {
                $cart = $this->carts->lockForCheckout($request->cart);
                // Tính tổng như báo giá: chỉ khách đăng nhập là "khách" của điều kiện khuyến mãi (đơn đầu tiên, nhóm, tag, mã riêng).
                // Hồ sơ theo SĐT chưa xác minh chỉ dùng cho đơn, lượt mỗi khách và suất giá — nếu không, tổng lệch báo giá mãi.
                $context = $this->context($cart, $request, $this->signedInCustomer(), $customerId);
                $totals = $this->pipeline->run($context);
                // Mã của giỏ được xác thực lại với giỏ, địa chỉ, phương thức giao lúc đặt; mã hỏng → từ chối (0.5.194).
                if ($totals->rejectedVouchers !== []) {
                    throw CheckoutRejected::voucherRejected($totals->rejectedVouchers);
                }

                $this->validate($request, $totals, $cart->isCheckoutReady(), $this->quotaIssues($totals, $customerId));
                if ($request->expectedTotal !== null && $request->expectedTotal !== $totals->grandTotal->amount) {
                    throw CheckoutRejected::totalsChanged($request->expectedTotal, $totals->grandTotal->amount, $totals->currencyCode);
                }
                if ($request->cartVersion !== null && $request->cartVersion !== $cart->version) {
                    throw CheckoutRejected::cartChanged();
                }

                $publicId = (string) Str::ulid();
                $reservationKey = "order:{$publicId}";
                // Giữ hàng TRƯỚC khi tạo đơn: yêu cầu hết hàng thoát sớm, không chạm khoá số đơn.
                // Giữ tới khi hết hạn thanh toán (+10 phút dự phòng); job hết hạn thanh toán huỷ đơn và nhả hàng trước.
                $ttl = $this->paymentService->paymentTtl((string) $request->paymentMethod);
                // Thành phần của set (ADR-059) đọc một lần: hàng giữ và dòng đơn luôn cùng một bản chụp.
                $components = $this->components->snapshot(array_values(array_unique(array_map(fn (TotalsLine $line): int => $line->variantId, $totals->lines))));
                $this->inventory->reserve(new ReservationRequest(
                    $reservationKey,
                    array_map(fn (TotalsLine $line): ReservationLine => new ReservationLine($line->variantId, $line->quantity, OrderLineComponent::quantities($components[$line->variantId] ?? [])), $totals->lines),
                    $ttl === null ? null : $ttl + 600,
                ));

                $placed = $this->orders->create($this->draft($publicId, $reservationKey, $cart, $request, $totals, $customerId, $this->orderMeta($request, $totals), $components));
                $payment = $this->paymentService->createForOrder($placed, (string) $request->paymentMethod, $request->clientIp);
                $this->promotions->recordUsage($placed->id, $customerId, $totals->currencyCode, $totals->promotions ?? new PromotionResult([], []));
                // Suất giá (0.5.117): trừ bằng UPDATE có điều kiện; vừa hết suất → PriceQuotaExceeded, đơn rollback.
                $this->quotas->consume($placed->id, $customerId, $this->quotaLines($totals));
                event(new OrderPlacing($placed));
                // Dòng đã vào đơn rời giỏ; dòng chưa chọn ở lại (giỏ chỉ đóng khi hết dòng).
                $this->carts->markOrdered($request->cart, $publicId, array_map(fn (CartLineView $line): int => $line->id, $cart->selectedLines()));

                $body = $this->present($placed, $totals, $payment['public_id'], (string) $request->paymentMethod);
                $this->idempotency->complete($claim, 201, $body);

                return $body;
            }, attempts: 3);
        } catch (Throwable $exception) {
            $this->idempotency->release($claim);

            throw $exception;
        }
        $this->recordMarketingConsent($request, $customerId);

        return new PlaceOrderResult(201, $body, replayed: false, payment: $this->paymentView($body, replay: false));
    }

    /**
     * Đồng ý nhận ưu đãi qua email tích lúc đặt hàng: ghi NGOÀI transaction đặt hàng, lỗi chỉ ghi log — đơn đã đặt không hỏng.
     * Không tích thì giữ nguyên đồng ý cũ (không thu hồi).
     */
    private function recordMarketingConsent(CheckoutRequest $request, ?int $customerId): void
    {
        if (! $request->marketingEmail || $customerId === null) {
            return;
        }
        try {
            $this->accounts->setMarketingConsent($customerId, 'email', true, 'storefront:checkout', $request->clientIp);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function signedInCustomer(): ?int
    {
        if (! $this->currentContext->has()) {
            return null;
        }
        $actor = $this->currentContext->actor();

        return $actor->type === ActorType::Customer ? $actor->id : null;
    }

    /**
     * Khách đã đăng nhập; không thì profile (ẩn) theo SĐT liên hệ — lịch sử đơn vãng lai về đúng khách khi
     * khách đăng ký bằng SĐT đó. SĐT sai → null (validator báo lỗi sau).
     */
    private function customerFor(CheckoutRequest $request): ?int
    {
        $signedIn = $this->signedInCustomer();
        if ($signedIn !== null) {
            return $signedIn;
        }

        $contact = (array) $request->contact;
        $phone = Phones::parse((string) ($contact['phone'] ?? ''), $this->addresses->country($request->shippingAddress ?? []));
        if ($phone === null || trim((string) ($contact['full_name'] ?? '')) === '') {
            return null;
        }

        $email = trim((string) ($contact['email'] ?? ''));

        return $this->customers->resolveForCheckout($phone->e164, (string) $contact['full_name'], $email === '' ? null : $email);
    }

    /**
     * @param  ?int  $usageCustomerId  hồ sơ theo SĐT đã biết của khách vãng lai (lúc đặt); null → tra theo SĐT (báo giá)
     */
    private function context(CartView $cart, CheckoutRequest $request, ?int $customerId, ?int $usageCustomerId = null): TotalsContext
    {
        $lines = [];
        // Chỉ dòng khách chọn để thanh toán (reference-parity §3.8): khuyến mãi, phí, thuế tính trên phần này.
        foreach ($cart->selectedLines() as $line) {
            if ($line->variant === null || $line->unitPrice === null || in_array(CartLineView::ISSUE_UNAVAILABLE, $line->issues, true)) {
                continue;
            }

            $lines[] = new TotalsLine(
                key: $line->id, variantId: $line->variantId, options: $line->options, brandId: $line->variant->brandId, brandName: $line->variant->brandName, productId: $line->variant->productId,
                sku: $line->variant->sku, name: $line->variant->name, variantOptions: $line->variant->options,
                imageUrl: $line->variant->imageUrl, quantity: $line->quantity, unitPrice: $line->unitPrice, compareAt: $line->compareAt,
                subtotal: $line->unitPrice->multiply($line->quantity), discount: $line->unitPrice->multiply(0), priceListCode: $line->priceListCode,
                weightGram: $line->variant->weightGram, priceDecision: $line->priceDecision,
            );
        }

        // Thuộc tính ngữ cảnh cho khuyến mãi (mã giới thiệu, chiến dịch…) do plugin bổ sung từ request.
        $attributes = Hook::filter('vani.checkout.context', [], $request);
        $attributes = is_array($attributes) ? array_filter($attributes, 'is_string', ARRAY_FILTER_USE_KEY) : [];
        if ($customerId === null && $usageCustomerId !== null) {
            $attributes['promotion_usage_customer_id'] = $usageCustomerId;
        } elseif ($customerId === null && ($phone = Phones::parse((string) ($request->contact['phone'] ?? ''), $this->addresses->country($request->shippingAddress ?? []))) !== null) {
            $attributes['promotion_usage_customer_id'] = $this->customers->idByPhone($phone->e164);
        }

        return new TotalsContext(
            customerId: $customerId,
            currencyCode: $cart->currencyCode,
            lines: $lines,
            adjustments: [],
            voucherCodes: array_values(array_unique(array_filter(array_map('trim', $request->voucherCodes ?? $cart->voucherCodes)))),
            shippingMethod: $request->shippingMethod,
            shippingAddress: $request->shippingAddress,
            now: now()->getTimestamp(),
            attributes: $attributes,
        );
    }

    /**
     * @param  list<CheckoutIssue>  $extraIssues
     */
    private function validate(CheckoutRequest $request, Totals $totals, bool $cartReady, array $extraIssues = []): void
    {
        $issues = [...$extraIssues, ...array_map(fn (mixed $message): CheckoutIssue => new CheckoutIssue('rule', (string) $message), Hook::collect('vani.checkout.before_validate', $request))];

        foreach ($this->extensions->tagged(CheckoutValidator::TAG) as $validator) {
            if ($validator instanceof CheckoutValidator) {
                array_push($issues, ...$validator->validate($request, $totals, $cartReady));
            }
        }

        array_push($issues, ...array_map(fn (mixed $message): CheckoutIssue => new CheckoutIssue('rule', (string) $message), Hook::collect('vani.checkout.after_validate', $request, $totals)));

        if ($issues !== []) {
            throw CheckoutRejected::invalid($issues);
        }
    }

    /**
     * Giỏ vượt suất giá ưu đãi / giới hạn mỗi khách (flash sale) → chặn đặt đơn, báo số tối đa còn mua được (0.5.117).
     *
     * @return list<CheckoutIssue>
     */
    private function quotaIssues(Totals $totals, ?int $customerId): array
    {
        return array_map(fn (QuotaViolation $violation): CheckoutIssue => new CheckoutIssue('price_quota', $violation->message),
            $this->quotas->check($this->quotaLines($totals), $customerId));
    }

    /**
     * @return list<QuotaLine>
     */
    private function quotaLines(Totals $totals): array
    {
        return array_map(fn (TotalsLine $line): QuotaLine => new QuotaLine($line->variantId, $line->productId, $line->quantity, $line->priceListCode), $totals->lines);
    }

    /**
     * orders.meta do plugin bổ sung (vani.order.before_create); chỉ nhận mảng khoá chuỗi.
     *
     * @return array<string, mixed>
     */
    private function orderMeta(CheckoutRequest $request, Totals $totals): array
    {
        $meta = Hook::filter('vani.order.before_create', [], $request, $totals);

        return is_array($meta) ? array_filter($meta, fn (mixed $value, mixed $key): bool => is_string($key), ARRAY_FILTER_USE_BOTH) : [];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<int, list<OrderLineComponent>>  $components
     */
    private function draft(string $publicId, string $reservationKey, CartView $cart, CheckoutRequest $request, Totals $totals, ?int $customerId, array $meta = [], array $components = []): OrderDraft
    {
        $contact = (array) $request->contact;
        $email = trim((string) ($contact['email'] ?? ''));
        // Giảm giá theo từng khuyến mãi trên từng dòng — để tính lại khi khách bớt hàng (huỷ một phần, order §2.1).
        $promotionsByLine = [];
        // Decision trace (0.5.199): đề xuất trước khi kẹp trần theo dòng — tính lại theo số lượng khi huỷ một phần.
        $requestedByLine = [];
        foreach ($totals->promotions->applied ?? [] as $applied) {
            foreach ($applied->lineDiscounts as $key => $discount) {
                $promotionsByLine[$key][$applied->promotionId] = $discount->amount;
            }
            foreach ($applied->requestedLineDiscounts as $key => $requested) {
                $requestedByLine[$key][$applied->promotionId] = $requested->amount;
            }
        }
        $skipped = $totals->promotions->skipped ?? [];
        if ($skipped !== []) {
            $meta['pricing_trace'] = ['skipped_promotions' => $skipped];
        }

        $lineIndex = array_flip(array_map(fn (TotalsLine $line): int => $line->key, $totals->lines));

        return new OrderDraft(
            publicId: $publicId,
            source: $request->source,
            customerId: $customerId,
            currencyCode: $totals->currencyCode,
            paymentMethod: (string) $request->paymentMethod,
            paymentStatus: $this->payments->initialPaymentStatus((string) $request->paymentMethod),
            lines: array_map(fn (TotalsLine $line): OrderLineDraft => new OrderLineDraft(
                $line->variantId, $line->sku, $line->name, $line->variantOptions, $line->imageUrl, $line->quantity,
                $line->unitPrice->amount, $line->compareAt?->amount, $line->subtotal->amount, $line->discount->amount, $line->total()->amount,
                $line->taxRateBp, $line->tax->amount ?? 0, $line->brandId, $line->brandName, $line->options,
                $line->productId, $promotionsByLine[$line->key] ?? [], $line->priceListCode,
                array_filter([
                    'price' => $line->priceDecision?->toArray(),
                    'guard' => $line->requestedDiscount === null ? null : ['requested' => $line->requestedDiscount->amount, 'allowed' => $line->discount->amount],
                ]),
                $requestedByLine[$line->key] ?? [],
                $components[$line->variantId] ?? [],
            ), $totals->lines),
            adjustments: array_map(fn (Adjustment $adjustment): OrderAdjustmentDraft => new OrderAdjustmentDraft(
                $adjustment->type, $adjustment->source, $adjustment->code, $adjustment->label, $adjustment->amount->amount, $adjustment->meta,
            ), $totals->adjustments),
            subtotalAmount: $totals->subtotal->amount,
            discountAmount: $totals->discount->amount,
            shippingAmount: $totals->shippingFee()->amount,
            taxAmount: $totals->tax->amount,
            totalAmount: $totals->grandTotal->amount,
            customer: [
                'full_name' => trim((string) $contact['full_name']),
                'phone' => Phones::fromString((string) $contact['phone'], $this->addresses->country($request->shippingAddress ?? []))->e164,
                'email' => $email === '' ? null : mb_strtolower($email),
            ],
            // Chụp mã nước và tên tỉnh/phường chuẩn theo danh mục địa giới (nếu có).
            shippingAddress: $this->addresses->normalize(array_map(fn (mixed $value): string => trim((string) $value), (array) $request->shippingAddress))
                ?? array_map(fn (mixed $value): string => trim((string) $value), (array) $request->shippingAddress),
            shippingMethod: ['code' => $totals->shipping?->code, 'label' => $totals->shipping?->label, 'source' => $totals->shipping?->source, 'fee' => $totals->shippingFee()->amount],
            note: $request->note === null || trim($request->note) === '' ? null : trim($request->note),
            reservationKey: $reservationKey,
            sourceCartId: $cart->id,
            meta: $meta,
            fees: array_map(fn (Fee $fee): OrderFeeDraft => new OrderFeeDraft(
                (string) $fee->source, $fee->code, $fee->label, $fee->amount->amount, $fee->taxRateBp, $fee->tax->amount ?? 0,
                $fee->lineKey === null ? null : $lineIndex[$fee->lineKey], $fee->refundable, $fee->meta,
            ), $totals->fees),
            shippingTaxRateBp: $totals->shipping->taxRateBp ?? 0,
        );
    }

    /**
     * Sau commit: khởi tạo với cổng (idempotent). Không lưu vào phản hồi idempotency vì QR/URL có thể đổi;
     * gửi lại request → lấy lại hành động hiện tại của payment.
     *
     * @param  array<string, mixed>  $body
     */
    private function paymentView(array $body, bool $replay): ?PaymentView
    {
        $paymentId = $body['payment']['id'] ?? null;
        if (! is_string($paymentId)) {
            return null;
        }

        $view = $replay ? $this->paymentService->view($paymentId) : $this->paymentService->initiate($paymentId);
        if ($view !== null && $replay && $view->action === null && $view->status === 'pending') {
            $view = $this->paymentService->initiate($paymentId);
        }

        return $view;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PlacedOrder $order, Totals $totals, string $paymentId, string $method): array
    {
        return [
            'payment' => ['id' => $paymentId, 'method' => $method],
            // Token xem/huỷ đơn không cần tài khoản (header X-Vani-Order-Token). Chỉ trả ở phản hồi đặt hàng.
            'access_token' => $order->accessToken,
            'id' => $order->publicId,
            'number' => $order->number,
            'order_status' => $order->orderStatus,
            'payment_status' => $order->paymentStatus,
            'total' => ['amount' => $order->totalAmount, 'currency' => $order->currencyCode],
            'item_count' => array_sum(array_map(fn (TotalsLine $line): int => $line->quantity, $totals->lines)),
        ];
    }
}
