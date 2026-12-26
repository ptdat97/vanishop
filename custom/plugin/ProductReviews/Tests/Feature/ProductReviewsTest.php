<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Customer\Testing\PersonalDataProviderContract;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Extension\Testing\StorefrontApiContract as Api;
use Modules\Ordering\Events\OrderDelivered;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\ProductReviews\Console\BackfillCommand;
use Plugin\ProductReviews\Console\InviteCommand;
use Plugin\ProductReviews\Database\ProductReviewsDemoContent;
use Plugin\ProductReviews\Infrastructure\CardRatingEnricher;
use Plugin\ProductReviews\Infrastructure\DisplayName;
use Plugin\ProductReviews\Infrastructure\ProductRatingEnricher;
use Plugin\ProductReviews\Infrastructure\ProductSummaries;
use Plugin\ProductReviews\Infrastructure\ReviewInvitations;
use Plugin\ProductReviews\Infrastructure\ReviewsPersonalData;
use Plugin\ProductReviews\Persistence\Purchase;
use Plugin\ProductReviews\Persistence\Review;
use Plugin\ProductReviews\Persistence\Summary;
use Plugin\ProductReviews\ProductReviewsServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| vani.product-reviews — docs/05-plugin/specs/product-reviews.md §9.
*/

const SAME_ORIGIN = ['Sec-Fetch-Site' => 'same-origin'];

beforeEach(function () {
    H::fakeOtp();
    Storage::fake('public');
    ['s' => $this->s, 'm' => $this->m] = C::store();
    $this->product = $this->s->product;
    $this->assets = storage_path('framework/testing/product-reviews-assets-'.uniqid());
    config(['vanishop.media.cache.path' => $this->assets.'/cache']);
    app()->instance(PluginAssets::class, new PluginAssets($this->assets, 'https://shop.test/plugins'));
    T::seed(function (): void {
        app(PluginManager::class)->install(ProductReviewsServiceProvider::ID);
        app(PluginManager::class)->enable(ProductReviewsServiceProvider::ID);
        app()->register(ProductReviewsServiceProvider::class);
    });
    foreach ([BackfillCommand::class, InviteCommand::class] as $command) {
        app(Kernel::class)->registerCommand(app($command));
    }
    $this->api = '/api/storefront/v1/x/vani-product-reviews';
    $this->plugin = dirname(__DIR__, 2);
    $this->set = fn (string $key, mixed $value) => T::seed(fn () => app(Settings::class)->set(ProductReviewsServiceProvider::ID, $key, $value));
    /** Đơn COD của khách vãng lai, chuyển sang đã giao. */
    $this->order = function (string $key = 'review-order-0001', array $contact = [], bool $event = true): Order {
        $number = H::guestOrder($this, $this->s->id, $key, $contact);
        $order = Order::query()->withoutGlobalScopes()->where('number', $number)->sole();
        $order->forceFill(['fulfillment_status' => 'delivered'])->save();
        if ($event) {
            event(new OrderDelivered($order->id, $order->public_id, $order->number, 'test'));
        }

        return $order;
    };
    /** Món đã nhận, tạo thẳng trong sổ. */
    $this->purchase = function (array $attributes = []): Purchase {
        static $line = 9000;

        return Purchase::query()->create([
            'order_id' => ++$line, 'order_number' => "T{$line}", 'order_line_id' => $line, 'variant_id' => $this->s->id, 'product_id' => $this->product->id,
            'product_name' => 'Đầm lụa', 'variant_label' => 'S', 'invite_token' => "token-{$line}", 'delivered_at' => now()->subDays(5), ...$attributes,
        ]);
    };
    $this->review = function (array $attributes = [], array $purchase = []): Review {
        $bought = ($this->purchase)($purchase);

        return app(ProductSummaries::class)->change($bought->product_id, fn (): Review => Review::query()->create([
            'purchase_id' => $bought->id, 'product_id' => $bought->product_id, 'variant_id' => $bought->variant_id, 'customer_id' => $bought->customer_id,
            'display_name' => 'Lan N.', 'rating' => 5, 'body' => 'Vải mềm, mặc rất mát.', 'locale' => 'vi', 'status' => 'published', 'published_at' => now(), ...$attributes,
        ]));
    };
    $this->input = fn (Purchase $purchase, array $data = []): array => ['purchase_id' => $purchase->id, 'token' => $purchase->invite_token, 'rating' => 4, 'body' => 'Vải mềm, mặc rất mát.', ...$data];
    $this->staff = fn (array $permissions = ['reviews.view', 'reviews.moderate']) => $this->actingAs(T::staff(['admin.access', ...$permissions]), 'staff');
    $this->sent = fn (): int => DB::table('notification_logs')->where('type', ReviewInvitations::TYPE)->count();
});

