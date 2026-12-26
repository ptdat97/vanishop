<?php

declare(strict_types=1);

namespace Plugin\SearchTerms\Infrastructure;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\Text\VietnameseText;
use Modules\Shared\Support\StoreClock;

/**
 * Từ khoá khách tìm theo ngày: một dòng mỗi ngày + từ khoá đã bỏ dấu, chỉ có số lượt và số sản phẩm tìm thấy ở lượt gần nhất.
 */
final class SearchTermStats
{
    public const string TABLE = 'plg_search_terms_daily';

    /** Số ngày xem được trong Admin. */
    public const array PERIODS = [7, 30, 90, 365];

    private const int KEY_LENGTH = 80;

    private const int RETENTION_DAYS = 400;

    public function add(string $term, int $results): void
    {
        DB::table(self::TABLE)->upsert(
            [['day' => StoreClock::now()->format('Y-m-d'), 'term_key' => mb_substr(VietnameseText::normalize($term), 0, self::KEY_LENGTH), 'term' => $term, 'searches' => 1, 'results' => $results]],
            ['day', 'term_key'],
            ['searches' => DB::raw(self::TABLE.'.searches + 1'), 'results' => $results],
        );
    }

    /**
     * Từ khoá trong `$days` ngày gần nhất, tìm nhiều đứng trước.
     *
     * @param  bool  $withoutResults  chỉ từ khoá mà lượt tìm gần nhất không ra sản phẩm nào
     * @return LengthAwarePaginator<int, array{term: string, searches: int, results: int, last_searched: string}>
     */
    public function page(int $days, bool $withoutResults, string $search, int $perPage): LengthAwarePaginator
    {
        $totals = DB::table(self::TABLE)->where('day', '>', StoreClock::now()->modify("-{$days} days")->format('Y-m-d'))
            ->groupBy('term_key')->selectRaw('term_key, sum(searches) as searches, max(day) as last_day');
        $needle = VietnameseText::normalize($search);

        return DB::query()->fromSub($totals, 'totals')
            ->join(self::TABLE.' as latest', fn (JoinClause $join) => $join->on('latest.term_key', '=', 'totals.term_key')->on('latest.day', '=', 'totals.last_day'))
            ->when($withoutResults, fn (Builder $query) => $query->where('latest.results', 0))
            ->when($needle !== '', fn (Builder $query) => $query->where('latest.term_key', 'like', "%{$needle}%"))
            ->orderByDesc('totals.searches')->orderBy('latest.term_key')
            ->select(['latest.term', 'totals.searches', 'latest.results', 'latest.day'])
            ->paginate($perPage)->withQueryString()
            ->through(fn (object $row): array => ['term' => (string) $row->term, 'searches' => (int) $row->searches, 'results' => (int) $row->results, 'last_searched' => (string) $row->day]);
    }

    public function prune(): int
    {
        return DB::table(self::TABLE)->where('day', '<', StoreClock::now()->modify('-'.self::RETENTION_DAYS.' days')->format('Y-m-d'))->delete();
    }
}
