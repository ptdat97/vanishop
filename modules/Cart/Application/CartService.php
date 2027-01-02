<?php

declare(strict_types=1);

namespace Modules\Cart\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Cart\Contracts\CartLineOption;
use Modules\Cart\Contracts\CartLineRemover;
use Modules\Cart\Contracts\CartLineUpdater;
use Modules\Cart\Contracts\CartRejected;
use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Cart\Contracts\Data\CartLineDraft;
use Modules\Cart\Contracts\Data\CartLineUpdate;
use Modules\Cart\Contracts\Data\CartLineView;
use Modules\Cart\Contracts\Data\CartRemoval;
use Modules\Cart\Contracts\Data\CartView;
use Modules\Cart\Contracts\Data\NewCart;
use Modules\Cart\Contracts\InvalidCartLineOption;
use Modules\Cart\Domain\CartLimits;
use Modules\Cart\Domain\CartStatus;
use Modules\Cart\Events\CartUpdated;
use Modules\Cart\Persistence\Models\Cart;
use Modules\Cart\Persistence\Models\CartLine;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\SellableVariant;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Extension\Facades\Hook;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\Data\ResolvedPrice;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Context\ReadOnlyRequest;

/**
 * Mọi thay đổi giỏ khoá dòng `carts` (FOR UPDATE) trước → hai tab cùng sửa một giỏ được xếp hàng,
 * không mất cập nhật. Giỏ không giữ hàng (docs/03-domains/cart-checkout.md §1).
 */
final class CartService implements CartLineRemover, CartLineUpdater, Carts
{
    /**
     * SKU đã đọc trong thao tác đang chạy (`mutate`: SKU cần kiểm + SKU đã có trong giỏ) — dựng giỏ sau thao tác dùng lại.
     *
     * @var array{sellable?: array<int, SellableVariant>, prices?: array<int, ResolvedPrice>, stock?: array<int, int>, checked?: list<int>}
     */
    private array $guarded = [];

    /** Khoá nhớ giỏ theo `public_id` trong `ReadOnlyRequest`. */
    private const string MEMO = 'cart:';

    public function __construct(
        private readonly CurrentContext $context,
        private readonly CartViewBuilder $views,
        private readonly CatalogReader $catalog,
        private readonly PriceResolver $prices,
        private readonly AvailabilityReader $availability,
        private readonly CartLimits $limits,
        private readonly Extensions $extensions,
        private readonly ReadOnlyRequest $readOnly,
        private readonly PluginDirectory $plugins,
    ) {}

    public function create(string $currencyCode): NewCart
    {
        $token = Str::random(48);
        $cart = Cart::query()->create([
            'public_id' => (string) Str::ulid(),
            'token_hash' => hash('sha256', $token),
            'currency_code' => $currencyCode,
            'status' => CartStatus::Active,
            'last_activity_at' => now(),
        ]);

        return new NewCart(new CartKey($cart->public_id, $token), $this->build($cart));
    }

    public function view(CartKey $key): CartView
    {
        return $this->views->cached($this->find($key), $this->locale(), $this->now());
    }

    public function addLine(CartKey $key, int $variantId, int $quantity, array $options = []): CartView
    {
        $options = $this->normalizeOptions($variantId, $options);

        return $this->mutate($key, fn (Cart $cart): CartLine => $this->add($cart, $variantId, $quantity, $options));
    }

    public function addLines(CartKey $key, array $items): CartView
    {
        $normalized = array_map(fn (array $item): array => [
            'variant_id' => (int) $item['variant_id'],
            'quantity' => (int) $item['quantity'],
            'options' => $this->normalizeOptions((int) $item['variant_id'], (array) ($item['options'] ?? [])),
        ], $items);

        // Một transaction (mutate): món sau ném CartRejected → các món trước rollback cùng.
        return $this->mutate($key, function (Cart $cart) use ($normalized): void {
            foreach ($normalized as $item) {
                $this->add($cart, $item['variant_id'], $item['quantity'], $item['options']);
            }
        });
    }

    public function buyNow(CartKey $key, int $variantId, int $quantity, array $options = []): CartView
    {
        $options = $this->normalizeOptions($variantId, $options);

        return $this->mutate($key, function (Cart $cart) use ($variantId, $quantity, $options): void {
            $line = $this->add($cart, $variantId, $quantity, $options);
            CartLine::query()->where('cart_id', $cart->id)->whereKeyNot($line->id)->update(['selected' => false]);
        });
    }

