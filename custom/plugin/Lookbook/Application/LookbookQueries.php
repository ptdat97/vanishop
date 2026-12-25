<?php

declare(strict_types=1);

namespace Plugin\Lookbook\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Plugin\Lookbook\Persistence\Lookbook;

/** Truy vấn đọc của lookbook: trang công khai, Storefront API và danh sách Admin — controller không tự truy vấn (R9). */
final class LookbookQueries
{
    public function published(string $slug): ?Lookbook
    {
        return Lookbook::query()->visible()->with('images')->where('slug', $slug)->first();
    }

    /**
     * @return LengthAwarePaginator<int, Lookbook>
     */
    public function publishedPage(int $perPage): LengthAwarePaginator
    {
        return Lookbook::query()->visible()->with('images')->orderBy('position')->orderByDesc('id')->paginate($perPage);
    }

    /**
     * @return LengthAwarePaginator<int, Lookbook>
     */
    public function search(string $search, int $perPage): LengthAwarePaginator
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        return Lookbook::query()->withCount('images')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('slug', 'like', $like)->orWhere('search_name', 'like', $like)))
            ->orderBy('position')->orderByDesc('id')->paginate($perPage)->withQueryString();
    }
}
