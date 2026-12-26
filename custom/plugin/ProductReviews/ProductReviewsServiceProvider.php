<?php

declare(strict_types=1);

namespace Plugin\ProductReviews;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Notification\Contracts\Data\NotificationType;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Ordering\Events\OrderDelivered;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\ProductReviews\Console\BackfillCommand;
use Plugin\ProductReviews\Console\InviteCommand;
use Plugin\ProductReviews\Database\ProductReviewsDemoContent;
use Plugin\ProductReviews\Infrastructure\CardRatingEnricher;
use Plugin\ProductReviews\Infrastructure\ProductRatingEnricher;
use Plugin\ProductReviews\Infrastructure\ProductSummaries;
use Plugin\ProductReviews\Infrastructure\PurchaseLedger;
use Plugin\ProductReviews\Infrastructure\Rating;
use Plugin\ProductReviews\Infrastructure\RatingMarkup;
use Plugin\ProductReviews\Infrastructure\ReviewInvitations;
use Plugin\ProductReviews\Infrastructure\ReviewModeration;
use Plugin\ProductReviews\Infrastructure\ReviewQueue;
use Plugin\ProductReviews\Infrastructure\ReviewReader;
use Plugin\ProductReviews\Infrastructure\ReviewSettings;
use Plugin\ProductReviews\Infrastructure\ReviewsPersonalData;
use Plugin\ProductReviews\Persistence\Purchase;
use Plugin\ProductReviews\Persistence\Review;
use Plugin\ProductReviews\Persistence\Summary;

/**
 * Đánh giá sản phẩm (docs/05-plugin/specs/product-reviews.md): chỉ khách đã nhận hàng đánh giá được; cửa hàng duyệt và trả lời;
 * điểm sao hiện ở trang sản phẩm, thẻ sản phẩm và JSON-LD.
 */