    public function select(CartKey $key, array $lineIds): CartView
    {
        return $this->mutate($key, fn (Cart $cart) => $this->lines($cart, $lineIds)->update(['selected' => true]));
    }

    public function deselect(CartKey $key, array $lineIds): CartView
    {
        return $this->mutate($key, fn (Cart $cart) => $this->lines($cart, $lineIds)->update(['selected' => false]));
    }

    public function selectOnly(CartKey $key, array $lineIds): CartView
    {
        return $this->mutate($key, function (Cart $cart) use ($lineIds): void {
            $this->lines($cart, $lineIds);
            CartLine::query()->where('cart_id', $cart->id)->update(['selected' => false]);
            CartLine::query()->where('cart_id', $cart->id)->whereKey($lineIds)->update(['selected' => true]);
        });
    }

    public function setVoucherCodes(CartKey $key, array $codes): CartView
    {
        $normalized = [];
        foreach ($codes as $code) {
            $code = trim((string) $code);
            if ($code !== '' && mb_strlen($code) <= 64 && ! in_array(mb_strtolower($code), array_map('mb_strtolower', $normalized), true)) {
                $normalized[] = $code;
            }
        }

        [$cart, $view] = DB::transaction(function () use ($key, $normalized): array {
            $cart = $this->findLocked($key);
            $this->assertOpen($cart);
            $locale = $this->locale();
            $now = $this->now();
            // Mã không đổi dòng, giá hay tồn: dùng lại bản dựng lúc tính thử mã; tab khác vừa sửa giỏ thì dựng mới (lock_version).
            $before = $this->views->cached($cart, $locale, $now);
            $this->touch($cart, ['voucher_codes' => array_slice($normalized, 0, Carts::MAX_VOUCHER_CODES) ?: null]);

            return [$cart, $this->views->withVoucherCodes($cart, $before, $locale, $now)];
        }, attempts: 3);
        $this->readOnly->carry(self::MEMO, [$cart->public_id => $cart]);

        return $view;
    }

    public function updateLine(CartKey $key, int $lineId, int $quantity): CartView
    {
        if ($quantity === 0) {
            return $this->removeLine($key, $lineId);
        }

        return $this->mutate($key, fn (Cart $cart): int => $this->changeQuantity($cart, $lineId, $quantity));
    }

    public function updateLineWithDetails(CartKey $key, int $lineId, int $quantity): CartLineUpdate
    {
        if ($quantity === 0) {
            $removal = $this->removeLineWithDetails($key, $lineId);

            return new CartLineUpdate($removal->cart, $removal->removedLine, $removal->removedLine->quantity);
        }

        $previousQuantity = 0;
        $view = $this->mutate($key, function (Cart $cart) use ($lineId, $quantity, &$previousQuantity): void {
            $previousQuantity = $this->changeQuantity($cart, $lineId, $quantity);
        });
        $line = collect($view->lines)->first(fn (CartLineView $line): bool => $line->id === $lineId) ?? throw CartRejected::lineNotFound();

        return new CartLineUpdate($view, $line, $previousQuantity);
    }

    /**
     * Đặt số lượng dòng (> 0), trả số lượng trước khi đổi.
     */
    private function changeQuantity(Cart $cart, int $lineId, int $quantity): int
    {
        $line = $this->line($cart, $lineId);
        $previousQuantity = $line->quantity;
        $this->assertQuantity($quantity);
        if ($quantity > $previousQuantity) {
            $this->guard($cart, $line->variant_id, $quantity, $this->otherLinesQuantity($cart, $line->variant_id, $line->id), (array) ($line->meta['options'] ?? []));
        }
        $line->update(['quantity' => $quantity]);

        return $previousQuantity;
    }

    public function removeLine(CartKey $key, int $lineId): CartView
    {
        return $this->mutate($key, fn (Cart $cart) => $this->line($cart, $lineId)->delete());
    }