afterEach(fn () => File::deleteDirectory($this->assets));

it('đơn giao xong thì vào sổ; nạp lại không tạo trùng; đơn chưa giao không vào', function () {
    $order = ($this->order)();
    ($this->order)('review-order-0002', event: false);
    H::guestOrder($this, $this->s->id, 'review-order-0003');
    expect(Purchase::query()->sole())->order_id->toBe($order->id)->product_id->toBe($this->product->id)->customer_id->not->toBeNull()->variant_label->toContain('S');

    $this->artisan('vani:product-reviews:backfill')->assertSuccessful();
    $this->artisan('vani:product-reviews:backfill')->assertSuccessful();
    expect(Purchase::query()->count())->toBe(2)->and(Purchase::query()->distinct()->count('invite_token'))->toBe(2);
});

it('khách vãng lai viết đánh giá bằng token: chờ duyệt, tên viết tắt, chưa hiện công khai', function () {
    Api::assertRoutesDocumented($this->plugin);
    ($this->order)();
    $purchase = Purchase::query()->sole();
    Api::assertResponse($this->getJson("{$this->api}/invitations/{$purchase->invite_token}"), $this->plugin, '/invitations/{token}', 'GET')
        ->assertOk()->assertJsonPath('data.0.can_review', true)->assertJsonPath('data.0.product.id', $this->product->id)->assertJsonPath('data.0.review', null);

    Api::assertResponse($this->postJson("{$this->api}/reviews", ($this->input)($purchase, ['title' => 'Đẹp', 'fit' => 'true'])), $this->plugin, '/reviews', 'POST')
        ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.author', 'Lan N.')->assertJsonPath('data.can_edit', true);
    Api::assertResponse($this->postJson("{$this->api}/reviews", ($this->input)($purchase)), $this->plugin, '/reviews', 'POST')->assertUnprocessable()->assertJsonPath('error.code', 'already_reviewed');
    Api::assertResponse($this->getJson("{$this->api}/products/{$this->product->id}/reviews"), $this->plugin, '/products/{product}/reviews', 'GET')->assertOk()->assertJsonPath('meta.total', 0);
    $this->get("/danh-gia-don-hang?token={$purchase->invite_token}")->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertSee('Đang chờ duyệt');
    $this->get('/danh-gia-don-hang?token=sai')->assertNotFound();
});

it('từ chối: token sai, món của người khác, quá hạn, dữ liệu sai', function () {
    $purchase = ($this->purchase)();
    $post = fn (array $data) => Api::assertResponse($this->postJson("{$this->api}/reviews", $data), $this->plugin, '/reviews', 'POST');
    $post(($this->input)($purchase, ['token' => 'sai']))->assertNotFound();
    $post(($this->input)($purchase, ['token' => null]))->assertNotFound();
    $post(($this->input)($purchase, ['rating' => 6]))->assertUnprocessable()->assertJsonPath('error.code', 'validation.failed');
    $post(($this->input)($purchase, ['body' => 'Ngắn']))->assertUnprocessable();
    $post(($this->input)(($this->purchase)(['delivered_at' => now()->subDays(91)])))->assertUnprocessable()->assertJsonPath('error.code', 'review_window_closed');
    Api::assertResponse($this->getJson("{$this->api}/invitations/sai"), $this->plugin, '/invitations/{token}', 'GET')->assertNotFound();
    // Dòng hết token (khách đã ẩn danh) không mở được bằng token rỗng.
    $post(($this->input)(($this->purchase)(['invite_token' => null]), ['token' => '']))->assertNotFound();
    expect(Review::query()->count())->toBe(0);
});

