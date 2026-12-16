<?php

declare(strict_types=1);

namespace Modules\Shared\Http;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * Phân trang chung của danh sách Admin: số dòng/trang lấy từ query `per_page` trong danh sách lựa chọn (giá trị lạ → mặc
 * định, không lỗi), props trả cho `Pagination.vue` một kiểu duy nhất:
 *
 *   $page = $query->paginate(ListPage::perPage($request))->withQueryString();
 *   'pagination' => ListPage::props($page),
 *   <Pagination :page="pagination" @change="…" @per-page-change="…" />
 *
 * Plugin được dùng (PLUGIN_PUBLIC_SUPPORT trong tests/Architecture/plugin-api.php).
 */
final class ListPage
{
    /** Lựa chọn số dòng/trang mặc định của mọi danh sách; lựa chọn đầu là mặc định. */
    public const array PER_PAGE_OPTIONS = [30, 50, 100];

    /**
     * @param  non-empty-list<int>  $options
     */
    public static function perPage(Request $request, array $options = self::PER_PAGE_OPTIONS): int
    {
        $requested = (int) $request->query('per_page');

        return in_array($requested, $options, true) ? $requested : $options[0];
    }

    /**
     * @param  LengthAwarePaginator<array-key, mixed>  $page
     * @param  non-empty-list<int>  $options
     * @return array{current: int, last: int, from: int|null, to: int|null, total: int, per_page: int, per_page_options: list<int>}
     */
    public static function props(LengthAwarePaginator $page, array $options = self::PER_PAGE_OPTIONS): array
    {
        return [
            'current' => $page->currentPage(),
            'last' => $page->lastPage(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
            'total' => $page->total(),
            'per_page' => $page->perPage(),
            'per_page_options' => $options,
        ];
    }

    /**
     * Props cho danh sách tự phân trang (không có paginator — vd. lưới tồn phân trang theo sản phẩm).
     *
     * @param  non-empty-list<int>  $options
     * @return array{current: int, last: int, from: int|null, to: int|null, total: int, per_page: int, per_page_options: list<int>}
     */
    public static function counted(int $current, int $perPage, int $total, array $options = self::PER_PAGE_OPTIONS): array
    {
        $last = max(1, (int) ceil($total / max(1, $perPage)));
        $current = min(max(1, $current), $last);

        return [
            'current' => $current,
            'last' => $last,
            'from' => $total === 0 ? null : ($current - 1) * $perPage + 1,
            'to' => $total === 0 ? null : min($current * $perPage, $total),
            'total' => $total,
            'per_page' => $perPage,
            'per_page_options' => $options,
        ];
    }
}
