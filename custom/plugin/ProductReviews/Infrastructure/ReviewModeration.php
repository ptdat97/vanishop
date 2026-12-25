<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Closure;
use Plugin\ProductReviews\Persistence\Review;
use Plugin\ProductReviews\Persistence\ReviewEvent;

/**
 * Thao tác của nhân viên (đặc tả §5). Mỗi hàm trả false khi trạng thái hiện tại không cho phép (người khác vừa xử lý).
 *
 * @phpstan-type StaffRef array{id: int|null, name: string|null}
 */
final class ReviewModeration
{
    public function __construct(private readonly ProductSummaries $summaries, private readonly ReviewPhotos $photos) {}

    /**
     * Duyệt, hoặc hiện lại đánh giá đã ẩn / đã từ chối.
     *
     * @param  StaffRef  $staff
     */
    public function publish(Review $review, array $staff): bool
    {
        return $this->change($review, $staff, 'published', fn (Review $current): bool => $current->status !== Review::PUBLISHED && $current->fill([
            'status' => Review::PUBLISHED, 'reject_reason' => null, 'published_at' => $current->published_at ?? now(),
        ])->save());
    }

    /**
     * @param  list<int>  $ids
     * @param  StaffRef  $staff
     * @return array{published: int, already: list<Review>, missing: list<int>} số vừa duyệt, đánh giá đang đăng sẵn, id không còn
     */
    public function publishMany(array $ids, array $staff): array
    {
        $reviews = Review::query()->with('purchase')->whereKey($ids)->get();
        $already = [];
        foreach ($reviews as $review) {
            if (! $this->publish($review, $staff)) {
                $already[] = $review;
            }
        }

        return ['published' => $reviews->count() - count($already), 'already' => $already, 'missing' => array_values(array_diff($ids, $reviews->modelKeys()))];
    }

    /**
     * Từ chối: ảnh khách gửi bị xoá.
     *
     * @param  StaffRef  $staff
     */
    public function reject(Review $review, ?string $reason, array $staff): bool
    {
        $dropped = [];
        $done = $this->change($review, $staff, 'rejected', function (Review $current) use ($reason, &$dropped): bool {
            if ($current->status !== Review::PENDING) {
                return false;
            }
            $dropped = $this->photos->attach($current, []);

            return $current->fill(['status' => Review::REJECTED, 'reject_reason' => $reason])->save();
        }, $reason);
        $this->photos->discard($dropped);

        return $done;
    }

    /**
     * @param  StaffRef  $staff
     */
    public function hide(Review $review, array $staff): bool
    {
        return $this->change($review, $staff, 'hidden', fn (Review $current): bool => $current->status === Review::PUBLISHED && $current->fill(['status' => Review::HIDDEN])->save());
    }

    /**
     * Trả lời công khai; để trống = gỡ trả lời.
     *
     * @param  StaffRef  $staff
     */
    public function reply(Review $review, ?string $reply, array $staff): bool
    {
        return $this->change($review, $staff, $reply === null ? 'reply_removed' : 'replied', fn (Review $current): bool => $current->reply !== $reply && $current->fill([
            'reply' => $reply, 'replied_at' => $reply === null ? null : now(), 'replied_by' => $reply === null ? null : $staff['id'],
        ])->save());
    }

    /**
     * @param  StaffRef  $staff
     */
    public function removePhoto(Review $review, int $mediaId, array $staff): bool
    {
        $dropped = [];
        $done = $this->change($review, $staff, 'photo_removed', function (Review $current) use ($mediaId, &$dropped): bool {
            $dropped = $this->photos->attach($current, array_values(array_diff($this->photos->idsOf($current), [$mediaId])));

            return $dropped !== [];
        });
        $this->photos->discard($dropped);

        return $done;
    }

    /**
     * Khách ẩn danh hoá (D4): giữ sao và nội dung, bỏ tên, liên kết khách và ảnh.
     */
    public function anonymize(int $customerId): void
    {
        foreach (Review::query()->where('customer_id', $customerId)->lazyById() as $review) {
            $dropped = $this->summaries->change($review->product_id, function () use ($review): array {
                $review->update(['customer_id' => null, 'display_name' => null, 'anonymous' => false]);

                return $this->photos->attach($review, []);
            });
            $this->photos->discard($dropped);
        }
    }

    /**
     * @param  StaffRef  $staff
     * @param  Closure(Review): bool  $apply
     */
    private function change(Review $review, array $staff, string $action, Closure $apply, ?string $note = null): bool
    {
        return $this->summaries->change($review->product_id, function () use ($review, $staff, $action, $apply, $note): bool {
            $current = Review::query()->lockForUpdate()->findOrFail($review->id);
            if (! $apply($current)) {
                return false;
            }
            ReviewEvent::query()->create(['review_id' => $current->id, 'staff_id' => $staff['id'], 'staff_name' => $staff['name'], 'action' => $action, 'note' => $note]);

            return true;
        });
    }
}