    public function removeLineWithDetails(CartKey $key, int $lineId): CartRemoval
    {
        [$cart, $removal] = DB::transaction(function () use ($key, $lineId): array {
            $cart = $this->findLocked($key);
            $this->assertOpen($cart);
            $locale = $this->locale();
            $now = $this->now();
            $before = $this->views->cached($cart, $locale, $now);
            $removedLine = collect($before->lines)->firstWhere('id', $lineId);
            if ($removedLine === null) {
                throw CartRejected::lineNotFound();
            }

            $this->line($cart, $lineId)->delete();
            $this->touch($cart);
            $view = $this->views->withoutLine($cart, $before, $lineId, $locale, $now);

            return [$cart, new CartRemoval($view, $removedLine)];
        }, attempts: 3);
        $this->readOnly->carry(self::MEMO, [$cart->public_id => $cart]);

        return $removal;
    }

    public function merge(CartKey $source, CartKey $target): CartView
    {
        if ($source->publicId === $target->publicId) {
            return $this->view($target);
        }

        $this->find($source);
        $this->find($target);

        return DB::transaction(function () use ($source, $target): CartView {
            // Khoá theo thứ tự public_id để hai lần gộp ngược chiều không deadlock.
            $locked = Cart::query()->whereIn('public_id', [$source->publicId, $target->publicId])->orderBy('public_id')->lockForUpdate()->get()->keyBy('public_id');

            return $this->mergeLocked($locked[$source->publicId], $locked[$target->publicId]);
        });
    }

    public function useCurrency(CartKey $key, string $currencyCode): CartView
    {
        return $this->views->cached($this->inCurrency($this->find($key), $currencyCode), $this->locale(), $this->now());
    }

    public function forCustomer(int $customerId, string $currencyCode): CartView
    {
        return $this->views->cached($this->customerCart($customerId, $currencyCode), $this->locale(), $this->now());
    }

    public function customerCartKey(int $customerId, string $currencyCode): CartKey
    {
        return new CartKey($this->customerCart($customerId, $currencyCode)->public_id, '');
    }

    public function voucherCodes(CartKey $key): array
    {
        return array_map(strval(...), $this->find($key)->voucher_codes ?? []);
    }

    public function revision(CartKey $key, ?string $currencyCode = null): ?int
    {
        try {
            $cart = $this->find($key);
        } catch (CartRejected) {
            return null;
        }

        if (! $cart->status->isOpen()) {
            return null;
        }

        return (int) ($currencyCode === null ? $cart : $this->inCurrency($cart, $currencyCode))->lock_version;
    }

    /** Giỏ ở đúng tiền tệ; khác thì khoá giỏ, đổi tiền tệ và chụp lại giá từng dòng. Giỏ đã đóng giữ nguyên. */
    private function inCurrency(Cart $cart, string $currencyCode): Cart
    {
        if ($cart->currency_code === $currencyCode || ! $cart->status->isOpen()) {
            return $cart;
        }

        return DB::transaction(function () use ($cart, $currencyCode): Cart {
            $locked = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();
            if ($locked->currency_code === $currencyCode || ! $locked->status->isOpen()) {
                return $locked;
            }
            $variantIds = CartLine::query()->where('cart_id', $locked->id)->distinct()->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->all();
            $prices = $variantIds === [] ? [] : $this->prices->forVariants($variantIds, new PricingContext($this->now(), customerId: $locked->customer_id, currencyCode: $currencyCode));
            foreach ($variantIds as $variantId) {
                CartLine::query()->where('cart_id', $locked->id)->where('variant_id', $variantId)
                    ->update(['unit_price_snapshot' => isset($prices[$variantId]) ? $prices[$variantId]->amount->amount : null]);
            }
            $this->touch($locked, ['currency_code' => $currencyCode]);

            return $locked;
        }, attempts: 3);
    }

    private function customerCart(int $customerId, string $currencyCode): Cart
    {
        return $this->readOnly->remember(self::MEMO.'customer:'.$customerId, function () use ($customerId, $currencyCode): Cart {
            $open = $this->openCartOf($customerId);
            if ($open !== null) {
                return $this->inCurrency($open, $currencyCode);
            }

            try {
                return Cart::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'token_hash' => hash('sha256', Str::random(48)), // không ai giữ token: chỉ truy cập qua phiên khách
                    'customer_id' => $customerId,
                    'currency_code' => $currencyCode,
                    'status' => CartStatus::Active,
                    'last_activity_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                // Request khác của khách vừa mở giỏ (mỗi khách một giỏ mở): dùng giỏ đó.
                return $this->inCurrency($this->openCartOf($customerId) ?? throw $exception, $currencyCode);
            }
        });
    }

