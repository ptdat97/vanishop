<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Checkout\Events\OrderPlacing;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as Checkout;
use Modules\Customer\Application\AccountLifecycle;
use Modules\Customer\Application\ConsentService;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Domain\CustomerStatus;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerGroup;
use Modules\Customer\Testing\PersonalDataProviderContract;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as Customers;
use Modules\Extension\Application\Admin\AdminExtensions;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Extension\Testing\StorefrontApiContract;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\PlacedOrder;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderCompleted;
use Modules\Ordering\Events\OrderLinesCancelled;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as Pricing;
use Modules\Returns\Events\ReturnResolved;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\StoreClock;
use Plugin\Loyalty\Application\AdminPanels;
use Plugin\Loyalty\Application\Ledger;
use Plugin\Loyalty\Application\LoyaltyPersonalData;
use Plugin\Loyalty\Application\OrderPoints;
use Plugin\Loyalty\Console\ExpirePointsCommand;
use Plugin\Loyalty\Console\ReviewTiersCommand;
use Plugin\Loyalty\Console\VerifyLedgerCommand;
use Plugin\Loyalty\Database\LoyaltyDemoContent;
use Plugin\Loyalty\LoyaltyServiceProvider;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry as Entry;
use Plugin\Loyalty\Persistence\LoyaltyLot;
use Plugin\Loyalty\Persistence\LoyaltyTier;
use Tests\TestCase;

require_once dirname(__DIR__, 5).'/modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once dirname(__DIR__, 5).'/modules/Customer/Tests/Feature/CustomerTestHelpers.php';

const LOYALTY_API = '/api/storefront/v1';

beforeEach(function () {
    Catalog::seed(function () {
        $plugins = app(PluginManager::class);
        $plugins->install(LoyaltyServiceProvider::ID);
        $plugins->enable(LoyaltyServiceProvider::ID);
    });
    app()->register(LoyaltyServiceProvider::class);
    app(PluginActivation::class)->flush();
    foreach ([ExpirePointsCommand::class, ReviewTiersCommand::class, VerifyLedgerCommand::class] as $command) {
        app(Kernel::class)->registerCommand(app($command));
    }

    // Đầm lụa S 300.000đ, M 200.000đ; phí giao 30.000đ.
    ['s' => $this->s, 'm' => $this->m] = Checkout::store();
    $this->customer = Customers::account();
    $this->token = Customers::login($this);
    $this->ledger = app(Ledger::class);
});

/** Giỏ của khách đăng nhập (Bearer): trả [cart id, headers]. */
function loyaltyCart(TestCase $test, array $lines, ?string $token): array
{
    $auth = $token === null ? [] : Customers::auth($token);
    $created = $test->postJson(LOYALTY_API.'/carts', [], $auth)->assertCreated();
    $headers = [...$auth, 'X-Vani-Cart-Token' => $created->json('meta.token')];
    foreach ($lines as [$variant, $quantity]) {
        $test->postJson(LOYALTY_API."/carts/{$created->json('data.id')}/lines", ['variant_id' => $variant->id, 'quantity' => $quantity], $headers)->assertOk();
    }

    return [$created->json('data.id'), $headers];
}

/** Báo giá rồi đặt đơn COD với số điểm muốn dùng (null = không dùng). */
function loyaltyOrder(TestCase $test, array $lines, ?int $points = null, ?string $token = 'self', string $phone = '0912345678'): OrderData
{
    [$cart, $headers] = loyaltyCart($test, $lines, $token === 'self' ? $test->token : $token);
    $extra = $points === null ? [] : ['extra' => [LoyaltyServiceProvider::ID => ['points' => $points]]];
    $payload = Checkout::orderPayload(['contact' => ['phone' => $phone], ...$extra]);
    $quote = $test->postJson(LOYALTY_API."/checkout/{$cart}/quote", $payload, $headers)->assertOk();
    $placed = $test->postJson(LOYALTY_API."/checkout/{$cart}/orders", [...$payload, 'expected_total' => $quote->json('data.total.amount')], [...$headers, 'Idempotency-Key' => "loyalty-{$cart}"])->assertCreated();

    return app(OrderReader::class)->findByNumber((string) $placed->json('data.number'));
}

function completeOrder(OrderData $order): void
{
    event(new OrderCompleted($order->id, $order->publicId, $order->number, $order->customerId, $order->totalAmount, 'VND'));
}

function loyaltyAccount(int $customerId): LoyaltyAccount
{
    return LoyaltyAccount::query()->findOrFail($customerId);
}

function giveTier(int $customerId, string $code): void
{
    app(Ledger::class)->lock($customerId)->forceFill(['tier_id' => LoyaltyTier::query()->where('code', $code)->value('id'), 'tier_since' => now()])->save();
}

