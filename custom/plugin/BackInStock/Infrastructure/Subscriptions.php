<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Customer\Contracts\Customers;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Contracts\StoreCurrencies;
use Modules\Storefront\Contracts\ProductCards;
use Plugin\BackInStock\BackInStockServiceProvider;
use Plugin\BackInStock\Persistence\StockBatch;
use Plugin\BackInStock\Persistence\Subscription;

/**
 * Đăng ký chờ hàng của khách (đặc tả §2.1, §2.3): nhận, huỷ, hết hạn, xoá liên hệ, gộp và ẩn danh khách.
 */
final class Subscriptions
{
    /** Số đăng ký đang chờ tối đa của một liên hệ. */
    public const int MAX_WAITING = 20;

    /** Tin đã báo còn hiện trong tài khoản khách bao lâu. */
    public const int SHOWN_DAYS = 30;

    /** Đăng ký đã đóng giữ email/SĐT bao lâu. */
    public const int CONTACT_DAYS = 180;

    public function __construct(
        private readonly VariantDirectory $variants,
        private readonly CatalogReader $catalog,
        private readonly ProductCards $cards,
        private readonly SellableStock $stock,
        private readonly StoreCurrencies $currencies,
        private readonly Settings $settings,
        private readonly Customers $customers,
    ) {}

