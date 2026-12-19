<?php

declare(strict_types=1);

namespace Plugin\ProductViews;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Catalog\Events\ProductViewed;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\PluginServiceProvider;
use Modules\Shared\Contracts\Data\OperationTask;
use Plugin\ProductViews\Console\FlushViewsCommand;
use Plugin\ProductViews\Database\ProductViewsDemoContent;
use Plugin\ProductViews\Infrastructure\ViewCounter;

/**
 * Lượt xem sản phẩm (core-plugin-extraction T2): Core nhận beacon, lọc trùng và phát `ProductViewed`; plugin đếm trong cache,
 * ghi dồn mỗi phút, gộp theo ngày hằng đêm và hiện cột "Lượt xem 30 ngày" ở danh sách sản phẩm Admin.
 */
final class ProductViewsServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.product-views';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-product-views');
        if ($this->app->runningInConsole() && ! $this->app->isProduction()) {
            $this->contribute(DemoContent::TAG, ProductViewsDemoContent::class);
        }
        $this->migrations($this->pluginPath('Database/migrations'));

        $this->onEvent(ProductViewed::class, fn (ProductViewed $event) => $this->app->make(ViewCounter::class)->add($event->productId));
        $this->schedule(function (Schedule $schedule): void {
            $schedule->command('vani:product-views:flush')->everyMinute()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:product-views:flush --compact')->dailyAt('04:40')->withoutOverlapping()->onOneServer();
        });
        $this->operationTasks([
            new OperationTask('product-views.flush', 'vani:product-views:flush', 'vani-product-views::texts.operations.flush.label', 'vani-product-views::texts.operations.flush.description', OperationTask::CATALOG, run: OperationTask::RUN_NOW),
            new OperationTask('product-views.compact', 'vani:product-views:flush --compact', 'vani-product-views::texts.operations.compact.label', 'vani-product-views::texts.operations.compact.description', OperationTask::CLEANUP),
        ]);
        $this->adminColumn('product', 'views', 'vani-product-views::texts.product_views_service_provider.views_30_days',
            resolve: fn (array $productIds): array => $this->app->make(ViewCounter::class)->counts($productIds) + array_fill_keys($productIds, 0));

        if ($this->app->runningInConsole()) {
            $this->commands([FlushViewsCommand::class]);
        }
    }
}