it('tích điểm chờ khi đặt (hạng × cơ sở sau giảm, không tính phí giao); hoàn tất → khả dụng có hạn; event phát lại không ghi lần hai', function () {
    giveTier($this->customer->id, 'silver');

    // 300.000 + 200.000 × 2 = 700.000 → 70 điểm × 1,2 = 84 (phí giao 30.000 không tính).
    $order = loyaltyOrder($this, [[$this->s, 1], [$this->m, 2]]);
    expect(loyaltyAccount($this->customer->id)->only(['pending', 'available']))->toBe(['pending' => 84, 'available' => 0])
        ->and(Entry::query()->where('type', Entry::EARN)->sole()->only(['order_id', 'points', 'tier_code']))->toBe(['order_id' => $order->id, 'points' => 84, 'tier_code' => 'silver']);

    completeOrder($order);
    completeOrder($order);

    $account = loyaltyAccount($this->customer->id);
    $lot = LoyaltyLot::query()->sole();
    expect($account->only(['pending', 'available', 'spend_12m']))->toBe(['pending' => 0, 'available' => 84, 'spend_12m' => 700_000])
        ->and(Entry::query()->where('type', Entry::RELEASE)->count())->toBe(1)
        ->and($lot->remaining)->toBe(84)
        ->and($lot->expires_at->isSameDay(now()->addMonths(12)))->toBeTrue();

    $this->artisan('vani:loyalty:verify')->assertSuccessful();
});

it('khách vãng lai không có ô dùng điểm; khách đăng nhập thấy số dư và mức tối đa (quote API + trang checkout)', function () {
    $this->ledger->adjust($this->customer->id, 2_000, 'Tặng khai trương', 'staff:1');

    [$guestCart, $guestHeaders] = loyaltyCart($this, [[$this->s, 1]], null);
    expect($this->postJson(LOYALTY_API."/checkout/{$guestCart}/quote", Checkout::orderPayload(), $guestHeaders)->assertOk()->json('data.extra_fields'))->toBe([]);

    [$cart, $headers] = loyaltyCart($this, [[$this->s, 1]], $this->token);
    $fields = $this->postJson(LOYALTY_API."/checkout/{$cart}/quote", Checkout::orderPayload(), $headers)->assertOk()->json('data.extra_fields');
    // Tối đa 50% của 300.000 = 150.000 = 1.500 điểm.
    expect($fields)->toHaveCount(1)
        ->and($fields[0])->toMatchArray(['plugin' => LoyaltyServiceProvider::ID, 'key' => 'points', 'type' => 'int', 'min' => 0, 'max' => null])
        ->and($fields[0]['help'])->toContain('2.000')->toContain('1.500');

    Customers::webLogin($this);
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);
    $this->get('/thanh-toan')->assertOk()->assertSee('name="extra[vani.loyalty][points]"', false)->assertSee('1.500');
});

it('dùng điểm: quote và đơn cùng số tiền giảm, giới hạn % tiền hàng, không đụng phí giao, nhập vượt dùng mức tối đa', function () {
    $this->ledger->adjust($this->customer->id, 5_000, 'Tặng', 'staff:1');

    // Nhập 9.000 > tối đa 1.500 (50% × 300.000 / 100đ) → dùng 1.500 điểm = 150.000đ; phí giao 30.000 giữ nguyên.
    $order = loyaltyOrder($this, [[$this->s, 1]], 9_000);
    $lines = app(OrderReader::class)->lines($order->id);

    expect($order->totalAmount)->toBe(180_000)
        ->and($order->meta[LoyaltyServiceProvider::ID])->toEqual(['redeem_points' => 1_500, 'redeem_amount' => 150_000])
        ->and(array_sum(array_map(fn (mixed $line) => $line->totalAmount, $lines)))->toBe(150_000)
        ->and(loyaltyAccount($this->customer->id)->available)->toBe(3_500)
        ->and(Entry::query()->where('type', Entry::REDEEM)->sole()->points)->toBe(-1_500)
        // Tích trên tiền đã trả: 150.000 → 15 điểm.
        ->and(loyaltyAccount($this->customer->id)->pending)->toBe(15);
});

it('món đang giảm sâu: chỉ trừ số điểm ứng với phần còn giảm được theo trần của cửa hàng', function () {
    $this->ledger->adjust($this->customer->id, 1_000, 'Tặng', 'staff:1');
    Checkout::promotion(['action_config' => ['basis_points' => 4_000]]);

    // 200.000 đã giảm 80.000; trần 50% còn 20.000 = 200 điểm. Gợi ý ở ô nhập cũng là 200, kể cả khi quote đã trừ điểm.
    [$cart, $headers] = loyaltyCart($this, [[$this->m, 1]], $this->token);
    foreach ([null, 600] as $points) {
        $payload = Checkout::orderPayload($points === null ? [] : ['extra' => [LoyaltyServiceProvider::ID => ['points' => $points]]]);
        expect($this->postJson(LOYALTY_API."/checkout/{$cart}/quote", $payload, $headers)->assertOk()->json('data.extra_fields.0.help'))->toContain('tối đa 200 điểm');
    }

    $order = loyaltyOrder($this, [[$this->m, 1]], 600);
    expect($order->totalAmount)->toBe(130_000)
        ->and($order->meta[LoyaltyServiceProvider::ID])->toEqual(['redeem_points' => 200, 'redeem_amount' => 20_000])
        ->and((int) DB::table('order_adjustments')->where('order_id', $order->id)->where('amount', '<', 0)->sum('amount'))->toBe(-100_000)
        ->and(app(OrderReader::class)->lines($order->id)[0]->totalAmount)->toBe(100_000)
        ->and(loyaltyAccount($this->customer->id)->available)->toBe(800);
});

