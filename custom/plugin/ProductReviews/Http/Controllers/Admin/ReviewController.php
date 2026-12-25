<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Shared\Http\BulkResult;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Support\StoreClock;
use Plugin\ProductReviews\Infrastructure\ReviewModeration;
use Plugin\ProductReviews\Infrastructure\ReviewQueue;
use Plugin\ProductReviews\Infrastructure\ReviewReader;
use Plugin\ProductReviews\Persistence\Review;
use Plugin\ProductReviews\Persistence\ReviewEvent;

/**
 * Admin → Catalog → Đánh giá (đặc tả §5). Khách hiện bằng tên công khai; liên hệ xem ở trang đơn theo quyền của đơn.
 */
final class ReviewController
{
    public function __construct(private readonly ReviewQueue $queue, private readonly ReviewModeration $moderation) {}

    public function index(Request $request): Response
    {
        Gate::authorize('reviews.view');
        $filters = ReviewQueue::filters($request->query());
        $page = $this->queue->paginate($filters, ListPage::perPage($request));

        return Inertia::render('ProductReviews::Index', [
            'filters' => $filters,
            'tabs' => array_map(fn (string $status): array => ['key' => $status, 'label' => __('vani-product-reviews::texts.status.'.$status), 'needsAction' => $status === Review::PENDING, 'count' => $this->queue->count($status)], Review::STATUSES),
            'pagination' => ListPage::props($page),
            'rows' => array_map(fn (Review $review): array => [
                'id' => $review->id,
                'product' => $review->purchase->product_name,
                'variant' => $review->purchase->variant_label,
                'rating' => $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'author' => ReviewReader::author($review),
                'photos' => $review->photos->count(),
                'replied' => $review->reply !== null,
                'created_at' => StoreClock::format($review->created_at),
                'url' => route('admin.plugins.vani-product-reviews.show', $review->id),
            ], array_values($page->items())),
            'approveUrl' => Gate::allows('reviews.moderate') && $filters['status'] !== Review::PUBLISHED ? route('admin.plugins.vani-product-reviews.approve') : null,
        ]);
    }

    public function show(Review $review, ReviewReader $reader): Response
    {
        Gate::authorize('reviews.view');
        $review->load(['purchase', 'photos', 'events']);
        $manage = Gate::allows('reviews.moderate');
        $url = fn (string $action): ?string => $manage ? route('admin.plugins.vani-product-reviews.'.$action, $review->id) : null;

        return Inertia::render('ProductReviews::Show', [
            'review' => [
                'id' => $review->id,
                'product' => $review->purchase->product_name,
                'variant' => $review->purchase->variant_label,
                'order_number' => $review->purchase->order_number,
                'order_url' => Gate::allows('orders.view') ? route('admin.orders.orders.show', ['order' => $review->purchase->order_id]) : null,
                'author' => ReviewReader::author($review),
                'rating' => $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'fit' => $review->fit === null ? null : __('vani-product-reviews::storefront.fit.'.$review->fit),
                'status' => $review->status,
                'status_label' => __('vani-product-reviews::texts.status.'.$review->status),
                'reject_reason' => $review->reject_reason,
                'reply' => $review->reply,
                'photos' => array_map(fn (array $photo): array => [
                    'url' => $photo['url'], 'thumb_url' => $photo['thumb_url'],
                    'remove_url' => $manage ? route('admin.plugins.vani-product-reviews.photo', [$review->id, $photo['id']]) : null,
                ], $reader->present([$review])[0]['photos']),
                'created_at' => StoreClock::format($review->created_at),
                'edited_at' => StoreClock::format($review->edited_at),
            ],
            'history' => array_values($review->events->sortByDesc('id')->map(fn (ReviewEvent $event): array => [
                'id' => $event->id,
                'action' => __('vani-product-reviews::texts.history.'.$event->action),
                'by' => $event->staff_name ?? ($event->staff_id === null ? __('vani-product-reviews::storefront.customer') : '#'.$event->staff_id),
                'note' => $event->note,
                'at' => StoreClock::format($event->created_at),
            ])->all()),
            'urls' => ['index' => route('admin.plugins.vani-product-reviews.index'), 'publish' => $url('publish'), 'reject' => $url('reject'), 'hide' => $url('hide'), 'reply' => $url('reply')],
        ]);
    }

    /** Duyệt hàng loạt các đánh giá đã chọn; đánh giá không duyệt được báo từng mục kèm lý do. */
    public function approve(Request $request): RedirectResponse
    {
        Gate::authorize('reviews.moderate');
        $ids = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']])['ids'];
        $done = $this->moderation->publishMany(array_values(array_unique(array_map('intval', $ids))), self::staff($request));
        $result = new BulkResult;
        foreach ($done['already'] as $review) {
            $result->skip("#{$review->id} · {$review->purchase->product_name}", __('vani-product-reviews::texts.approve_skip_published'), route('admin.plugins.vani-product-reviews.show', $review));
        }
        foreach ($done['missing'] as $id) {
            $result->skip("#{$id}", __('vani-product-reviews::texts.approve_skip_missing'));
        }

        return $result->flash(back(), __('vani-product-reviews::texts.approved', ['count' => $done['published']]));
    }

    public function publish(Request $request, Review $review): RedirectResponse
    {
        Gate::authorize('reviews.moderate');

        return self::done($this->moderation->publish($review, self::staff($request)));
    }

    public function reject(Request $request, Review $review): RedirectResponse
    {
        Gate::authorize('reviews.moderate');
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;

        return self::done($this->moderation->reject($review, $reason, self::staff($request)));
    }

    public function hide(Request $request, Review $review): RedirectResponse
    {
        Gate::authorize('reviews.moderate');

        return self::done($this->moderation->hide($review, self::staff($request)));
    }

    public function reply(Request $request, Review $review): RedirectResponse
    {
        Gate::authorize('reviews.moderate');
        $reply = $request->validate(['reply' => ['nullable', 'string', 'max:2000']])['reply'] ?? null;
        $this->moderation->reply($review, $reply, self::staff($request));

        return back()->with('success', __('vani-product-reviews::texts.saved'));
    }

    public function removePhoto(Request $request, Review $review, int $photo): RedirectResponse
    {
        Gate::authorize('reviews.moderate');

        return self::done($this->moderation->removePhoto($review, $photo, self::staff($request)));
    }

    private static function done(bool $changed): RedirectResponse
    {
        return $changed
            ? back()->with('success', __('vani-product-reviews::texts.saved'))
            : back()->with('error', __('vani-product-reviews::texts.already_handled'));
    }

    /**
     * @return array{id: int|null, name: string|null}
     */
    private static function staff(Request $request): array
    {
        $staff = $request->user('staff');

        return ['id' => $staff === null ? null : (int) $staff->getAuthIdentifier(), 'name' => $staff === null ? null : mb_substr((string) data_get($staff, 'name'), 0, 120)];
    }
}
