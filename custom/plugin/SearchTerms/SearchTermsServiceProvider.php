<?php

declare(strict_types=1);

namespace Plugin\SearchTerms;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Catalog\Events\ProductsSearched;
use Modules\Extension\PluginServiceProvider;
use Modules\Shared\Contracts\Data\OperationTask;
use Plugin\SearchTerms\Console\PruneSearchTermsCommand;
use Plugin\SearchTerms\Infrastructure\SearchTermStats;

/**
 * Từ khoá khách tìm (core-plugin-extraction T5): Core nhận beacon, lọc trùng, bỏ thông tin liên hệ và phát `ProductsSearched`;
 * plugin cộng theo ngày và hiện ở tab dưới mục Sản phẩm.
 */
final class SearchTermsServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.search-terms';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-search-terms');
        $this->migrations($this->pluginPath('Database/migrations'));

        $this->onEvent(ProductsSearched::class, fn (ProductsSearched $event) => $this->app->make(SearchTermStats::class)->add($event->term, $event->results));
        $this->schedule(function (Schedule $schedule): void {
            $schedule->command('vani:search-terms:prune')->dailyAt('03:30')->withoutOverlapping()->onOneServer();
        });
        $this->operationTasks([
            new OperationTask('search-terms.prune', 'vani:search-terms:prune', 'vani-search-terms::texts.operations.prune.label', 'vani-search-terms::texts.operations.prune.description', OperationTask::CLEANUP, run: OperationTask::RUN_NOW),
        ]);
        $this->adminMenuTab('catalog', 'search-terms', 'vani-search-terms::texts.tab', 'admin.plugins.vani-search-terms.index', 'catalog.view', 76);
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('SearchTerms', $this->pluginPath('Resources/js/Pages'));

        if ($this->app->runningInConsole()) {
            $this->commands([PruneSearchTermsCommand::class]);
        }
    }
}