it('dòng đã gần chạm trần nhận ít, phần dư của tiền đổi điểm chuyển sang dòng còn giảm được', function () {
    $this->ledger->adjust($this->customer->id, 5_000, 'Tặng', 'staff:1');
    // S 300.000 bán 160.000 → còn giảm được 10.000; M 200.000 → còn 100.000. Tổng 110.000 = 1.100 điểm.
    Pricing::priceList(['type' => 'sale', 'priority' => 10], [$this->s->id => [160_000, 300_000]]);
    $totals = fn (OrderData $order): array => collect(app(OrderReader::class)->lines($order->id))->pluck('totalAmount', 'variantId')->all();

    $partial = loyaltyOrder($this, [[$this->s, 1], [$this->m, 1]], 500);
    $max = loyaltyOrder($this, [[$this->s, 1], [$this->m, 1]], 9_000);

    expect($totals($partial))->toEqual([$this->s->id => 150_000, $this->m->id => 160_000])
        ->and($partial->meta[LoyaltyServiceProvider::ID])->toEqual(['redeem_points' => 500, 'redeem_amount' => 50_000])
        ->and($totals($max))->toEqual([$this->s->id => 150_000, $this->m->id => 100_000])
        ->and($max->meta[LoyaltyServiceProvider::ID])->toEqual(['redeem_points' => 1_100, 'redeem_amount' => 110_000]);
});

it('phần còn giảm được dưới mức tối thiểu: ẩn ô và không trừ điểm', function () {
    $this->ledger->adjust($this->customer->id, 1_000, 'Tặng', 'staff:1');
    Checkout::promotion(['action_config' => ['basis_points' => 4_900]]);

    [$cart, $headers] = loyaltyCart($this, [[$this->m, 1]], $this->token);
    expect($this->postJson(LOYALTY_API."/checkout/{$cart}/quote", Checkout::orderPayload(), $headers)->assertOk()->json('data.extra_fields'))->toBe([]);

    loyaltyOrder($this, [[$this->m, 1]], 600);
    expect(loyaltyAccount($this->customer->id)->available)->toBe(1_000);
});

it('huỷ cả đơn: bỏ điểm chờ và trả lại điểm đã dùng; huỷ một phần thu hồi theo tỷ lệ', function () {
    $this->ledger->adjust($this->customer->id, 1_000, 'Tặng', 'staff:1');
    $order = loyaltyOrder($this, [[$this->s, 1], [$this->m, 1]], 500);
    // 500.000 − 50.000 = 450.000 → 45 điểm chờ; còn 500 điểm khả dụng.
    expect(loyaltyAccount($this->customer->id)->only(['available', 'pending']))->toBe(['available' => 500, 'pending' => 45]);

    // Huỷ dòng M (sau giảm 180.000 / 450.000 = 40%) → thu 18 điểm chờ, hoàn 200 điểm đã dùng.
    $line = collect(app(OrderReader::class)->lines($order->id))->firstWhere('variantId', $this->m->id);
    event(new OrderLinesCancelled($order->id, $order->publicId, 'c-1', [['order_line_id' => $line->id, 'variant_id' => $this->m->id, 'quantity' => 1, 'amount' => $line->totalAmount]], $line->totalAmount, 'Hết hàng', 'staff'));
    event(new OrderLinesCancelled($order->id, $order->publicId, 'c-1', [['order_line_id' => $line->id, 'variant_id' => $this->m->id, 'quantity' => 1, 'amount' => $line->totalAmount]], $line->totalAmount, 'Hết hàng', 'staff'));
    expect($line->totalAmount)->toBe(180_000)
        ->and(loyaltyAccount($this->customer->id)->only(['available', 'pending']))->toBe(['available' => 700, 'pending' => 27]);

    event(new OrderCancelled($order->id, $order->publicId, $order->reservationKey, 'Khách huỷ', 'customer'));
    expect(loyaltyAccount($this->customer->id)->only(['available', 'pending']))->toBe(['available' => 1_000, 'pending' => 0])
        ->and(LoyaltyLot::query()->sum('remaining'))->toEqual(1_000);
    $this->artisan('vani:loyalty:verify')->assertSuccessful();
});