    /**
     * Khách nhập ít nhất một trong hai liên hệ; `$phone` đã chuẩn hoá E.164. Đang chờ cùng SKU với cùng liên hệ → trả đăng ký cũ.
     *
     * @throws SubscriptionRejected
     */
    public function subscribe(int $variantId, ?string $email, ?string $phone, ?int $customerId, string $source): Subscription
    {
        $locale = App::getLocale();
        $variant = $this->variants->find([$variantId])[$variantId] ?? null;
        $card = $variant === null || $variant->status !== 'active' ? null : $this->cards->forIds([$variant->productId], $locale)[0] ?? null;
        if ($variant === null || $card === null) {
            throw new SubscriptionRejected(SubscriptionRejected::VARIANT_UNAVAILABLE);
        }
        if ($this->stock->purchasable($variantId)) {
            throw new SubscriptionRejected(SubscriptionRejected::ALREADY_IN_STOCK);
        }

        $email = $email === null ? null : mb_strtolower($email);
        $key = hash('sha256', $variantId.'|'.($email ?? $phone));
        $existing = $this->waitingWith($key, $customerId, $email, $phone);
        if ($existing !== null) {
            return $existing;
        }
        if ($this->waitingOf($email, $phone) >= self::MAX_WAITING) {
            throw new SubscriptionRejected(SubscriptionRejected::TOO_MANY);
        }

        $product = $this->catalog->productDetail((string) $card['slug'], $locale, now()->getTimestamp()) ?? [];
        // SKU đang hết hàng: lần có hàng tới là một đợt mới, không so với lô đã báo trước đó.
        StockBatch::query()->whereKey($variantId)->delete();
        try {
            return Subscription::query()->create([
                'variant_id' => $variantId, 'product_id' => $variant->productId, 'customer_id' => $customerId,
                'variant_label' => mb_substr(VariantLabels::of($product)[$variantId] ?? '', 0, 190) ?: null,
                'email' => $email, 'phone' => $phone, 'locale' => $locale, 'currency_code' => $this->currencies->current(),
                'token' => Str::random(48), 'waiting_key' => $key, 'status' => Subscription::WAITING, 'source' => $source,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            return $this->waitingWith($key, $customerId, $email, $phone) ?? throw $e; // bấm gửi hai lần cùng lúc
        }
    }

    /**
     * Đăng ký đang chờ và đã báo gần đây của khách, mới nhất trước, kèm thẻ sản phẩm (null khi sản phẩm không còn bán).
     *
     * @return list<array{subscription: Subscription, product: array<string, mixed>|null}>
     */
    public function ofCustomer(int $customerId): array
    {
        $subscriptions = Subscription::query()->where('customer_id', $customerId)
            ->where(fn (Builder $query) => $query->where('status', Subscription::WAITING)
                ->orWhere(fn (Builder $inner) => $inner->where('status', Subscription::NOTIFIED)->where('notified_at', '>=', now()->subDays(self::SHOWN_DAYS))))
            ->orderByDesc('id')->limit(100)->get();
        $cards = $this->productCards(array_values($subscriptions->pluck('product_id')->all()));

        return array_values($subscriptions->map(fn (Subscription $subscription): array => [
            'subscription' => $subscription, 'product' => $cards[$subscription->product_id] ?? null,
        ])->all());
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, array<string, mixed>> theo id; sản phẩm không còn bán thì vắng mặt
     */
    public function productCards(array $productIds): array
    {
        $cards = [];
        foreach (array_chunk(array_values(array_unique($productIds)), ProductCards::MAX_IDS) as $chunk) {
            foreach ($this->cards->forIds($chunk, App::getLocale()) as $card) {
                $cards[(int) $card['id']] = $card;
            }
        }

        return $cards;
    }

    public function cancelOwn(int $customerId, int $id): ?Subscription
    {
        return $this->cancel(Subscription::query()->where('customer_id', $customerId)->find($id));
    }

    public function cancelByToken(string $token): ?Subscription
    {
        return $this->cancel(Subscription::query()->where('token', $token)->first());
    }

    /** Huỷ đăng ký đang chờ; đăng ký đã đóng giữ nguyên trạng thái. */
    public function cancel(?Subscription $subscription): ?Subscription
    {
        if ($subscription === null) {
            return null;
        }
        Subscription::query()->whereKey($subscription->id)->where('status', Subscription::WAITING)->update(Subscription::closing(Subscription::CANCELLED));

        return $subscription->refresh();
    }

    /** @return int số đăng ký vừa hết hạn */
    public function expire(): int
    {
        $days = max(1, (int) $this->settings->get(BackInStockServiceProvider::ID, 'expire_days', 90));

        return Subscription::query()->where('status', Subscription::WAITING)->where('created_at', '<', now()->subDays($days))
            ->update(Subscription::closing(Subscription::EXPIRED));
    }

    /** Xoá email/SĐT của đăng ký đã đóng quá lâu, giữ dòng cho thống kê. */
    public function forgetOldContacts(): int
    {
        return Subscription::query()->where('status', '!=', Subscription::WAITING)->where('closed_at', '<', now()->subDays(self::CONTACT_DAYS))
            ->where(fn (Builder $query) => $query->whereNotNull('email')->orWhereNotNull('phone'))
            ->update(['email' => null, 'phone' => null]);
    }

    public function move(int $fromCustomerId, int $toCustomerId): void
    {
        Subscription::query()->where('customer_id', $fromCustomerId)->update(['customer_id' => $toCustomerId]);
    }

    public function forget(int $customerId): void
    {
        Subscription::query()->where('customer_id', $customerId)->where('status', Subscription::WAITING)->update(Subscription::closing(Subscription::CANCELLED));
        Subscription::query()->where('customer_id', $customerId)->update(['email' => null, 'phone' => null]);
    }

    /**
     * Đăng ký cũ cùng SKU và liên hệ. Khách đăng ký lúc chưa đăng nhập, nay đăng nhập đúng liên hệ đó → gắn vào tài khoản;
     * liên hệ của người khác thì không, để không ai huỷ được đăng ký của họ.
     */
    private function waitingWith(string $key, ?int $customerId, ?string $email, ?string $phone): ?Subscription
    {
        $existing = Subscription::query()->where('waiting_key', $key)->first();
        if ($existing !== null && $existing->customer_id === null && $customerId !== null && $this->ownContact($customerId, $email, $phone)) {
            $existing->update(['customer_id' => $customerId]);
        }

        return $existing;
    }

    private function waitingOf(?string $email, ?string $phone): int
    {
        return Subscription::query()->where('status', Subscription::WAITING)
            ->where(fn (Builder $query) => $query->when($email !== null, fn (Builder $inner) => $inner->orWhere('email', $email))
                ->when($phone !== null, fn (Builder $inner) => $inner->orWhere('phone', $phone)))
            ->count();
    }

    private function ownContact(int $customerId, ?string $email, ?string $phone): bool
    {
        $customer = $this->customers->find($customerId);

        return $customer !== null
            && ($email === null || mb_strtolower((string) $customer->email) === $email)
            && ($phone === null || $customer->phone === $phone);
    }
}