final class ProductReviewsServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.product-reviews';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-product-reviews');
        $this->permissions([
            'reviews.view' => 'vani-product-reviews::texts.permission_view',
            'reviews.moderate' => 'vani-product-reviews::texts.permission_moderate',
        ], [PermissionRegistry::PRESET_CONTENT]);
        $text = 'vani-product-reviews::texts.settings.';
        $this->settings([
            ['key' => 'moderation', 'label' => $text.'moderation', 'type' => 'select', 'default' => ReviewSettings::MANUAL, 'options' => [
                ReviewSettings::MANUAL => $text.'moderation_manual', ReviewSettings::AUTO => $text.'moderation_auto',
            ]],
            ['key' => 'blocked_words', 'label' => $text.'blocked_words', 'type' => 'text', 'help' => $text.'blocked_words_help'],
            ['key' => 'invite_after_days', 'label' => $text.'invite_after_days', 'type' => 'int', 'default' => 3, 'help' => $text.'invite_after_days_help', 'rules' => ['min:0', 'max:60']],
            ['key' => 'review_window_days', 'label' => $text.'review_window_days', 'type' => 'int', 'default' => 90, 'rules' => ['min:1', 'max:365']],
            ['key' => 'edit_days', 'label' => $text.'edit_days', 'type' => 'int', 'default' => 30, 'rules' => ['min:0', 'max:365']],
            ['key' => 'max_photos', 'label' => $text.'max_photos', 'type' => 'int', 'default' => 5, 'help' => $text.'max_photos_help', 'rules' => ['min:0', 'max:10']],
            ['key' => 'ask_fit', 'label' => $text.'ask_fit', 'type' => 'bool', 'default' => true],
        ], [PermissionRegistry::PRESET_CONTENT]);
        $this->storefrontSettings(['max_photos', 'ask_fit']);

        $this->app->make(NotificationCatalog::class)->define(new NotificationType(
            ReviewInvitations::TYPE, 'vani-product-reviews::texts.mail.type', ['customer_name', 'order_number', 'items', 'review_url'],
            ['mail' => ['subject' => 'vani-product-reviews::texts.mail.subject', 'body' => 'vani-product-reviews::texts.mail.body']],
        ));

        $this->onEvent(OrderDelivered::class, fn (OrderDelivered $event) => $this->app->make(PurchaseLedger::class)->delivered($event->orderId));
        $this->onEvent(CustomerMerged::class, function (CustomerMerged $event): void {
            $this->app->make(PurchaseLedger::class)->move($event->sourceId, $event->targetId);
            Review::query()->where('customer_id', $event->sourceId)->update(['customer_id' => $event->targetId]);
        });
        $this->contribute(PersonalDataProvider::TAG, ReviewsPersonalData::class);
        $this->onEvent(CustomerAnonymized::class, function (CustomerAnonymized $event): void {
            $this->app->make(ReviewModeration::class)->anonymize($event->customerId);
            $this->app->make(PurchaseLedger::class)->forget($event->customerId);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([BackfillCommand::class, InviteCommand::class]);
            if (! $this->app->isProduction()) {
                $this->contribute(DemoContent::TAG, ProductReviewsDemoContent::class);
            }
        }
        $this->schedule(function (Schedule $schedule): void {
            $schedule->command('vani:product-reviews:invite')->hourlyAt(20)->withoutOverlapping()->onOneServer();
            $schedule->command('vani:product-reviews:backfill --days=3')->dailyAt('03:50')->withoutOverlapping()->onOneServer();
        });
        $this->operationTasks([
            new OperationTask('product-reviews.invite', 'vani:product-reviews:invite', 'vani-product-reviews::texts.operations.invite.label', 'vani-product-reviews::texts.operations.invite.description', OperationTask::CATALOG),
            new OperationTask('product-reviews.backfill', 'vani:product-reviews:backfill', 'vani-product-reviews::texts.operations.backfill.label', 'vani-product-reviews::texts.operations.backfill.description', OperationTask::CATALOG),
        ]);

        $this->storefront();
        $this->admin();
    }

    private function storefront(): void
    {
        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-product-reviews');
        $this->storefrontRoutes($this->pluginPath('Http/routes/storefront-api.php'));
        $this->storefrontPages($this->pluginPath('Http/routes/pages.php'), ['vi' => 'danh-gia-don-hang', 'en' => 'review-order']);
        $this->accountRoutes($this->pluginPath('Http/routes/account.php'), ['vi' => 'danh-gia', 'en' => 'reviews']);
        $this->accountPage('reviews', 'vani-product-reviews::storefront.menu', 'storefront.p.vani-product-reviews.account.index', 305);

        $this->contribute(StorefrontEnricher::TAG, ProductRatingEnricher::class);
        $this->contribute(StorefrontEnricher::TAG, CardRatingEnricher::class);
        $this->onFilter('vani.storefront.structured_data.product', fn (array $data, array $product): array => $this->app->make(RatingMarkup::class)->add($data, (int) $product['id']));

        $this->onSlot('vani.storefront.plp.card.actions', fn (array $product): ?SlotView => ($rating = $product['extensions'][self::ID] ?? null) === null
            ? null
            : new SlotView('vani-product-reviews::rating', ['rating' => $rating, 'average' => Rating::label((float) $rating['average']), 'href' => null]));
        $this->onSlot('vani.storefront.pdp.after_title', fn (array $product): ?SlotView => ($rating = $product['extensions'][self::ID] ?? null) === null
            ? null
            : new SlotView('vani-product-reviews::rating', ['rating' => $rating, 'average' => Rating::label((float) $rating['average']), 'href' => '#vani-reviews']));
        $this->onSlot('vani.storefront.pdp.after_videos', function (array $product): ?SlotView {
            $summary = $product['extensions'][self::ID] ?? null;
            if ($summary === null) {
                return null;
            }
            $reader = $this->app->make(ReviewReader::class);
            $page = $reader->published((int) $product['id']);
            $fits = array_sum($summary['fit']);

            return new SlotView('vani-product-reviews::reviews', [
                'summary' => $summary, 'average' => Rating::label((float) $summary['average']), 'distribution' => (array) $summary['distribution'],
                'fitPercent' => $fits === 0 ? null : (int) round($summary['fit']['true'] / $fits * 100),
                'reviews' => $reader->present($page->items()), 'hasMore' => $page->hasMorePages(), 'sorts' => ReviewReader::SORTS,
                'listUrl' => route('api.storefront.x.vani-product-reviews.products.reviews', $product['id']),
                'scriptSrc' => $this->asset('product-reviews.js'),
            ]);
        });
        $this->onSlot('vani.storefront.account.order_detail', fn (array $order): ?SlotView => Purchase::query()->whereIn('order_line_id', array_column($order['lines'], 'id'))
            ->where('delivered_at', '>', now()->subDays($this->app->make(ReviewSettings::class)->reviewWindowDays()))->whereDoesntHave('review')->exists()
            ? new SlotView('vani-product-reviews::order')
            : null);
    }

    private function admin(): void
    {
        $this->adminMenu('product-reviews', 'vani-product-reviews::texts.menu', 'admin.plugins.vani-product-reviews.index', 'reviews.view', 230, group: 'catalog');
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('ProductReviews', $this->pluginPath('Resources/js/Pages'));
        $this->adminColumn('product', 'rating', 'vani-product-reviews::texts.menu', permission: 'reviews.view', resolve: fn (array $productIds): array => array_map(
            fn (Summary $summary): string => Rating::label($summary->average()).' · '.$summary->count,
            $this->app->make(ProductSummaries::class)->of($productIds),
        ));
        $this->onSlot('vani.admin.dashboard.tasks', function (): array {
            if (! Gate::allows('reviews.view')) {
                return [];
            }
            $queue = $this->app->make(ReviewQueue::class);

            return [
                ['key' => 'reviews.pending', 'label' => __('vani-product-reviews::texts.task_pending'), 'count' => $queue->count(Review::PENDING), 'url' => route('admin.plugins.vani-product-reviews.index'), 'tone' => 'info', 'order' => 37],
                ['key' => 'reviews.low', 'label' => __('vani-product-reviews::texts.task_low'), 'count' => $queue->lowPending(), 'url' => route('admin.plugins.vani-product-reviews.index', ['rating' => ReviewQueue::LOW]), 'tone' => 'warning', 'order' => 38],
            ];
        });
    }
}