it('khách đăng nhập: thấy món chờ đánh giá, viết không cần token, xem lại trong tài khoản; không đụng được món của người khác', function () {
    $customer = H::webLogin($this);
    $mine = ($this->purchase)(['customer_id' => $customer->id]);
    $other = ($this->purchase)(['customer_id' => $customer->id + 1000]);
    Api::assertResponse($this->getJson("{$this->api}/pending", SAME_ORIGIN), $this->plugin, '/pending', 'GET')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.purchase_id', $mine->id);
    $this->get('/tai-khoan/danh-gia')->assertOk()->assertSee('Chờ đánh giá')->assertSee('name="purchase_id" value="'.$mine->id.'"', false);

    $this->postJson("{$this->api}/reviews", ($this->input)($other, ['token' => null]), SAME_ORIGIN)->assertNotFound();
    $this->postJson("{$this->api}/reviews", ($this->input)($mine, ['token' => null, 'anonymous' => true]), SAME_ORIGIN)->assertCreated()->assertJsonPath('data.author', 'Ẩn danh');
    Api::assertResponse($this->getJson("{$this->api}/mine", SAME_ORIGIN), $this->plugin, '/mine', 'GET')->assertOk()->assertJsonPath('data.0.review.status', 'pending');
    $this->getJson("{$this->api}/pending", SAME_ORIGIN)->assertJsonCount(0, 'data');
});

it('danh sách riêng cần đăng nhập', function () {
    $this->getJson("{$this->api}/pending")->assertUnauthorized();
    $this->getJson("{$this->api}/mine")->assertUnauthorized();
    $this->get('/tai-khoan/danh-gia')->assertRedirect();
});