it('trả hàng sau hoàn tất thu hồi điểm khả dụng, không để âm', function () {
    $order = loyaltyOrder($this, [[$this->s, 1]]);
    completeOrder($order);
    $this->ledger->adjust($this->customer->id, -20, 'Sửa sai', 'staff:1');
    expect(loyaltyAccount($this->customer->id)->available)->toBe(10);

    // Trả cả đơn: muốn thu 30 điểm nhưng chỉ còn 10 → thu 10, thiếu 20 ghi lại; chi tiêu 12 tháng giảm theo.
    $line = app(OrderReader::class)->lines($order->id)[0];
    event(new ReturnResolved(9, $order->id, 300_000, 'r-1', 'R1', null, [['order_line_id' => $line->id, 'quantity' => 1, 'refund_amount' => 300_000]]));
    $revert = Entry::query()->where('type', Entry::REVERT)->sole();
    expect(loyaltyAccount($this->customer->id)->only(['available', 'spend_12m']))->toBe(['available' => 0, 'spend_12m' => 0])
        ->and([$revert->points, $revert->reference, $revert->meta['shortfall'] ?? null])->toBe([-10, 'return:9', 20]);
    $this->artisan('vani:loyalty:verify')->assertSuccessful();

    // Phần thiếu hiện cho nhân viên: thẻ trên trang đơn và ghi chú trong sổ điểm.
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'orders.view', 'loyalty.view'])->create(), 'staff');
    $panel = collect($this->get("/admin/orders/orders/{$order->id}")->assertOk()->viewData('page')['props']['panels'])->firstWhere('title', 'Tích điểm');
    expect(collect($panel['rows'])->firstWhere('label', 'Thiếu chưa thu hồi')['value'] ?? null)->toBe('20 điểm');
    $this->get('/admin/plugins/vani-loyalty?type=revert')->assertInertia(fn (Assert $page) => $page->where('entries.0.reason', 'thiếu 20 điểm chưa thu hồi'));
});

it('lên hạng gán nhóm khách của hạng; khách ở nhóm gán tay giữ nhóm; báo khách đổi hạng', function () {
    $silver = Catalog::seed(fn () => CustomerGroup::query()->create(['code' => 'silver', 'name' => 'Bạc']));
    LoyaltyTier::query()->where('code', 'silver')->update(['customer_group_id' => $silver->id, 'threshold_amount' => 500_000]);

    completeOrder(loyaltyOrder($this, [[$this->s, 1], [$this->m, 1]]));
    expect(LoyaltyTier::query()->find(loyaltyAccount($this->customer->id)->tier_id)->code)->toBe('silver')
        ->and(app(CustomerSegments::class)->segmentOf($this->customer->id)->groupId)->toBe($silver->id)
        ->and(NotificationLog::query()->where('type', 'loyalty_tier_changed')->where('customer_id', $this->customer->id)->exists())->toBeTrue();

    // Khách khác đang ở nhóm VIP gán tay: lên hạng nhưng không đổi nhóm.
    $vip = Catalog::seed(fn () => CustomerGroup::query()->create(['code' => 'vip', 'name' => 'VIP']));
    $other = Customers::account('0987654321');
    app(CustomerSegments::class)->assignGroup($other->id, $vip->id, 'staff:1');
    completeOrder(loyaltyOrder($this, [[$this->s, 1], [$this->m, 1]], token: Customers::login($this, '0987654321')));
    expect(LoyaltyTier::query()->find(loyaltyAccount($other->id)->tier_id)->code)->toBe('silver')
        ->and(app(CustomerSegments::class)->segmentOf($other->id)->groupId)->toBe($vip->id)
        ->and(AuditLog::query()->where('action', 'loyalty.tier.changed')->where('subject_id', $other->id)->sole()->changes)->toMatchArray(['from' => null, 'to' => 'silver', 'spend_12m' => 500_000]);
    // Tab "Tích điểm" báo nhân viên khách giữ nhóm gán tay.
    expect(collect(app(AdminPanels::class)->customerRows($other->id))->firstWhere('label', 'Nhóm khách')['value'] ?? null)
        ->toBe('Giữ nhóm "VIP" (gán tay), không vào nhóm "Bạc" của hạng Silver.')
        ->and(collect(app(AdminPanels::class)->customerRows($this->customer->id))->firstWhere('label', 'Nhóm khách'))->toBeNull();
});