    public function attachToCustomer(CartKey $guestCart, int $customerId): CartView
    {
        $guest = $this->find($guestCart);
        if ($guest->customer_id !== null && $guest->customer_id !== $customerId) {
            throw CartRejected::notFound();
        }

        try {
            return $this->attach($guest, $customerId);
        } catch (UniqueConstraintViolationException) {
            // Khách vừa có giỏ mở từ request khác (mỗi khách một giỏ mở): lần này gộp vào giỏ đó.
            return $this->attach($guest, $customerId);
        }
    }

    private function attach(Cart $guest, int $customerId): CartView
    {
        return DB::transaction(function () use ($guest, $customerId): CartView {
            $existing = $this->openCartOf($customerId);
            if ($existing === null || $existing->id === $guest->id) {
                $locked = Cart::query()->whereKey($guest->id)->lockForUpdate()->firstOrFail();
                $this->assertOpen($locked);
                $locked->update(['customer_id' => $customerId, 'token_hash' => hash('sha256', Str::random(48))]);
                $this->touch($locked);

                return $this->build($locked);
            }

            $locked = Cart::query()->whereIn('id', [$guest->id, $existing->id])->orderBy('public_id')->lockForUpdate()->get()->keyBy('id');

            return $this->mergeLocked($locked[$guest->id], $locked[$existing->id]);
        }, attempts: 3);
    }

    public function lockForCheckout(CartKey $key): CartView
    {
        // Khoá và kiểm quyền trong cùng một lần đọc, như mọi thay đổi giỏ (`mutate`).
        $cart = $this->findLocked($key);
        $this->assertOpen($cart);

        return $this->build($cart);
    }

    public function markConverted(CartKey $key, string $orderPublicId): void
    {
        $this->convert($this->find($key), $orderPublicId);
    }

    private function convert(Cart $cart, string $orderPublicId): void
    {
        $this->readOnly->forget(self::MEMO);
        $cart->update([
            'status' => CartStatus::Converted,
            'meta' => [...($cart->meta ?? []), 'order_id' => $orderPublicId],
            'lock_version' => $cart->lock_version + 1,
            'last_activity_at' => now(),
        ]);
        event(new CartUpdated($cart->public_id, $cart->customer_id));
    }

    public function markOrdered(CartKey $key, string $orderPublicId, array $lineIds): void
    {
        $cart = $this->find($key);
        CartLine::query()->where('cart_id', $cart->id)->whereKey($lineIds)->delete();
        if (! CartLine::query()->where('cart_id', $cart->id)->exists()) {
            $this->convert($cart, $orderPublicId);

            return;
        }

        // Phần còn lại của giỏ được chọn lại (backlog L5, Owner 2026-11-18): khách quay lại giỏ là thanh toán được ngay.
        CartLine::query()->where('cart_id', $cart->id)->update(['selected' => true]);
        // Mã giảm giá đã dùng cho đơn vừa đặt: không mang sang phần còn lại của giỏ.
        $this->touch($cart, ['meta' => [...($cart->meta ?? []), 'last_order_id' => $orderPublicId], 'voucher_codes' => null]);
    }

    /**
     * Thêm hoặc cộng dồn một dòng (giỏ đã khoá); trả dòng sau thay đổi (luôn ở trạng thái đã chọn).
     *
     * @param  array<string, array<string, scalar|null>>  $options  đã chuẩn hoá
     */
    private function add(Cart $cart, int $variantId, int $quantity, array $options): CartLine
    {
        $hash = self::optionsHash($options);
        $line = CartLine::query()->where('cart_id', $cart->id)->where('variant_id', $variantId)->where('options_hash', $hash)->first();
        if ($line === null && ! $this->limits->canAddLine(CartLine::query()->where('cart_id', $cart->id)->count())) {
            throw CartRejected::tooManyLines($this->limits->maxLines);
        }

        $this->assertQuantity($quantity);
        [, $price] = $this->guard($cart, $variantId, ($line->quantity ?? 0) + $quantity, $this->otherLinesQuantity($cart, $variantId, $line?->id), $options);

        $line ??= new CartLine(['cart_id' => $cart->id, 'variant_id' => $variantId, 'options_hash' => $hash, 'meta' => $options === [] ? null : ['options' => $options]]);
        $line->fill([
            'quantity' => ($line->quantity ?? 0) + $quantity,
            // Thêm lại = khách đã thấy giá hiện tại → làm mới giá chụp; và muốn mua → chọn lại dòng.
            'unit_price_snapshot' => $price->amount->amount,
            'selected' => true,
        ])->save();

        return $line;
    }

