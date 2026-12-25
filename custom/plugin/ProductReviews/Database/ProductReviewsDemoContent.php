<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Database;

use Illuminate\Support\Facades\DB;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Plugin\ProductReviews\Infrastructure\PurchaseLedger;
use Plugin\ProductReviews\Infrastructure\ReviewModeration;
use Plugin\ProductReviews\Infrastructure\ReviewPhotos;
use Plugin\ProductReviews\Infrastructure\ReviewWriter;
use Plugin\ProductReviews\Persistence\Purchase;
use Plugin\ProductReviews\Persistence\Review;

/**
 * Đánh giá demo cho các món trong đơn demo đã giao: đủ mức sao, có ảnh, có trả lời, có đánh giá chờ duyệt, bị từ chối và đang ẩn.
 * Món mua gần đây để trống cho khách demo thử viết. Cửa hàng đã có đánh giá thì bỏ qua.
 */
final class ProductReviewsDemoContent implements DemoContent
{
    private const array STAFF = ['id' => null, 'name' => 'Cửa hàng demo'];

    /** Số món mua gần nhất để trống. */
    private const int LEFT_TO_REVIEW = 15;

    /** [sao, tiêu đề, nội dung, size, trả lời của cửa hàng, số ảnh, ẩn danh] — mỗi sản phẩm xoay vòng riêng, để một trang không lặp lời. */
    private const array REVIEWS = [
        [5, 'Đẹp hơn trong ảnh', 'Màu ngoài đời lên rất sang, đường may gọn. Mặc cả ngày vẫn thoải mái.', 'true', 'Cảm ơn bạn đã ủng hộ. Hẹn gặp lại bạn ở đợt hàng mới!', 2, false],
        [5, null, 'Chất vải mềm, không bị nhăn nhiều sau khi giặt. Sẽ mua thêm màu khác.', 'true', null, 0, false],
        [4, 'Ưng, trừ một chút', 'Form đẹp nhưng nên ủi trước khi mặc lần đầu. Giao hàng nhanh.', 'true', null, 0, false],
        [5, 'Được khen suốt', 'Đi làm ai cũng hỏi mua ở đâu. Đóng gói cẩn thận, có túi vải.', 'true', null, 1, false],
        [3, 'Tạm ổn', 'Chất ổn so với giá, nhưng mình phải đổi lên một size mới vừa.', 'small', 'Cảm ơn bạn đã góp ý. Lần tới bạn nhắn số đo, cửa hàng tư vấn size giúp bạn nhé.', 0, false],
        [5, null, 'Lần thứ ba mua ở đây, chất lượng vẫn đều. Tư vấn nhiệt tình.', 'true', null, 0, true],
        [4, null, 'Hơi rộng với mình một chút nhưng mặc vậy lại thoải mái, vẫn thích.', 'large', null, 0, false],
        [5, 'Đáng tiền', 'Vải dày dặn, không lộ. Giặt máy ba lần vẫn giữ dáng.', 'true', null, 1, false],
    ];

    public function __construct(
        private readonly PurchaseLedger $ledger,
        private readonly ReviewWriter $writer,
        private readonly ReviewModeration $moderation,
        private readonly ReviewPhotos $photos,
    ) {}

    public function seed(DemoStore $store): void
    {
        if (Review::query()->exists()) {
            return;
        }
        $this->ledger->backfill(now()->subDays(90));
        $products = $store->productIds();
        $purchases = Purchase::query()->whereIn('product_id', $products)->orderBy('delivered_at')->orderBy('id')->get()
            ->filter(fn (Purchase $purchase): bool => $this->writer->canReview($purchase))->values()->slice(0, -self::LEFT_TO_REVIEW)->all();
        $images = $this->imagesByProduct($store);

        $next = [];
        foreach ($purchases as $purchase) {
            $index = $next[$purchase->product_id] ??= $purchase->product_id;
            $next[$purchase->product_id]++;
            [$rating, $title, $body, $fit, $reply, $photos, $anonymous] = self::REVIEWS[$index % count(self::REVIEWS)];
            $review = $this->write($purchase, ['rating' => $rating, 'title' => $title, 'body' => $body, 'fit' => $fit, 'anonymous' => $anonymous]);
            // Ảnh của sản phẩm trong Thư viện đóng vai ảnh khách gửi.
            $this->addPhotos($review, array_slice($images[$purchase->product_id] ?? [], 0, $photos));
            $this->moderation->publish($review, self::STAFF);
            if ($reply !== null) {
                $this->moderation->reply($review, $reply, self::STAFF);
            }
        }

        $this->queue($this->unreviewed($products));
    }

    /**
     * Hàng đợi của Admin: hai đánh giá chờ duyệt (một đánh giá thấp cần liên hệ khách), một bị từ chối, một đang ẩn.
     *
     * @param  list<Purchase>  $purchases
     */
    private function queue(array $purchases): void
    {
        foreach ([
            [1, 'Giao nhầm màu', 'Mình đặt màu khác mà nhận màu này, nhắn shop chưa thấy trả lời.', null],
            [5, null, 'Vừa nhận hôm qua, mặc thử rất ưng. Vải mát, đường may đẹp.', null],
            [1, null, 'Ai cần mua sỉ giá rẻ thì nhắn mình nhé, có đủ mẫu.', 'reject'],
            [2, null, 'Đánh giá này đã được xử lý xong với khách nên cửa hàng ẩn đi.', 'hide'],
        ] as $index => [$rating, $title, $body, $action]) {
            if (! isset($purchases[$index])) {
                return;
            }
            $review = $this->write($purchases[$index], ['rating' => $rating, 'title' => $title, 'body' => $body], public: $action === 'hide');
            if ($action === 'reject') {
                $this->moderation->reject($review, 'Quảng cáo, không phải nhận xét về sản phẩm.', self::STAFF);
            }
            if ($action === 'hide') {
                $this->moderation->publish($review, self::STAFF);
                $this->moderation->hide($review, self::STAFF);
            }
        }
    }

    /**
     * Gửi đánh giá qua đúng luồng của khách, rồi lùi ngày về sau khi giao hai ngày.
     *
     * @param  array{rating: int, title: string|null, body: string, fit?: string|null, anonymous?: bool}  $input
     */
    private function write(Purchase $purchase, array $input, bool $public = true): Review
    {
        $review = $this->writer->submit($purchase, $input, []);
        $at = $purchase->delivered_at->copy()->addDays(2)->min(now());
        $review->forceFill(['created_at' => $at, 'published_at' => $public ? $at : null])->save();

        return $review;
    }

    /**
     * @param  list<int>  $mediaIds
     */
    private function addPhotos(Review $review, array $mediaIds): void
    {
        if ($mediaIds !== []) {
            DB::transaction(fn (): array => $this->photos->attach($review, $mediaIds));
        }
    }

    /**
     * @param  list<int>  $products
     * @return list<Purchase>
     */
    private function unreviewed(array $products): array
    {
        return array_values(Purchase::query()->whereIn('product_id', $products)->whereDoesntHave('review')->orderBy('delivered_at')->orderBy('id')->limit(4)->get()
            ->filter(fn (Purchase $purchase): bool => $this->writer->canReview($purchase))->all());
    }

    /**
     * @return array<int, list<int>> id sản phẩm => id ảnh
     */
    private function imagesByProduct(DemoStore $store): array
    {
        $images = $store->productImages();
        $result = [];
        foreach ($store->activeProductIds(array_map(strval(...), array_keys($images))) as $code => $id) {
            $result[$id] = $images[$code];
        }

        return $result;
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [];
    }
}