it('giá thành viên: khách lên hạng vào nhóm có bảng giá member của Core thì giỏ tính giá thành viên', function () {
    $silver = Catalog::seed(fn () => CustomerGroup::query()->create(['code' => 'silver', 'name' => 'Bạc']));
    LoyaltyTier::query()->where('code', 'silver')->update(['customer_group_id' => $silver->id, 'threshold_amount' => 300_000]);
    $list = Pricing::priceList(['code' => 'silver-price', 'type' => 'member', 'priority' => 10], [$this->s->id => [250_000]]);
    Catalog::seed(fn () => $list->update(['customer_group_id' => $silver->id]));

    // Giỏ của khách đăng nhập (`/me/cart`) tính giá theo nhóm của khách.
    $auth = Customers::auth($this->token);
    $cartId = $this->getJson(LOYALTY_API.'/me/cart', $auth)->assertOk()->json('data.id');
    $this->postJson(LOYALTY_API."/carts/{$cartId}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $auth)->assertOk();
    $price = fn (): int => (int) $this->getJson(LOYALTY_API.'/me/cart', $auth)->json('data.lines.0.unit_price.amount');
    expect($price())->toBe(300_000);

    completeOrder(loyaltyOrder($this, [[$this->s, 1]]));
    expect(app(CustomerSegments::class)->segmentOf($this->customer->id)->groupId)->toBe($silver->id)
        ->and($price())->toBe(250_000);
});

it('lô quá hạn hết hạn theo FIFO; nhắc trước hạn một lần (tin marketing)', function () {
    // Trong khung giờ được gửi tin quảng cáo.
    $this->travelTo(now('Asia/Ho_Chi_Minh')->setTime(10, 0));
    $this->ledger->adjust($this->customer->id, 100, 'Lô 1', 'staff:1');
    $this->travel(2)->months();
    $this->ledger->adjust($this->customer->id, 50, 'Lô 2', 'staff:1');
    // Dùng 30 điểm: trừ lô cũ trước.
    $this->ledger->adjust($this->customer->id, -30, 'Dùng', 'staff:1');
    expect(LoyaltyLot::query()->orderBy('id')->pluck('remaining')->all())->toBe([70, 50]);

    $this->travelTo(LoyaltyLot::query()->orderBy('id')->first()->expires_at->subDays(5));
    $this->artisan('vani:loyalty:expire')->assertSuccessful();
    $this->artisan('vani:loyalty:expire')->assertSuccessful();
    $reminders = NotificationLog::query()->where('type', 'loyalty_points_expiring')->get();
    // Chỉ lô 1 hết hạn trong 14 ngày; chạy hai lần vẫn một tin. Khách chưa đồng ý nhận tin marketing → không gửi.
    expect($reminders->pluck('category')->all())->toBe(['marketing'])
        ->and($reminders->pluck('status')->all())->toBe(['skipped'])
        ->and(LoyaltyLot::query()->whereNotNull('reminded_at')->count())->toBe(1);

    // Khách đồng ý nhận tin: lô kế tiếp sắp hết hạn thì gửi.
    Catalog::seed(fn () => app(ConsentService::class)->set($this->customer->id, 'email', 'marketing', true, 'test'));
    $this->ledger->adjust($this->customer->id, 10, 'Lô 3', 'staff:1');
    LoyaltyLot::query()->latest('id')->first()->forceFill(['expires_at' => now()->addDays(3)])->save();
    $this->artisan('vani:loyalty:expire')->assertSuccessful();
    expect(NotificationLog::query()->where('type', 'loyalty_points_expiring')->orderBy('id')->pluck('status')->all())->toBe(['skipped', 'sent']);

    $this->travel(6)->days();
    $this->artisan('vani:loyalty:expire')->assertSuccessful();
    expect(loyaltyAccount($this->customer->id)->available)->toBe(50)
        ->and(Entry::query()->where('type', Entry::EXPIRE)->orderBy('id')->pluck('points')->all())->toBe([-70, -10]);
    $this->artisan('vani:loyalty:verify')->assertSuccessful();
});

it('xét hạng hằng ngày: xuống hạng sau 12 tháng giữ hạng; thưởng sinh nhật một lần mỗi năm theo hạng', function () {
    giveTier($this->customer->id, 'silver');
    Catalog::seed(fn () => $this->customer->forceFill(['birth_date' => now()->setYear(1995)->toDateString()])->save());

    $this->artisan('vani:loyalty:tiers')->assertSuccessful();
    $this->artisan('vani:loyalty:tiers')->assertSuccessful();
    expect(Entry::query()->where('type', Entry::BONUS)->sole()->only(['points', 'tier_code']))->toBe(['points' => 100, 'tier_code' => 'silver'])
        ->and(loyaltyAccount($this->customer->id)->available)->toBe(100);

    // Chưa đủ 12 tháng ở hạng: giữ hạng dù chi tiêu 0; đủ 12 tháng → về hạng theo chi tiêu.
    $this->travel(11)->months();
    $this->artisan('vani:loyalty:tiers')->assertSuccessful();
    expect(LoyaltyTier::query()->find(loyaltyAccount($this->customer->id)->tier_id)->code)->toBe('silver');
    $this->travel(2)->months();
    $this->artisan('vani:loyalty:tiers')->assertSuccessful();
    expect(LoyaltyTier::query()->find(loyaltyAccount($this->customer->id)->tier_id)->code)->toBe('member');
});

it('gộp hồ sơ chuyển điểm và chi tiêu sang hồ sơ đích rồi xét lại hạng; ẩn danh đưa điểm về 0 và giữ sổ', function () {
    LoyaltyTier::query()->where('code', 'silver')->update(['threshold_amount' => 300_000]);
    // Hồ sơ cũ theo SĐT khác: đơn vãng lai 300.000 hoàn tất → 30 điểm, chi tiêu 300.000 (Silver).
    $guestOrder = loyaltyOrder($this, [[$this->s, 1]], token: null, phone: '0987000111');
    completeOrder($guestOrder);
    $guest = $guestOrder->customerId;
    $this->ledger->adjust($this->customer->id, 100, 'Tặng', 'staff:1');

    app(AccountLifecycle::class)->merge($guest, $this->customer->id);
    expect(loyaltyAccount($this->customer->id)->only(['available', 'spend_12m']))->toBe(['available' => 130, 'spend_12m' => 300_000])
        ->and(LoyaltyTier::query()->find(loyaltyAccount($this->customer->id)->tier_id)->code)->toBe('silver')
        ->and(LoyaltyAccount::query()->find($guest)?->available ?? 0)->toBe(0);

    app(AccountLifecycle::class)->anonymize($this->customer->id, 'staff');
    expect(loyaltyAccount($this->customer->id)->available)->toBe(0)
        ->and(Entry::query()->where('customer_id', $this->customer->id)->where('type', Entry::EXPIRE)->pluck('reason')->unique()->all())->toBe(['anonymized']);
    $this->artisan('vani:loyalty:verify')->assertSuccessful();
});

it('mất sự kiện gộp rồi ẩn danh: vani:customers:replay chuyển điểm và chi tiêu sang hồ sơ được giữ, huỷ điểm của hồ sơ ẩn danh (L125)', function () {
    $guestOrder = loyaltyOrder($this, [[$this->s, 1]], token: null, phone: '0987000111');
    completeOrder($guestOrder);
    $guest = $guestOrder->customerId;
    Customer::query()->whereKey($guest)->update(['status' => CustomerStatus::Merged, 'merged_into_id' => $this->customer->id]);
    $this->travel(11)->minutes();

    $this->artisan('vani:customers:replay')->assertSuccessful();
    $this->artisan('vani:customers:replay')->assertSuccessful();
    expect(loyaltyAccount($this->customer->id)->only(['available', 'spend_12m']))->toBe(['available' => 30, 'spend_12m' => 300_000])
        ->and(loyaltyAccount($guest)->available)->toBe(0);

    Customer::query()->whereKey($this->customer->id)->update(['status' => CustomerStatus::Anonymized]);
    $this->travel(11)->minutes();
    $this->artisan('vani:customers:replay')->assertSuccessful();
    expect(loyaltyAccount($this->customer->id)->available)->toBe(0);
    $this->artisan('vani:loyalty:verify')->assertSuccessful();
});

it('phát lại sự kiện gộp khi chi tiêu cũ vừa ra khỏi 12 tháng: không trừ chi tiêu của hồ sơ được giữ', function () {
    $guestOrder = loyaltyOrder($this, [[$this->s, 1]], token: null, phone: '0987000111');
    completeOrder($guestOrder);
    $this->travel(12)->months();
    $this->travel(-3)->days();
    app(AccountLifecycle::class)->merge($guestOrder->customerId, $this->customer->id);
    $merged = Entry::query()->count();
    $this->travel(5)->days();

    app(Ledger::class)->merge($guestOrder->customerId, $this->customer->id);

    expect(Entry::query()->count())->toBe($merged)
        ->and(loyaltyAccount($this->customer->id)->spend_12m)->toBe(300_000);
});

it('khách tự xoá tài khoản: còn điểm chờ thì bị chặn, thông báo kèm số điểm khả dụng sẽ mất', function () {
    $this->ledger->adjust($this->customer->id, 120, 'Tặng', 'staff:1');
    expect(app(AccountLifecycle::class)->deletionBlockers($this->customer->id))->toBe([]);

    loyaltyOrder($this, [[$this->s, 1]]);
    $blocker = collect(app(AccountLifecycle::class)->deletionBlockers($this->customer->id))->firstWhere('type', 'loyalty_points');
    expect($blocker['label'] ?? null)->toBe('Còn 30 điểm chờ từ đơn chưa hoàn tất. Khi xoá tài khoản, 120 điểm khả dụng cũng sẽ mất.');
});

it('nhân viên cộng/trừ điểm từ trang khách: bắt buộc lý do, có audit; không có quyền thì không thấy nút', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'customers.view', 'loyalty.view'])->create(), 'staff');
    expect(collect(app(AdminExtensions::class)->actions('customer', 'detail'))->pluck('key')->all())->not->toContain('vani.loyalty:adjust');
    $url = '/admin/extensions/customer/actions/vani.loyalty/adjust';
    $this->post($url, ['ids' => [$this->customer->id], 'points' => '100', 'reason' => 'x'])->assertForbidden();

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'customers.view', 'loyalty.view', 'loyalty.adjust'])->create(), 'staff');
    $this->post($url, ['ids' => [$this->customer->id], 'points' => '100'])->assertSessionHasErrors('reason');
    $this->post($url, ['ids' => [$this->customer->id], 'points' => 'abc', 'reason' => 'Khiếu nại'])->assertSessionHasErrors(['business' => 'Số điểm không hợp lệ: nhập số nguyên khác 0, ví dụ 500 hoặc -200.']);
    $this->post($url, ['ids' => [$this->customer->id], 'points' => '-50', 'reason' => 'Khiếu nại'])->assertSessionHasErrors(['business' => 'Không đủ điểm (hiện có 0 điểm).']);
    $this->post($url, ['ids' => [$this->customer->id], 'points' => '1.000', 'reason' => 'Khiếu nại'])->assertSessionHas('success', 'Đã cộng 1.000 điểm.');
    $this->post($url, ['ids' => [$this->customer->id], 'points' => '-200', 'reason' => 'Sửa sai'])->assertSessionHas('success', 'Đã trừ 200 điểm.');

    $adjust = Entry::query()->where('type', Entry::ADJUST)->orderBy('id')->get();
    expect(loyaltyAccount($this->customer->id)->available)->toBe(800)
        ->and($adjust->pluck('reason')->all())->toBe(['Khiếu nại', 'Sửa sai'])
        ->and($adjust->first()->actor)->toStartWith('staff:')
        ->and(AuditLog::query()->where('action', 'plugin.action')->count())->toBe(2);

    $rows = collect(app(AdminExtensions::class)->tabs('customer', $this->customer->id))->firstWhere('key', 'vani.loyalty:loyalty')['rows'] ?? [];
    expect(collect($rows)->pluck('value')->all())->toContain('800 điểm');
});