    /**
     * @param  \Closure(Cart): mixed  $change
     */
    private function mutate(CartKey $key, \Closure $change): CartView
    {
        [$cart, $view] = DB::transaction(function () use ($key, $change): array {
            $this->guarded = [];
            // Khoá và kiểm quyền trong cùng một lần đọc (giỏ không tồn tại / sai token → CartRejected::notFound).
            $cart = $this->findLocked($key);
            $this->assertOpen($cart);
            $change($cart);
            $this->touch($cart);

            try {
                // SKU vừa kiểm ở guard (cùng transaction, cùng thời điểm): không tra lại catalog/giá/tồn của SKU đó.
                return [$cart, $this->views->build($cart, $this->locale(), $this->now(), $this->guarded)];
            } finally {
                $this->guarded = [];
            }
        }, attempts: 3);
        // Phản hồi dựng ngay sau thao tác dùng lại giỏ vừa ghi, không đọc lại.
        $this->readOnly->carry(self::MEMO, [$cart->public_id => $cart]);

        return $view;
    }

    /**
     * Kiểm tra variant bán được, có giá, đủ hàng cho số lượng sau thay đổi (cộng cả các dòng khác cùng variant —
     * khác tuỳ chọn), và quy tắc plugin.
     *
     * @param  array<string, array<string, scalar|null>>  $options
     * @return array{SellableVariant, ResolvedPrice}
     */
    private function guard(Cart $cart, int $variantId, int $quantity, int $otherLines = 0, array $options = []): array
    {
        $this->assertQuantity($quantity);

        $this->readForGuard($cart, $variantId);
        $variant = $this->guarded['sellable'][$variantId] ?? null;
        $price = $this->guarded['prices'][$variantId] ?? null;
        if ($variant === null || $price === null) {
            throw CartRejected::variantUnavailable($variantId);
        }
        $stock = $this->guarded['stock'][$variantId] ?? 0;
        if ($stock < $quantity + $otherLines) {
            throw CartRejected::insufficientStock($variantId);
        }

        $errors = Hook::collect('vani.cart.validate_line', new CartLineDraft($cart->public_id, $cart->customer_id, $variantId, $variant->brandId, $quantity, $price->amount->amount, $options));
        if ($errors !== []) {
            throw CartRejected::byRule($variantId, array_map('strval', $errors));
        }

        return [$variant, $price];
    }

    /**
     * Đọc catalog/giá/tồn của SKU cần kiểm cùng các SKU đã có trong giỏ trong một lượt: giỏ dựng ngay sau thao tác
     * (`mutate`) dùng lại, không tra lại từng phần. SKU đã đọc trong thao tác này không đọc lại.
     */
    private function readForGuard(Cart $cart, int $variantId): void
    {
        if (in_array($variantId, $this->guarded['checked'] ?? [], true)) {
            return;
        }
        $inCart = CartLine::query()->where('cart_id', $cart->id)->distinct()->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->all();
        $ids = array_values(array_diff(array_unique([$variantId, ...$inCart]), $this->guarded['checked'] ?? []));

        $this->guarded['sellable'] = ($this->guarded['sellable'] ?? []) + $this->catalog->sellableVariants($ids, $this->locale(), $this->now());
        $this->guarded['prices'] = ($this->guarded['prices'] ?? []) + $this->prices->forVariants($ids, new PricingContext($this->now(), customerId: $cart->customer_id, currencyCode: $cart->currency_code));
        $this->guarded['stock'] = ($this->guarded['stock'] ?? []) + $this->availability->forVariants($ids);
        $this->guarded['checked'] = [...$this->guarded['checked'] ?? [], ...$ids];
    }

    private function assertQuantity(int $quantity): void
    {
        $error = $this->limits->checkQuantity($quantity);
        if ($error !== null) {
            throw CartRejected::quantity($error, $this->limits->maxLineQuantity);
        }
    }

    private function find(CartKey $key): Cart
    {
        // Trang giỏ đọc cùng giỏ ở nhiều chỗ (giỏ, mã giảm giá, báo giá, ví mã, giỏ mini): trong request chỉ đọc tra một lần.
        $cart = $this->readOnly->remember(self::MEMO.$key->publicId, fn (): ?Cart => Cart::query()->where('public_id', $key->publicId)->first());

        return $this->authorizedCart($cart, $key);
    }

