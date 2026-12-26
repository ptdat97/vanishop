<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\SearchTerms\Console\PruneSearchTermsCommand;
use Plugin\SearchTerms\Infrastructure\SearchTermStats;
use Plugin\SearchTerms\SearchTermsServiceProvider;

beforeEach(function () {
    $this->plugin = fn (string $action) => app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PluginManager::class)->{$action}(SearchTermsServiceProvider::ID));
    ($this->plugin)('install');
    ($this->plugin)('enable');
    app()->register(SearchTermsServiceProvider::class);
    app(Kernel::class)->registerCommand(app(PruneSearchTermsCommand::class));
    $this->beacon = fn (string $query, string $browser = 'A') => $this->post('/api/storefront/v1/search/terms', ['q' => $query], ['Sec-Fetch-Site' => 'same-origin', 'User-Agent' => $browser])->assertNoContent();
    $this->page = '/admin/plugins/vani-search-terms';
});

it('cộng lượt theo ngày: gộp có dấu và không dấu, giữ số sản phẩm của lượt gần nhất', function () {
    foreach ([['đầm lụa', 1], ['dam lua', 0], ['quần bò', 3]] as [$term, $results]) {
        app(SearchTermStats::class)->add($term, $results);
    }

    expect(DB::table(SearchTermStats::TABLE)->orderBy('term_key')->get(['term_key', 'term', 'searches', 'results'])->map(fn (object $row): array => (array) $row)->all())->toEqual([
        ['term_key' => 'dam lua', 'term' => 'đầm lụa', 'searches' => 2, 'results' => 0],
        ['term_key' => 'quan bo', 'term' => 'quần bò', 'searches' => 1, 'results' => 3],
    ]);
});

it('khách mở trang kết quả: đếm lượt Core đã tính (đã lọc trùng)', function () {
    skipOnMysqlSearch();
    ($this->beacon)('Đầm  lụa');
    ($this->beacon)('dam lua'); // cùng người: Core không phát event
    ($this->beacon)('dam lua', 'B');

    expect(DB::table(SearchTermStats::TABLE)->pluck('searches', 'term')->all())->toBe(['đầm lụa' => 2]);
});

it('plugin tắt: beacon vẫn 204, không đếm', function () {
    skipOnMysqlSearch();
    ($this->plugin)('disable');
    ($this->beacon)('đầm');

    expect(DB::table(SearchTermStats::TABLE)->count())->toBe(0);
});

it('trang Admin: cộng lượt theo khoảng ngày, lọc từ khoá không ra sản phẩm theo lượt tìm gần nhất; dọn dữ liệu cũ', function () {
    $row = fn (int $daysAgo, string $term, int $searches, int $results): array => ['day' => now()->subDays($daysAgo)->toDateString(), 'term_key' => $term, 'term' => $term, 'searches' => $searches, 'results' => $results];
    DB::table(SearchTermStats::TABLE)->insert([
        $row(20, 'dam', 5, 0), $row(2, 'dam', 3, 4), // nay đã có hàng
        $row(3, 'juyp', 4, 0), $row(60, 'juyp', 9, 0), $row(500, 'cu', 1, 0),
    ]);
    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');

    $rows = fn (string $query = ''): array => $this->get($this->page.$query)->assertOk()->inertiaProps('terms');
    expect(array_map(fn (array $term): array => [$term['term'], $term['searches'], $term['results']], $rows()))->toBe([['dam', 8, 4], ['juyp', 4, 0]])
        ->and(array_column($rows('?without_results=1'), 'term'))->toBe(['juyp'])
        ->and($rows('?days=90&q=Juýp')[0]['searches'])->toBe(13);

    $this->artisan('vani:search-terms:prune')->assertSuccessful();
    expect(DB::table(SearchTermStats::TABLE)->where('term', 'cu')->exists())->toBeFalse()
        ->and(DB::table(SearchTermStats::TABLE)->count())->toBe(4);
});

it('trang Admin cần catalog.view', function () {
    $this->actingAs(T::staff(['admin.access']), 'staff')->get($this->page)->assertForbidden();
});