it('Storefront API: điểm và lịch sử của khách đăng nhập khớp openapi.json; cần đăng nhập; trang tài khoản in cùng dữ liệu', function () {
    // 18:30 UTC = 01:30 hôm sau giờ cửa hàng (+07): trang tài khoản in ngày theo giờ cửa hàng.
    $this->travelTo(Carbon::parse('2026-12-11 18:30:00', 'UTC'));
    $dir = dirname(__DIR__, 2);
    StorefrontApiContract::assertRoutesDocumented($dir);
    $this->ledger->adjust($this->customer->id, 1_200, 'Tặng', 'staff:1');
    completeOrder(loyaltyOrder($this, [[$this->s, 1]]));

    $me = StorefrontApiContract::assertResponse($this->getJson(LOYALTY_API.'/x/vani-loyalty/me', Customers::auth($this->token)), $dir, '/me', 'GET')->assertOk();
    expect($me->json('data'))->toMatchArray(['available' => 1_230, 'pending' => 0])
        ->and($me->json('data.tier.code'))->toBe('member')
        ->and($me->json('data.next_tier.code'))->toBe('silver')
        ->and($me->json('data.available_value.amount'))->toBe(123_000);

    $ledger = StorefrontApiContract::assertResponse($this->getJson(LOYALTY_API.'/x/vani-loyalty/me/ledger', Customers::auth($this->token)), $dir, '/me/ledger', 'GET')->assertOk();
    expect(array_column($ledger->json('data'), 'type'))->toBe(['release', 'earn', 'adjust'])->and($ledger->json('meta.total'))->toBe(3);
    StorefrontApiContract::assertResponse($this->getJson(LOYALTY_API.'/x/vani-loyalty/me'), $dir, '/me', 'GET')->assertUnauthorized();
    StorefrontApiContract::assertResponse($this->getJson(LOYALTY_API.'/x/vani-loyalty/me/ledger?page=0', Customers::auth($this->token)), $dir, '/me/ledger', 'GET')->assertUnprocessable();

    Customers::webLogin($this);
    $this->get('/tai-khoan/diem-thuong')->assertOk()->assertSee('1.230')->assertSee('Member')->assertSee('Silver')
        ->assertSee('12/12/2026')->assertDontSee('11/12/2026');
    // PDP: điểm dự kiến theo hạng thấp nhất, giá thấp nhất của sản phẩm (200.000 → 20 điểm).
    $this->get('/san-pham/'.$this->s->product->slug)->assertOk()->assertSee('Tích từ 20 điểm', false);
    expect($this->getJson(LOYALTY_API.'/products/'.$this->s->product->slug)->assertOk()->json('data.extensions')[LoyaltyServiceProvider::ID] ?? null)
        ->toBe(['estimated_points' => 20, 'tier' => 'member']);
});