it('ảnh: lưu qua Core, quá số lượng hoặc sai loại bị từ chối, sửa thì thêm và bỏ được', function () {
    ($this->set)('max_photos', 2);
    $purchase = ($this->purchase)();
    $image = fn (string $name, int $size): UploadedFile => UploadedFile::fake()->image($name, $size, $size);
    $send = fn (string $url, array $data) => $this->post($url, $data, ['Accept' => 'application/json']);
    $send("{$this->api}/reviews", ($this->input)($purchase, ['photos' => [$image('a.jpg', 20), $image('b.jpg', 21), $image('c.jpg', 22)]]))->assertUnprocessable();
    $send("{$this->api}/reviews", ($this->input)($purchase, ['photos' => [UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')]]))->assertUnprocessable();
    expect(Media::query()->count())->toBe(0);

    $created = $send("{$this->api}/reviews", ($this->input)($purchase, ['photos' => [$image('a.jpg', 20), $image('b.jpg', 21)]]))->assertCreated()->assertJsonCount(2, 'data.photos');
    $url = "{$this->api}/reviews/{$created->json('data.id')}";
    $patch = ['_method' => 'PATCH', 'token' => $purchase->invite_token];
    $send($url, [...$patch, 'photos' => [$image('d.jpg', 23)]])->assertUnprocessable();
    $edited = Api::assertResponse($send($url, [...$patch, 'photos' => [$image('d.jpg', 23)], 'remove_photos' => [$created->json('data.photos.0.id')]]), $this->plugin, '/reviews/{review}', 'PATCH')->assertOk();

    expect(array_column($edited->json('data.photos'), 'id'))->toHaveCount(2)->not->toContain($created->json('data.photos.0.id'))
        ->and($edited->json('data.body'))->toBe('Vải mềm, mặc rất mát.')
        ->and(Media::query()->count())->toBe(2);
});

it('đăng ngay: hiện liền, trừ khi có từ phải duyệt', function () {
    ($this->set)('moderation', 'auto');
    ($this->set)('blocked_words', "hàng giả\n\nxấu xí");
    $this->postJson("{$this->api}/reviews", ($this->input)(($this->purchase)()))->assertJsonPath('data.status', 'published');
    $this->postJson("{$this->api}/reviews", ($this->input)(($this->purchase)(), ['body' => 'Tôi nghĩ đây là HÀNG GIẢ.']))->assertJsonPath('data.status', 'pending');
    expect(Summary::query()->sole())->count->toBe(1)->rating_sum->toBe(4);
});

it('sửa đánh giá: đã đăng thì về chờ duyệt; bị ẩn thì phải duyệt lại dù đang đăng ngay; quá hạn bị từ chối', function () {
    $review = ($this->review)();
    $patch = fn (Review $target) => Api::assertResponse($this->patchJson("{$this->api}/reviews/{$target->id}", ['token' => $target->purchase->invite_token, 'rating' => 2]), $this->plugin, '/reviews/{review}', 'PATCH');
    $patch($review)->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.rating', 2);
    expect(Summary::query()->sole()->count)->toBe(0);

    ($this->set)('moderation', 'auto');
    $patch(($this->review)(['status' => 'hidden']))->assertJsonPath('data.status', 'pending');
    $old = ($this->review)();
    $this->travel(31)->days();
    $patch($old)->assertUnprocessable()->assertJsonPath('error.code', 'edit_window_closed');
    $this->patchJson("{$this->api}/reviews/{$old->id}", ['token' => 'sai', 'rating' => 1])->assertNotFound();
});

it('duyệt thì hiện ở API, trang và thẻ sản phẩm, JSON-LD và xoá cache sản phẩm; ẩn thì mất hết', function () {
    $tags = [];
    app()->instance(PageCacheInvalidator::class, new class($tags) implements PageCacheInvalidator
    {
        public function __construct(private array &$tags) {}

        public function invalidate(string ...$tags): void
        {
            array_push($this->tags, ...$tags);
        }

        public function invalidateNow(string ...$tags): void {}

        public function flush(): void {}
    });
    $review = ($this->review)(['status' => 'pending', 'rating' => 4, 'fit' => 'true', 'body' => 'Đẹp <script>alert(1)</script> lắm', 'published_at' => null]);
    ($this->staff)();
    $admin = '/admin/plugins/vani-product-reviews';
    $this->post("{$admin}/{$review->id}/publish")->assertRedirect()->assertSessionHas('success');
    $this->post("{$admin}/{$review->id}/reply", ['reply' => 'Cảm ơn bạn.'])->assertSessionHas('success');
    expect($tags)->toContain("product:{$this->product->id}");

    $detail = fn () => $this->getJson("/api/storefront/v1/products/{$this->product->slug}")->assertOk();
    $extension = $detail()->json('data.extensions')[ProductReviewsServiceProvider::ID];
    expect($extension)->toMatchArray(['count' => 1, 'fit' => ['small' => 0, 'true' => 1, 'large' => 0]])->and((float) $extension['average'])->toBe(4.0)
        ->and(json_decode($detail()->json('data.seo.json_ld.0'), true))->toHaveKeys(['aggregateRating', 'review.0.reviewBody']);
    $this->getJson("{$this->api}/products/{$this->product->id}/reviews")->assertJsonPath('data.0.reply.body', 'Cảm ơn bạn.');
    $this->get("/san-pham/{$this->product->slug}")->assertOk()->assertSee('4,0')->assertSee('id="vani-reviews"', false)
        ->assertSee('100% khách thấy vừa size.')->assertSee('Đẹp &lt;script&gt;', false)->assertDontSee('Đẹp <script>', false);
    $this->get('/thuong-hieu/lumiere')->assertOk()->assertSee('data-vani-rating', false);

    $this->post("{$admin}/{$review->id}/hide")->assertSessionHas('success');
    $this->post("{$admin}/{$review->id}/hide")->assertSessionHas('error');
    $this->getJson("{$this->api}/products/{$this->product->id}/reviews")->assertJsonPath('meta.total', 0);
    expect($detail()->json('data.extensions'))->not->toHaveKey(ProductReviewsServiceProvider::ID)
        ->and($detail()->json('data.seo.json_ld.0'))->not->toContain('aggregateRating')
        ->and($review->events()->pluck('action')->all())->toBe(['published', 'replied', 'hidden']);
});

it('API công khai: lọc theo sao, có ảnh, sắp xếp, phân trang', function () {
    foreach ([5, 3, 1, 5, 4, 2, 5] as $rating) {
        ($this->review)(['rating' => $rating]);
    }
    $ratings = fn (string $query): array => array_column($this->getJson("{$this->api}/products/{$this->product->id}/reviews?{$query}")->assertOk()->json('data'), 'rating');

    expect($ratings('sort=highest'))->toBe([5, 5, 5])->and($ratings('sort=highest&page=2'))->toBe([4, 3, 2])->and($ratings('sort=highest&page=3'))->toBe([1])
        ->and($ratings('sort=lowest'))->toBe([1, 2, 3])->and($ratings('sort=lowest&page=2'))->toBe([4, 5, 5])->and($ratings('rating=5'))->toHaveCount(3)->and($ratings('with_photos=1'))->toBe([]);
    Api::assertResponse($this->getJson("{$this->api}/products/{$this->product->id}/reviews?rating=9"), $this->plugin, '/products/{product}/reviews', 'GET')->assertUnprocessable();
});

it('từ chối xoá ảnh khách gửi và giữ lý do nội bộ, khách không thấy lý do', function () {
    $purchase = ($this->purchase)();
    $id = $this->post("{$this->api}/reviews", ($this->input)($purchase, ['photos' => [UploadedFile::fake()->image('a.jpg', 20, 20)]]), ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    ($this->staff)();
    $this->post("/admin/plugins/vani-product-reviews/{$id}/reject", ['reason' => 'Ảnh không liên quan'])->assertSessionHas('success');

    expect(Review::query()->findOrFail($id))->status->toBe('rejected')->reject_reason->toBe('Ảnh không liên quan')->and(Media::query()->count())->toBe(0);
    $this->getJson("{$this->api}/invitations/{$purchase->invite_token}")->assertJsonPath('data.0.review.status', 'rejected')->assertDontSee('không liên quan');
});

it('Admin: hàng đợi chờ duyệt, lọc, duyệt hàng loạt, xoá một ảnh, phân quyền', function () {
    [$low, $high] = [($this->review)(['status' => 'pending', 'rating' => 1]), ($this->review)(['status' => 'pending'])];
    $admin = '/admin/plugins/vani-product-reviews';
    ($this->staff)([]);
    $this->get($admin)->assertForbidden();
    ($this->staff)(['reviews.view']);
    $this->get("{$admin}?rating=low")->assertInertia(fn (Assert $page) => $page->component('ProductReviews::Index')->where('rows.0.id', $low->id)->has('rows', 1)->where('tabs.0.count', 2)->where('approveUrl', null));
    $this->get("{$admin}/{$low->id}")->assertInertia(fn (Assert $page) => $page->component('ProductReviews::Show')->where('review.rating', 1)->where('urls.publish', null)->where('review.order_url', null));
    foreach (['approve', "{$low->id}/publish", "{$low->id}/reject", "{$low->id}/hide", "{$low->id}/reply"] as $action) {
        $this->post("{$admin}/{$action}")->assertForbidden();
    }

    ($this->staff)();
    $this->post("{$admin}/approve", ['ids' => [$low->id, $high->id]])->assertSessionHas('success')->assertSessionMissing('bulk_result');
    expect(Summary::query()->sole())->count->toBe(2)->rating_sum->toBe(6)->average()->toBe(3.0);

    // Người khác vừa duyệt, hoặc đánh giá không còn: báo từng mục kèm lý do.
    $new = ($this->review)(['status' => 'pending']);
    $this->post("{$admin}/approve", ['ids' => [$low->id, $new->id, 999_999]])->assertSessionHas('success', 'Đã duyệt 1 đánh giá.')->assertSessionHas('bulk_result.skipped', [
        ['label' => "#{$low->id} · {$low->purchase->product_name}", 'reason' => 'Đánh giá đang đăng rồi, có thể người khác vừa duyệt.', 'url' => route('admin.plugins.vani-product-reviews.show', $low)],
        ['label' => '#999999', 'reason' => 'Không còn đánh giá này.', 'url' => null],
    ]);
    expect($new->refresh()->status)->toBe('published');
});

it('mời đánh giá: đúng hạn, mỗi đơn một tin, đơn đã đánh giá hoặc giao quá lâu thì không mời', function () {
    ($this->order)();
    $this->artisan('vani:product-reviews:invite')->assertSuccessful();
    expect(($this->sent)())->toBe(0);

    ($this->review)([], ['delivered_at' => now()]);
    ($this->purchase)(['delivered_at' => now()->subDays(40)]);
    $this->travel(3)->days();
    $this->travel(1)->minutes();
    $this->artisan('vani:product-reviews:invite')->assertSuccessful();
    $this->artisan('vani:product-reviews:invite')->assertSuccessful();
    expect(($this->sent)())->toBe(1)
        ->and(H::mailedLink('lan@example.com'))->toContain('/danh-gia-don-hang?token='.Purchase::query()->orderBy('id')->firstOrFail()->invite_token);
});

it('tắt việc mời bằng 0 ngày', function () {
    ($this->order)();
    ($this->set)('invite_after_days', 0);
    $this->travel(4)->days();
    $this->artisan('vani:product-reviews:invite')->assertSuccessful();
    expect(($this->sent)())->toBe(0);
});

it('gộp khách chuyển món và đánh giá; ẩn danh khách bỏ tên, ảnh, link mời nhưng giữ sao và nội dung', function () {
    $review = ($this->review)([], ['customer_id' => 501]);
    $waiting = ($this->purchase)(['customer_id' => 501]);
    event(new CustomerMerged(501, 502, 1));
    expect($review->refresh()->customer_id)->toBe(502)->and($waiting->refresh()->customer_id)->toBe(502);

    event(new CustomerAnonymized(502));
    expect($review->refresh())->customer_id->toBeNull()->display_name->toBeNull()->body->toBe('Vải mềm, mặc rất mát.')
        ->and($review->purchase->invite_token)->toBeNull()
        ->and(Purchase::query()->whereKey($waiting->id)->exists())->toBeFalse()
        ->and(Summary::query()->sole()->count)->toBe(1);
    $this->getJson("{$this->api}/products/{$this->product->id}/reviews")->assertJsonPath('data.0.author', 'Khách hàng');
});

it('tên công khai không lộ họ tên đầy đủ', function (?string $name, string $locale, ?string $expected) {
    expect(DisplayName::of($name, $locale))->toBe($expected);
})->with([
    ['Nguyễn Thị Lan', 'vi', 'Lan N.'], ['Lan', 'vi', 'Lan'], ['Mary Ann Smith', 'en', 'Mary S.'], ['  ', 'vi', null], [null, 'en', null],
]);

StorefrontEnricherContract::define('vani.product-reviews (product)', fn () => app(ProductRatingEnricher::class), items: function () {
    (test()->review)(['fit' => 'small']);

    return [['id' => test()->product->id], ['id' => 999999]];
});
StorefrontEnricherContract::define('vani.product-reviews (product_card)', fn () => app(CardRatingEnricher::class), items: function () {
    (test()->review)();

    return [['id' => test()->product->id], ['id' => 999999]];
});

DemoContentContract::define('vani.product-reviews', fn () => app(ProductReviewsDemoContent::class), function (): FakeDemoStore {
    foreach (range(1, 18) as $ignored) {
        (test()->purchase)();
    }

    return new FakeDemoStore(products: ['VS-1' => test()->product->id]);
});

$reviewed = function (): int {
    ($this->review)(['status' => 'rejected', 'reject_reason' => 'Ghi chú nội bộ', 'reply' => 'Cảm ơn bạn'], ['customer_id' => 501]);
    ($this->review)([], ['customer_id' => 502]);

    return 501;
};
PersonalDataProviderContract::define('vani.product-reviews', fn () => app(ReviewsPersonalData::class), customer: $reviewed);

it('L161: bản sao dữ liệu cá nhân có đánh giá của khách, không có lý do từ chối nội bộ', function () use ($reviewed) {
    $entries = app(ReviewsPersonalData::class)->entries($reviewed->call($this));
    expect($entries)->toHaveCount(1)->and($entries[0]->item)->toBe('Đầm lụa S')
        ->and($entries[0]->content)->toBe('5 sao · Vải mềm, mặc rất mát. · Lan N. · Không được đăng · Cửa hàng trả lời: Cảm ơn bạn');
});