    private function findLocked(CartKey $key): Cart
    {
        $cart = Cart::query()->where('public_id', $key->publicId)->lockForUpdate()->first();

        return $this->authorizedCart($cart, $key);
    }

    private function authorizedCart(?Cart $cart, CartKey $key): Cart
    {
        // Token sai và giỏ không tồn tại trả cùng một lỗi → không dò được public_id hợp lệ.
        // Giỏ của khách hàng: chính khách đó (phiên đăng nhập) truy cập được mà không cần token.
        $ownedByActor = $cart !== null && $cart->customer_id !== null && $cart->customer_id === $this->customerId();
        if ($cart === null || (! $ownedByActor && ! hash_equals($cart->token_hash, hash('sha256', $key->token)))) {
            throw CartRejected::notFound();
        }

        return $cart;
    }

    private function mergeLocked(Cart $from, Cart $into): CartView
    {
        $this->assertOpen($from);
        $this->assertOpen($into);

        $incoming = CartLine::query()->where('cart_id', $from->id)->get();
        $existing = CartLine::query()->where('cart_id', $into->id)->get()->keyBy(fn (CartLine $line): string => "{$line->variant_id}|{$line->options_hash}");
        $variantIds = $incoming->pluck('variant_id')->all();
        $sellable = $this->catalog->sellableVariants($variantIds, $this->locale(), $this->now());
        $prices = $this->prices->forVariants($variantIds, new PricingContext($this->now(), customerId: $into->customer_id, currencyCode: $into->currency_code));
        $stock = $this->availability->forVariants($variantIds);
        $lineCount = $existing->count();
        // Đủ hàng xét theo tổng của variant trên mọi dòng (khác tuỳ chọn), như khi thêm vào giỏ.
        $variantQuantities = [];
        foreach ($existing as $line) {
            $variantQuantities[$line->variant_id] = ($variantQuantities[$line->variant_id] ?? 0) + $line->quantity;
        }

        foreach ($incoming as $line) {
            $current = $existing->get("{$line->variant_id}|{$line->options_hash}");
            if (! isset($sellable[$line->variant_id], $prices[$line->variant_id]) || ($current === null && ! $this->limits->canAddLine($lineCount))) {
                continue;
            }

            $otherLines = ($variantQuantities[$line->variant_id] ?? 0) - ($current->quantity ?? 0);
            $quantity = $this->limits->mergedQuantity($current->quantity ?? 0, $line->quantity, ($stock[$line->variant_id] ?? 0) - $otherLines);
            if ($quantity < 1 || ($quantity > ($current->quantity ?? 0) && ! $this->mergeAllowedByRules($into, $line, $quantity, $sellable[$line->variant_id], $prices[$line->variant_id]))) {
                continue;
            }
            $variantQuantities[$line->variant_id] = $otherLines + $quantity;

            CartLine::query()->updateOrCreate(
                ['cart_id' => $into->id, 'variant_id' => $line->variant_id, 'options_hash' => $line->options_hash],
                ['quantity' => $quantity, 'unit_price_snapshot' => $current->unit_price_snapshot ?? ($from->currency_code === $into->currency_code ? $line->unit_price_snapshot : $prices[$line->variant_id]->amount->amount), 'meta' => $current->meta ?? $line->meta],
            );
            $lineCount += $current === null ? 1 : 0;
        }

        // Mã giảm giá: giỏ đích chưa có mã thì nhận mã của giỏ nguồn (khách nhập mã khi chưa đăng nhập).
        if (($into->voucher_codes ?? []) === [] && ($from->voucher_codes ?? []) !== []) {
            $into->update(['voucher_codes' => $from->voucher_codes]);
        }
        $from->update(['status' => CartStatus::Merged, 'lock_version' => $from->lock_version + 1, 'last_activity_at' => now()]);
        $this->touch($into);

        return $this->build($into);
    }

    /**
     * Quy tắc plugin (`vani.cart.validate_line`) cho dòng nhận thêm hàng khi gộp: bị chặn thì dòng đích giữ nguyên — gộp
     * chạy lúc đăng nhập nên bỏ qua dòng đó, không từ chối cả lần đăng nhập.
     */
    private function mergeAllowedByRules(Cart $into, CartLine $line, int $quantity, SellableVariant $variant, ResolvedPrice $price): bool
    {
        $options = (array) ($line->meta['options'] ?? []);

        return Hook::collect('vani.cart.validate_line', new CartLineDraft($into->public_id, $into->customer_id, $line->variant_id, $variant->brandId, $quantity, $price->amount->amount, $options)) === [];
    }

