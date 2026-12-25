<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Customer\Contracts\Customers;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Notifier;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Storefront\Contracts\ProductCards;
use Plugin\BackInStock\BackInStockServiceProvider;
use Plugin\BackInStock\Persistence\StockBatch;
use Plugin\BackInStock\Persistence\Subscription;

/**
 * Báo khách khi SKU có hàng lại (đặc tả §2.2): mỗi lô báo tồn × hệ số khách đăng ký sớm nhất, mỗi đăng ký đúng một tin.
 *
 * Lô kế tiếp chỉ chạy khi tồn tăng quá mức của lô trước, khi SKU hết hàng rồi có lại, hoặc sau `batch_interval_hours` mà vẫn
 * còn hàng — tồn giảm rồi tăng lại trong mức cũ (giỏ giữ rồi nhả hàng) không báo thêm.
 */
final class RestockNotifier
{
    public const string TYPE = 'back_in_stock';

    /** Chờ trước khi báo: gom nhiều lần đổi tồn, bỏ qua dao động ngắn. */
    private const int DELAY_SECONDS = 120;

    public function __construct(
        private readonly SellableStock $stock,
        private readonly VariantDirectory $variants,
        private readonly ProductCards $cards,
        private readonly PriceResolver $prices,
        private readonly MoneyFormatter $money,
        private readonly Notifier $notifier,
        private readonly Customers $customers,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  list<int>  $variantIds
     */
    public function stockChanged(array $variantIds): void
    {
        $this->queue($variantIds, self::DELAY_SECONDS);
    }

    /**
     * Xét lại mọi SKU đang có khách chờ: lô kế tiếp tới giờ, hoặc lần đổi tồn bị mất.
     *
     * @return int số SKU được đưa vào hàng đợi
     */
    public function sweep(): int
    {
        $queued = 0;
        $variantIds = Subscription::query()->where('status', Subscription::WAITING)->distinct()->orderBy('variant_id')->pluck('variant_id')->all();
        foreach (array_chunk($variantIds, 500) as $chunk) {
            $ready = array_keys(array_filter($this->stock->of($chunk), fn (int $available): bool => $available >= $this->minAvailable()));
            $this->queue($ready, 0);
            $queued += count($ready);
        }

        return $queued;
    }

    /**
     * @param  bool  $now  nhân viên bấm "Báo ngay": bỏ qua thời gian chờ giữa hai lô
     * @return int số khách được báo
     */
    public function notify(int $variantId, bool $now = false): int
    {
        $first = Subscription::query()->where('variant_id', $variantId)->where('status', Subscription::WAITING)->orderBy('id')->first();
        if ($first === null) {
            return 0;
        }
        $available = $this->stock->of([$variantId])[$variantId] ?? 0;
        if ($available < $this->minAvailable()) {
            StockBatch::query()->whereKey($variantId)->delete();

            return 0;
        }
        $variant = $this->variants->find([$variantId])[$variantId] ?? null;
        if ($variant === null || $variant->status !== 'active' || $this->cards->forIds([$variant->productId], $first->locale) === []) {
            Subscription::query()->where('variant_id', $variantId)->where('status', Subscription::WAITING)->update(Subscription::closing(Subscription::DISCONTINUED));

            return 0;
        }
        if (! $this->claimBatch($variantId, $available, $now)) {
            return 0;
        }

        $ratio = max(0, (int) $this->settings->get(BackInStockServiceProvider::ID, 'notify_ratio', 3));
        $limit = $ratio === 0 || $available >= AvailabilityReader::UNLIMITED ? PHP_INT_MAX : $available * $ratio;
        $sent = 0;
        $cards = [];
        foreach (Subscription::query()->where('variant_id', $variantId)->where('status', Subscription::WAITING)->lazyById(100) as $subscription) {
            $cards[$subscription->locale] ??= $this->cards->forIds([$variant->productId], $subscription->locale)[0] ?? null;
            $card = $cards[$subscription->locale];
            if ($card !== null && $this->send($subscription, $variant->sku, $card) && ++$sent >= $limit) {
                break;
            }
        }

        return $sent;
    }

    /**
     * @param  list<int>  $variantIds
     */
    private function queue(array $variantIds, int $delay): void
    {
        $waiting = $variantIds === [] ? [] : Subscription::query()->whereIn('variant_id', $variantIds)->where('status', Subscription::WAITING)
            ->distinct()->pluck('variant_id')->all();
        foreach ($waiting as $variantId) {
            NotifyRestockedVariant::dispatch((int) $variantId)->delay($delay);
        }
    }

    /** Giành lượt báo của SKU; hai tiến trình cùng xét một SKU thì chỉ một bên được báo. */
    private function claimBatch(int $variantId, int $available, bool $now): bool
    {
        $interval = max(1, (int) $this->settings->get(BackInStockServiceProvider::ID, 'batch_interval_hours', 6));

        return DB::transaction(function () use ($variantId, $available, $now, $interval): bool {
            StockBatch::query()->insertOrIgnore(['variant_id' => $variantId, 'available' => 0, 'notified_at' => null]);
            $batch = StockBatch::query()->lockForUpdate()->findOrFail($variantId);
            $due = $batch->notified_at === null || $available > $batch->available || $batch->notified_at->lte(now()->subHours($interval));
            if (! $due && ! $now) {
                return false;
            }
            $batch->update(['available' => $available, 'notified_at' => now()]);

            return true;
        });
    }

    /**
     * Ghi tin và đóng đăng ký trong một giao dịch: không gửi hai lần, không đóng mà chưa có tin. Khách chưa gửi được (SKU chưa có
     * giá ở tiền tệ của họ, chỉ để SĐT mà cửa hàng chưa có mẫu tin cho SĐT) vẫn ở trạng thái chờ và không chiếm chỗ trong lô.
     *
     * @param  array<string, mixed>  $card
     */
    private function send(Subscription $subscription, string $sku, array $card): bool
    {
        $context = new PricingContext(now()->getTimestamp(), customerId: $subscription->customer_id, currencyCode: $subscription->currency_code);
        $price = $this->prices->forVariants([$subscription->variant_id], $context)[$subscription->variant_id] ?? null;
        $hidden = (bool) ($card['price_hidden'] ?? false) && $subscription->customer_id === null;
        if ($price === null && ! ($card['price_hidden'] ?? false)) {
            return false;
        }
        $customer = $subscription->customer_id === null ? null : $this->customers->find($subscription->customer_id);
        $locale = $subscription->locale;
        $name = (string) $card['name'];
        $request = new NotificationRequest(
            type: self::TYPE,
            key: self::TYPE.':'.$subscription->id,
            recipient: new Recipient(phone: $subscription->phone, email: $subscription->email, name: $customer?->fullName, customerId: $customer?->id, locale: $locale),
            variables: [
                'customer_name' => $customer?->fullName,
                'product_name' => $name,
                'variant_label' => $subscription->variant_label,
                'item_name' => $subscription->variant_label === null ? $name : "{$name} ({$subscription->variant_label})",
                'product_url' => LocalizedUrls::route('storefront.product', ['slug' => $card['slug'], 'sku' => $sku], $locale),
                'image_url' => $card['image_url'] ?? null,
                'price' => $price === null || $hidden ? null : $this->money->format($price->amount, $locale),
                'unsubscribe_url' => LocalizedUrls::route('storefront.p.vani-back-in-stock.unsubscribe', ['token' => $subscription->token], $locale),
            ],
        );

        return DB::transaction(function () use ($subscription, $request): bool {
            $waiting = Subscription::query()->whereKey($subscription->id)->where('status', Subscription::WAITING)->lockForUpdate()->first();
            if ($waiting === null || $this->notifier->notify($request) === []) {
                return false;
            }
            $waiting->update([...Subscription::closing(Subscription::NOTIFIED), 'notified_at' => now()]);

            return true;
        });
    }

    private function minAvailable(): int
    {
        return max(1, (int) $this->settings->get(BackInStockServiceProvider::ID, 'min_available', 1));
    }
}