it('mẫu tin về đơn có biến điểm tích, điểm đã dùng, số dư', function () {
    Catalog::seed(fn () => NotificationTemplate::query()->updateOrCreate(['type' => 'order_placed', 'channel' => 'mail', 'locale' => 'vi'], [
        'subject' => 'Đơn {{ order_number }}', 'body' => 'Tích {{ loyalty_points_earned }} · dùng {{ loyalty_points_used }} · còn {{ loyalty_points_available }}', 'active' => true,
    ]));
    $this->ledger->adjust($this->customer->id, 1_000, 'Tặng', 'staff:1');

    $order = loyaltyOrder($this, [[$this->s, 1]], 200);
    // 300.000 − 20.000 = 280.000 → 28 điểm; dùng 200, còn 800.
    expect(NotificationLog::query()->where('type', 'order_placed')->where('channel', 'mail')->sole()->body)->toBe('Tích 28 · dùng 200 · còn 800')
        ->and($order->customerId)->toBe($this->customer->id);
});

it('Admin: trang tích điểm (hạng + sổ điểm), sửa hạng theo khoá lạc quan; panel trên trang đơn', function () {
    // Lọc ngày theo giờ cửa hàng: cố định lúc 18:30 UTC = 01:30 hôm sau giờ cửa hàng (+07) — ngày UTC và ngày cửa hàng khác nhau.
    $this->travelTo(Carbon::parse('2026-12-11 18:30:00', 'UTC'));
    $order = loyaltyOrder($this, [[$this->s, 1]]);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'loyalty.view', 'loyalty.manage'])->create(), 'staff');

    $page = $this->get('/admin/plugins/vani-loyalty')->assertOk();
    $page->assertInertia(fn (Assert $page) => $page->component('Loyalty::Index')->has('tiers', 4)->where('entries.0.type', 'earn')->where('can.manage', true));
    $tiers = LoyaltyTier::query()->orderBy('threshold_amount')->get();
    $payload = fn (int $lock, int $silverThreshold) => ['lock_version' => $lock, 'tiers' => $tiers->map(fn (LoyaltyTier $tier) => [
        'id' => $tier->id, 'name' => $tier->name, 'threshold_amount' => $tier->code === 'silver' ? $silverThreshold : $tier->threshold_amount,
        'earn_multiplier' => $tier->earn_multiplier_bp / 10_000, 'customer_group_id' => null, 'birthday_points' => $tier->birthday_points,
    ])->all()];
    $lock = (int) $tiers->sum('lock_version');

    $this->put('/admin/plugins/vani-loyalty/tiers', $payload($lock, 2_000_000))->assertSessionHasNoErrors();
    $this->put('/admin/plugins/vani-loyalty/tiers', $payload($lock, 2_500_000))->assertSessionHasErrors('lock_version');
    expect(LoyaltyTier::query()->where('code', 'silver')->value('threshold_amount'))->toBe(2_000_000);
    $today = StoreClock::now()->format('Y-m-d');
    $this->get("/admin/plugins/vani-loyalty?from={$today}&to={$today}")->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('filters.from', $today));
    $this->get('/admin/plugins/vani-loyalty?from='.StoreClock::now()->modify('+1 day')->format('Y-m-d'))->assertInertia(fn (Assert $page) => $page->has('entries', 0));
    $this->get("/admin/plugins/vani-loyalty?from={$today}&to=".StoreClock::now()->modify('-1 day')->format('Y-m-d'))->assertSessionHasErrors('to');

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'loyalty.view'])->create(), 'staff');
    $this->put('/admin/plugins/vani-loyalty/tiers', $payload($lock + 4, 1))->assertForbidden();
    $panels = fn (array $permissions): array => $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'orders.view', ...$permissions])->create(), 'staff')
        ->get("/admin/orders/orders/{$order->id}")->assertOk()->viewData('page')['props']['panels'];
    $panel = collect($panels(['loyalty.view']))->firstWhere('title', 'Tích điểm');
    expect($panel['rows'][0]['value'] ?? null)->toBe('30 điểm')
        ->and(collect($panels([]))->firstWhere('title', 'Tích điểm'))->toBeNull();
});