    private function otherLinesQuantity(Cart $cart, int $variantId, ?int $exceptLineId): int
    {
        return (int) CartLine::query()->where('cart_id', $cart->id)->where('variant_id', $variantId)
            ->when($exceptLineId !== null, fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->whereKeyNot($exceptLineId))->sum('quantity');
    }

    /**
     * Tuỳ chọn theo plugin id → giá trị đã chuẩn hoá bởi CartLineOption của đúng plugin đó (plugin phải đang bật).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, array<string, scalar|null>>
     */
    private function normalizeOptions(int $variantId, array $options): array
    {
        $implementations = [];
        foreach ($this->extensions->tagged(CartLineOption::TAG) as $implementation) {
            $owner = $this->extensions->ownerOf($implementation);
            if ($implementation instanceof CartLineOption && $owner !== null) {
                $implementations[$owner] = $implementation;
            }
        }

        $normalized = [];
        foreach ($options as $plugin => $values) {
            $implementation = $implementations[(string) $plugin] ?? throw CartRejected::optionUnknown($this->plugins->featureOf((string) $plugin));
            try {
                $result = $implementation->normalize($variantId, (array) $values);
            } catch (InvalidCartLineOption $exception) {
                throw CartRejected::optionInvalid($this->plugins->featureOf((string) $plugin), $exception->getMessage());
            }
            if ($result !== []) {
                // Plugin có thể trả sai kiểu khai báo: giá trị không phải scalar/null bị bỏ.
                // @phpstan-ignore booleanOr.alwaysTrue, identical.alwaysTrue
                $normalized[(string) $plugin] = array_map(fn (mixed $value): mixed => is_scalar($value) || $value === null ? $value : null, $result);
            }
        }
        ksort($normalized);

        return $normalized;
    }

    /**
     * @param  array<string, array<string, scalar|null>>  $options
     */
    private static function optionsHash(array $options): string
    {
        if ($options === []) {
            return '';
        }
        array_walk($options, fn (array &$values) => ksort($values));

        return substr(hash('sha256', (string) json_encode($options, JSON_UNESCAPED_UNICODE)), 0, 16);
    }

    private function openCartOf(int $customerId): ?Cart
    {
        return Cart::query()->where('customer_id', $customerId)
            ->where('status', CartStatus::Active)->latest('last_activity_at')->first();
    }

    /**
     * Truy vấn các dòng của giỏ theo id; có id không thuộc giỏ → lineNotFound.
     *
     * @param  list<int>  $lineIds
     * @return Builder<CartLine>
     */
    private function lines(Cart $cart, array $lineIds): Builder
    {
        $lineIds = array_values(array_unique(array_map('intval', $lineIds)));
        $query = CartLine::query()->where('cart_id', $cart->id)->whereKey($lineIds);
        if ((clone $query)->count() !== count($lineIds)) {
            throw CartRejected::lineNotFound();
        }

        return $query;
    }

    private function line(Cart $cart, int $lineId): CartLine
    {
        return CartLine::query()->where('cart_id', $cart->id)->whereKey($lineId)->first() ?? throw CartRejected::lineNotFound();
    }

    private function assertOpen(Cart $cart): void
    {
        if (! $cart->status->isOpen()) {
            throw CartRejected::closed();
        }
    }

    /**
     * @param  array<string, mixed>  $changes  thay đổi khác của giỏ, ghi cùng một lệnh
     */
    private function touch(Cart $cart, array $changes = []): void
    {
        $this->readOnly->forget(self::MEMO);
        $cart->update([...$changes, 'lock_version' => $cart->lock_version + 1, 'last_activity_at' => now()]);
        event(new CartUpdated($cart->public_id, $cart->customer_id));
    }

    private function build(Cart $cart): CartView
    {
        return $this->views->build($cart, $this->locale(), $this->now());
    }

    private function customerId(): ?int
    {
        if (! $this->context->has()) {
            return null;
        }
        $actor = $this->context->actor();

        return $actor->type === ActorType::Customer ? $actor->id : null;
    }

    private function locale(): string
    {
        return $this->context->scope()->locale ?? App::getLocale();
    }

    private function now(): int
    {
        return now()->getTimestamp();
    }
}
