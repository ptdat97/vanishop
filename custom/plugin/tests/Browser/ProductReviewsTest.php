<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Plugin\ProductReviews\Infrastructure\ProductSummaries;
use Plugin\ProductReviews\Persistence\Purchase;
use Plugin\ProductReviews\Persistence\Review;
use Plugin\ProductReviews\ProductReviewsServiceProvider;

require_once __DIR__.'/../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    ['s' => $this->s] = C::store();
    T::seed(function (): void {
        app(PluginManager::class)->install(ProductReviewsServiceProvider::ID);
        app(PluginManager::class)->enable(ProductReviewsServiceProvider::ID);
        app()->register(ProductReviewsServiceProvider::class);
    });
    $this->purchase = fn (int $line): Purchase => Purchase::query()->create([
        'order_id' => $line, 'order_number' => "T{$line}", 'order_line_id' => $line, 'variant_id' => $this->s->id, 'product_id' => $this->s->product_id,
        'product_name' => 'Đầm lụa', 'variant_label' => 'S', 'invite_token' => "token-{$line}", 'delivered_at' => now()->subDays(5),
    ]);
});

// Ảnh kiểm ở test HTTP của plugin: máy chủ của Pest không tách tên trường `photos[]` thành mảng.
it('mở link mời, chấm sao và gửi; nhân viên duyệt và trả lời ở Admin', function () {
    ($this->purchase)(1);

    visit('/danh-gia-don-hang?token=token-1')->on()->mobile()
        ->fill('body', 'Vải mềm, mặc rất mát.')
        ->click('Gửi đánh giá')
        ->assertSeeIn('[data-review-error]', 'Chọn số sao.')
        ->click('[data-review-stars] label:nth-child(4)')
        ->click('Gửi đánh giá')
        ->assertSeeIn('[data-review-done]', 'Đánh giá đang chờ duyệt.')
        ->assertMissing('[data-vani-review-form]')
        ->assertNoJavaScriptErrors();
    $review = Review::query()->sole();
    expect($review)->rating->toBe(4)->status->toBe('pending');

    $this->actingAs(T::staff(['admin.access', 'reviews.view', 'reviews.moderate']), 'staff');
    visit('/admin/plugins/vani-product-reviews')
        ->assertSee('Vải mềm, mặc rất mát.')
        ->click('Đầm lụa')
        ->assertSee('Chờ duyệt')
        ->fill('main >> textarea', 'Cảm ơn bạn.')
        ->click('Lưu trả lời')
        ->assertSee('Lịch sử')
        ->click('main button >> text="Đăng"')
        ->assertMissing('main button >> text="Đăng"')
        ->assertNoJavaScriptErrors();
    expect($review->refresh())->status->toBe('published')->reply->toBe('Cảm ơn bạn.');
});

it('trang sản phẩm: xem thêm và lọc đánh giá không tải lại trang', function () {
    foreach ([5, 5, 5, 5, 5, 5, 5, 2] as $index => $rating) {
        $purchase = ($this->purchase)($index + 1);
        app(ProductSummaries::class)->change($purchase->product_id, fn () => Review::query()->create([
            'purchase_id' => $purchase->id, 'product_id' => $purchase->product_id, 'variant_id' => $purchase->variant_id, 'display_name' => 'Lan N.',
            'rating' => $rating, 'body' => "Nhận xét số {$index}, vải mềm.", 'locale' => 'vi', 'status' => 'published', 'published_at' => now()->subMinutes($index),
        ]));
    }

    visit('/san-pham/'.$this->s->product->slug)->on()->mobile()
        ->assertSee('Đánh giá (8)')
        ->assertCount('[data-reviews-list] > li', 3)
        ->click('Xem thêm đánh giá')
        ->assertCount('[data-reviews-list] > li', 6)
        ->click('Xem thêm đánh giá')
        ->assertSee('Nhận xét số 7')
        ->assertCount('[data-reviews-list] > li', 8)
        ->assertMissing('[data-reviews-more]')
        ->select('[data-reviews-filter] [name="rating"]', '2')
        ->assertDontSee('Nhận xét số 0')
        ->assertCount('[data-reviews-list] > li', 1)
        ->select('[data-reviews-filter] [name="rating"]', '3')
        ->assertSee('Không có đánh giá phù hợp.')
        ->assertNoJavaScriptErrors();
});
