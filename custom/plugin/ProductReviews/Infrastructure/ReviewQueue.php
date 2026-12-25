<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Shared\Support\StoreClock;
use Plugin\ProductReviews\Persistence\Review;

/**
 * Danh sách duyệt đánh giá của Admin: lọc, đếm theo trạng thái, đánh giá thấp cần liên hệ khách.
 *
 * @phpstan-type QueueFilters array{status: string, q: string, rating: string, photos: string, from: string, to: string}
 */
final class ReviewQueue
{
    /** Giá trị lọc "1–2 sao", cùng ngưỡng với bảng việc (D5). */
    public const string LOW = 'low';

    private const int LOW_RATING = 2;

    /**
     * @param  array<string, mixed>  $query
     * @return QueueFilters
     */
    public static function filters(array $query): array
    {
        $text = fn (string $key): string => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($key)) === 1 ? $text($key) : '';

        return [
            'status' => in_array($text('status'), Review::STATUSES, true) ? $text('status') : Review::PENDING,
            'q' => $text('q'),
            'rating' => in_array($text('rating'), ['1', '2', '3', '4', '5', self::LOW], true) ? $text('rating') : '',
            'photos' => $text('photos') === '1' ? '1' : '',
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    /**
     * Chờ duyệt: cũ trước, để không khách nào bị bỏ quên; trạng thái khác: mới trước.
     *
     * @param  QueueFilters  $filters
     * @return LengthAwarePaginator<int, Review>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $like = '%'.addcslashes($filters['q'], '%_\\').'%';

        return Review::query()->with(['purchase', 'photos'])->where('status', $filters['status'])
            ->when($filters['q'] !== '', fn (Builder $query) => $query->whereHas('purchase', fn (Builder $purchase) => $purchase->where('product_name', 'like', $like)->orWhere('order_number', 'like', $like)))
            ->when($filters['rating'] === self::LOW, fn (Builder $query) => $query->where('rating', '<=', self::LOW_RATING))
            ->when(ctype_digit($filters['rating']), fn (Builder $query) => $query->where('rating', (int) $filters['rating']))
            ->when($filters['photos'] === '1', fn (Builder $query) => $query->whereHas('photos'))
            ->when($filters['from'] !== '', fn (Builder $query) => $query->where('created_at', '>=', StoreClock::fromInput($filters['from'].'T00:00')))
            ->when($filters['to'] !== '', fn (Builder $query) => $query->where('created_at', '<', StoreClock::fromInput($filters['to'].'T00:00')->addDay()))
            ->orderBy('id', $filters['status'] === Review::PENDING ? 'asc' : 'desc')
            ->paginate($perPage)->withQueryString();
    }

    public function count(string $status): int
    {
        return Review::query()->where('status', $status)->count();
    }

    public function lowPending(): int
    {
        return Review::query()->where('status', Review::PENDING)->where('rating', '<=', self::LOW_RATING)->count();
    }
}