DemoContentContract::define('vani.loyalty', fn () => app(LoyaltyDemoContent::class), fn () => new FakeDemoStore(customers: ['lan.nguyen@example.com' => test()->customer->id]));

it('đơn USD không có ô dùng điểm, không giảm tiền và không tích điểm (ADR-061 §9)', function () {
    $this->ledger->adjust($this->customer->id, 5_000, 'Tặng', 'staff:1');
    Pricing::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$this->s->id => [900_000]]);
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US'], true);
    [$cart, $headers] = loyaltyCart($this, [[$this->s, 1]], $this->token);
    $this->putJson(LOYALTY_API."/carts/{$cart}/market", ['country' => 'US'], $headers)->assertOk();
    $address = ['country_code' => 'US', 'street_line' => '1 Congress Ave', 'city' => 'Austin', 'region' => 'TX', 'postal_code' => '78701'];

    $quote = $this->postJson(LOYALTY_API."/checkout/{$cart}/quote", ['shipping_address' => $address, 'extra' => [LoyaltyServiceProvider::ID => ['points' => 1_000]]], $headers)->assertOk();
    expect($quote->json('data.extra_fields'))->toBe([])->and($quote->json('data.subtotal.amount'))->toBe(900_000)->and($quote->json('data.total.amount'))->toBe(900_000);

    // Gọi lại listener trên cùng một đơn, chỉ khác tiền tệ: VND thì tích, USD thì không.
    $order = loyaltyOrder($this, [[$this->m, 1]]);
    $earn = function (string $currency) use ($order): int {
        DB::table('plg_loyalty_ledger')->where('order_id', $order->id)->delete();
        DB::table('orders')->where('id', $order->id)->update(['currency_code' => $currency]);
        app(OrderPoints::class)->placed(new OrderPlacing(new PlacedOrder($order->id, $order->publicId, $order->number, 'pending', 'unpaid', $order->totalAmount, $currency)));

        return Entry::query()->where('order_id', $order->id)->where('type', Entry::EARN)->count();
    };
    expect([$earn('VND'), $earn('USD')])->toBe([1, 0]);
});

$earned = function (): int {
    completeOrder(loyaltyOrder($this, [[$this->s, 1]]));

    return $this->customer->id;
};
PersonalDataProviderContract::define('vani.loyalty', fn () => app(LoyaltyPersonalData::class), customer: $earned);

it('L161: bản sao dữ liệu cá nhân có số dư, hạng và lịch sử điểm', function () use ($earned) {
    $entries = app(LoyaltyPersonalData::class)->entries($earned->call($this));
    $rows = array_map(fn (PersonalDataEntry $entry): string => "{$entry->item}: {$entry->content}", $entries);
    expect($rows)->toContain('Điểm khả dụng: 30', 'Điểm chờ: 0', 'Tích điểm từ đơn (chờ): +30');
});
