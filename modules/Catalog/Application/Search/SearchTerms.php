<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Search;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\Data\ProductSearchQuery;
use Modules\Catalog\Contracts\SearchTermRecorder;
use Modules\Shared\Domain\Text\VietnameseText;
use Modules\Shared\Support\StoreClock;

/**
 * Từ khoá khách tìm (`search_term_daily`): một dòng mỗi ngày + từ khoá đã bỏ dấu, chỉ có số lượt và số sản phẩm tìm thấy ở
 * lượt gần nhất. Số sản phẩm do server tự đếm, không nhận từ trình duyệt.
 */
final class SearchTerms implements SearchTermRecorder
{
    public const array PERIODS = [7, 30, 90, 365];

    private const int DEDUPE_MINUTES = 30;

    private const int MAX_LENGTH = 80;

    private const int RETENTION_DAYS = 400;

    public function __construct(private readonly Cache $cache, private readonly ProductSearch $products) {}

    public function record(string $text, string $viewer): bool
    {
        $term = mb_substr(mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text))), 0, self::MAX_LENGTH);
        $key = mb_substr(VietnameseText::normalize($term), 0, self::MAX_LENGTH);
        if (mb_strlen($key) < 2 || $this->hasContact($term)) {
            return false;
        }
        if (! $this->cache->add('vani:search-term:'.hash('sha256', "{$viewer}|{$key}"), 1, now()->addMinutes(self::DEDUPE_MINUTES))) {
            return false;
        }

        $results = $this->products->search(new ProductSearchQuery(brandIds: [], now: now()->getTimestamp(), text: $text, perPage: 1))->total;
        DB::table('search_term_daily')->upsert(
            [['day' => StoreClock::now()->format('Y-m-d'), 'term_key' => $key, 'term' => $term, 'searches' => 1, 'results' => $results]],
            ['day', 'term_key'],
            ['searches' => DB::raw('search_term_daily.searches + 1'), 'results' => $results],
        );

        return true;
    }

    /**
     * Từ khoá trong `$days` ngày gần nhất, tìm nhiều đứng trước.
     *
     * @param  bool  $withoutResults  chỉ từ khoá mà lượt tìm gần nhất không ra sản phẩm nào
     * @return LengthAwarePaginator<int, array{term: string, searches: int, results: int, last_searched: string}>
     */
    public function page(int $days, bool $withoutResults, string $search, int $perPage): LengthAwarePaginator
    {
        $totals = DB::table('search_term_daily')->where('day', '>', StoreClock::now()->modify("-{$days} days")->format('Y-m-d'))
            ->groupBy('term_key')->selectRaw('term_key, sum(searches) as searches, max(day) as last_day');
        $needle = VietnameseText::normalize($search);

        return DB::query()->fromSub($totals, 'totals')
            ->join('search_term_daily as latest', fn (JoinClause $join) => $join->on('latest.term_key', '=', 'totals.term_key')->on('latest.day', '=', 'totals.last_day'))
            ->when($withoutResults, fn (Builder $query) => $query->where('latest.results', 0))
            ->when($needle !== '', fn (Builder $query) => $query->where('latest.term_key', 'like', "%{$needle}%"))
            ->orderByDesc('totals.searches')->orderBy('latest.term_key')
            ->select(['latest.term', 'totals.searches', 'latest.results', 'latest.day'])
            ->paginate($perPage)->withQueryString()
            ->through(fn (object $row): array => ['term' => (string) $row->term, 'searches' => (int) $row->searches, 'results' => (int) $row->results, 'last_searched' => (string) $row->day]);
    }

    public function prune(): int
    {
        return DB::table('search_term_daily')->where('day', '<', StoreClock::now()->modify('-'.self::RETENTION_DAYS.' days')->format('Y-m-d'))->delete();
    }

    /** Khách dán nhầm email hoặc số điện thoại vào ô tìm: không giữ lại. */
    private function hasContact(string $term): bool
    {
        return str_contains($term, '@') || preg_match('/\d{9}/', (string) preg_replace('/[\s.\-()]+/', '', $term)) === 1;
    }
}
