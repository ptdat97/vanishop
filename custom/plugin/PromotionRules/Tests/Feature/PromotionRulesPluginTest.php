<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CollectionDirectory;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\CustomerSegmentService;
use Modules\Customer\Contracts\Customers;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerGroup;
use Modules\Customer\Tests\Feature\CustomerTestHelpers;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Promotion\Application\PromotionRegistry;
use Modules\Promotion\Contracts\Data\Eligibility;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\Data\PromotionLine;
use Modules\Promotion\Contracts\Data\PromotionShipping;
use Modules\Promotion\Contracts\PromotionEngine;
use Modules\Promotion\Contracts\PromotionRule;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;
use Plugin\PromotionRules\Domain\Rules\CustomerHasTagsRule;
use Plugin\PromotionRules\Domain\Rules\ExcludeOnSaleRule;
use Plugin\PromotionRules\Domain\Rules\FirstOrderOnlyRule;
use Plugin\PromotionRules\Domain\Rules\InBrandsRule;
use Plugin\PromotionRules\Domain\Rules\InCategoriesRule;
use Plugin\PromotionRules\Domain\Rules\InCollectionsRule;
use Plugin\PromotionRules\Domain\Rules\InCustomerGroupsRule;
use Plugin\PromotionRules\Domain\Rules\InProductsRule;
use Plugin\PromotionRules\Domain\Rules\MinOrderSubtotalRule;
use Plugin\PromotionRules\Domain\Rules\MinQuantityRule;
use Plugin\PromotionRules\PromotionRulesServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

beforeEach(function () {
    $this->brand = Brand::factory()->create(['slug' => 'brand-promo']);
    $this->otherBrand = Brand::factory()->create(['slug' => 'brand-other']);
});

function installPromotionRules(bool $enable = true): void
{
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($enable) {
        $plugins = app(PluginManager::class);
        $plugins->install('vani.promotion-rules');
        if ($enable) {
            $plugins->enable('vani.promotion-rules');
        }
    });

    app()->register(PromotionRulesServiceProvider::class);
    app(PluginActivation::class)->flush();
}

function makeContext(array $lines, ?int $customerId = 1): PromotionContext
{
    return new PromotionContext(
        customerId: $customerId,
        currencyCode: 'VND',
        lines: $lines,
        voucherCodes: [],
        now: time(),
    );
}

function makeLine(int $key, ?int $brandId, int $productId, int $quantity, int $unitPrice): PromotionLine
{
    $unit = Money::vnd($unitPrice);

    return new PromotionLine(
        key: $key,
        brandId: $brandId,
        productId: $productId,
        quantity: $quantity,
        unitPrice: $unit,
        subtotal: $unit->multiply($quantity),
    );
}

it('MinOrderSubtotalRule: kiểm tra ngưỡng tổng tiền đơn', function () {
    $rule = new MinOrderSubtotalRule;
    expect($rule->type())->toBe('min_order_subtotal')
        ->and($rule->validateConfig(['min_subtotal' => 200_000]))->toBe([])
        ->and($rule->validateConfig(['min_subtotal' => -10]))->not->toBeEmpty()
        ->and($rule->validateConfig([]))->not->toBeEmpty();

    $lines = [makeLine(key: 1, brandId: 1, productId: 10, quantity: 2, unitPrice: 100_000)];
    $ctx = makeContext($lines);

    expect($rule->evaluate($ctx, ['min_subtotal' => 200_000], new Eligibility([1]))->keys)->toBe([1])
        ->and($rule->evaluate($ctx, ['min_subtotal' => 300_000], new Eligibility([1]))->keys)->toBe([]);
});

it('MinOrderSubtotalRule basis: mặc định tính sau phần đã giảm trước nó; before_discount tính trên thành tiền gốc', function () {
    $rule = new MinOrderSubtotalRule;
    $ctx = makeContext([makeLine(key: 1, brandId: 1, productId: 10, quantity: 5, unitPrice: 100_000)])
        ->withPriorDiscounts([1 => Money::vnd(50_000)]);

    expect($rule->evaluate($ctx, ['min_subtotal' => 500_000], new Eligibility([1]))->keys)->toBe([])
        ->and($rule->evaluate($ctx, ['min_subtotal' => 500_000, 'basis' => 'before_discount'], new Eligibility([1]))->keys)->toBe([1])
        ->and($rule->explain($ctx, ['min_subtotal' => 500_000], new Eligibility([1]))?->shortfall?->amount)->toBe(50_000)
        ->and($rule->validateConfig(['min_subtotal' => 1, 'basis' => 'gross']))->not->toBeEmpty();
});

it('engine: mã đơn tối thiểu xét sau khuyến mãi tự động đã áp (mặc định), tuỳ chọn trước giảm vẫn áp', function () {
    installPromotionRules();
    C::promotion(['name' => 'Tự động 10%', 'requires_voucher' => false, 'priority' => 10]);
    $after = C::promotion(['name' => 'Mã sau giảm', 'action_type' => 'amount_off', 'action_config' => ['amount' => 50_000]], ['SAU500' => null]);
    $before = C::promotion(['name' => 'Mã trước giảm', 'action_type' => 'amount_off', 'action_config' => ['amount' => 50_000]], ['TRUOC500' => null]);
    T::seed(function () use ($after, $before): void {
        $after->rules()->create(['rule_type' => 'min_order_subtotal', 'config' => ['min_subtotal' => 500_000]]);
        $before->rules()->create(['rule_type' => 'min_order_subtotal', 'config' => ['min_subtotal' => 500_000, 'basis' => 'before_discount']]);
    });
    $context = fn (array $codes): PromotionContext => new PromotionContext(null, 'VND', [makeLine(1, null, 10, 5, 100_000)], $codes, time());

    $rejected = app(PromotionEngine::class)->evaluate($context(['SAU500']));
    expect(collect($rejected->applied)->pluck('name')->all())->toBe(['Tự động 10%'])
        ->and($rejected->rejectedVouchers[0]->shortfall?->amount)->toBe(50_000);

    expect(collect(app(PromotionEngine::class)->evaluate($context(['TRUOC500']))->applied)->pluck('name')->all())->toBe(['Tự động 10%', 'Mã trước giảm']);
});

it('MinQuantityRule: kiểm tra ngưỡng tổng số lượng', function () {
    $rule = new MinQuantityRule;
    expect($rule->type())->toBe('min_quantity')
        ->and($rule->validateConfig(['min_quantity' => 3]))->toBe([])
        ->and($rule->validateConfig(['min_quantity' => 0]))->not->toBeEmpty();

    $lines = [
        makeLine(key: 1, brandId: 1, productId: 10, quantity: 2, unitPrice: 50_000),
        makeLine(key: 2, brandId: 1, productId: 11, quantity: 1, unitPrice: 50_000),
    ];
    $ctx = makeContext($lines);

    expect($rule->evaluate($ctx, ['min_quantity' => 3], new Eligibility([1, 2]))->keys)->toBe([1, 2])
        ->and($rule->evaluate($ctx, ['min_quantity' => 4], new Eligibility([1, 2]))->keys)->toBe([]);
});

it('InCollectionsRule: lọc các dòng thuộc bộ sưu tập', function () {
    $collections = Mockery::mock(CollectionDirectory::class);
    $collections->shouldReceive('idsForProducts')
        ->with([10, 20])
        ->andReturn([
            10 => [4, 9],
            20 => [5],
        ]);

    $rule = new InCollectionsRule($collections);
    expect($rule->type())->toBe('in_collections')
        ->and($rule->validateConfig(['collection_ids' => [4]]))->toBe([])
        ->and($rule->validateConfig(['collection_ids' => []]))->not->toBeEmpty()
        ->and($rule->validateConfig(['collection_ids' => ['he-2026']]))->not->toBeEmpty()
        ->and($rule->validateConfig([]))->not->toBeEmpty();

    $lines = [
        makeLine(key: 1, brandId: 1, productId: 10, quantity: 1, unitPrice: 100_000),
        makeLine(key: 2, brandId: 1, productId: 20, quantity: 1, unitPrice: 100_000),
    ];
    $ctx = makeContext($lines);

    expect($rule->evaluate($ctx, ['collection_ids' => [9]], new Eligibility([1, 2]))->keys)->toBe([1])
        ->and($rule->evaluate($ctx, ['collection_ids' => [6]], new Eligibility([1, 2]))->keys)->toBe([]);
});

it('FirstOrderOnlyRule: từ chối khách đã từng đặt đơn và khách vãng lai', function () {
    $orders = Mockery::mock(OrderReader::class);
    $orders->shouldReceive('customerHasPlacedOrder')->with(100)->andReturnFalse();
    $orders->shouldReceive('customerHasPlacedOrder')->with(200)->andReturnTrue();

    $rule = new FirstOrderOnlyRule($orders);
    expect($rule->type())->toBe('first_order_only')
        ->and($rule->validateConfig([]))->toBe([])
        ->and($rule->validateConfig(['scope' => 'invalid']))->not->toBeEmpty();

    $lines = [makeLine(key: 1, brandId: 1, productId: 10, quantity: 1, unitPrice: 100_000)];

    expect($rule->evaluate(makeContext($lines, customerId: 100), [], new Eligibility([1]))->keys)->toBe([1])
        ->and($rule->evaluate(makeContext($lines, customerId: 200), [], new Eligibility([1]))->keys)->toBe([])
        ->and($rule->evaluate(makeContext($lines, customerId: null), [], new Eligibility([1]))->keys)->toBe([]);
});

it('InBrandsRule: lọc các dòng thuộc thương hiệu chỉ định (theo id), bỏ qua brand ẩn và dòng không brand', function () {
    $rule = app(InBrandsRule::class);
    expect($rule->type())->toBe('in_brands')
        ->and($rule->validateConfig(['brand_ids' => [$this->brand->id]]))->toBe([])
        ->and($rule->validateConfig(['brand_ids' => []]))->not->toBeEmpty()
        ->and($rule->validateConfig(['brand_ids' => ['brand-promo']]))->not->toBeEmpty();

    $ctx = makeContext([
        makeLine(key: 1, brandId: $this->brand->id, productId: 10, quantity: 1, unitPrice: 100_000),
        makeLine(key: 2, brandId: $this->otherBrand->id, productId: 11, quantity: 1, unitPrice: 100_000),
        makeLine(key: 3, brandId: null, productId: 12, quantity: 1, unitPrice: 100_000),
    ]);

    expect($rule->evaluate($ctx, ['brand_ids' => [$this->brand->id]], new Eligibility([1, 2, 3]))->keys)->toBe([1])
        ->and($rule->evaluate($ctx, ['brand_ids' => [$this->brand->id, $this->otherBrand->id]], new Eligibility([2, 3]))->keys)->toBe([2])
        ->and($rule->evaluate($ctx, ['brand_ids' => [999_999]], new Eligibility([1, 2, 3]))->keys)->toBe([]);

    $this->brand->update(['status' => 'hidden']);
    expect($rule->evaluate($ctx, ['brand_ids' => [$this->brand->id]], new Eligibility([1, 2, 3]))->keys)->toBe([]);
});

it('InCustomerGroupsRule / CustomerHasTagsRule: nhắm theo nhóm khách và tag; khách vãng lai không đủ điều kiện', function () {
    $vip = app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => CustomerGroup::query()->create(['code' => 'vip', 'name' => 'VIP']));
    $customerId = app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Customers::class)->resolveForCheckout('+84933333333', 'Mai', null));
    $customer = Customer::query()->findOrFail($customerId);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(CustomerSegmentService::class)->assign($customer, $vip->id, ['kol', 'khach si']));

    $groups = app(InCustomerGroupsRule::class);
    $tags = app(CustomerHasTagsRule::class);
    $all = new Eligibility([1]);
    $lines = [makeLine(key: 1, brandId: 1, productId: 10, quantity: 1, unitPrice: 100_000)];

    expect($groups->validateConfig(['groups' => ['vip']]))->toBe([])
        ->and($groups->validateConfig(['groups' => ['khong-co']]))->not->toBeEmpty()
        ->and($groups->validateConfig([]))->not->toBeEmpty()
        ->and($groups->evaluate(makeContext($lines, $customerId), ['groups' => ['vip']], $all)->keys)->toBe([1])
        ->and($groups->evaluate(makeContext($lines, $customerId), ['groups' => ['si']], $all)->keys)->toBe([])
        ->and($groups->evaluate(makeContext($lines, null), ['groups' => ['vip']], $all)->keys)->toBe([]);

    expect($tags->validateConfig(['tags' => ['kol'], 'match' => 'all']))->toBe([])
        ->and($tags->validateConfig(['tags' => []]))->not->toBeEmpty()
        ->and($tags->evaluate(makeContext($lines, $customerId), ['tags' => ['kol', 'vip-moi']], $all)->keys)->toBe([1])
        ->and($tags->evaluate(makeContext($lines, $customerId), ['tags' => ['kol', 'vip-moi'], 'match' => 'all'], $all)->keys)->toBe([])
        ->and($tags->evaluate(makeContext($lines, $customerId), ['tags' => ['kol', 'khach-si'], 'match' => 'all'], $all)->keys)->toBe([1])
        ->and($tags->evaluate(makeContext($lines, null), ['tags' => ['kol']], $all)->keys)->toBe([]);
});

it('InProductsRule / ExcludeOnSaleRule: lọc theo sản phẩm; bỏ dòng đang bán dưới giá gốc', function () {
    $sale = new PromotionLine(3, null, 30, 1, Money::vnd(150_000), Money::vnd(150_000), compareAt: Money::vnd(200_000));
    $lines = [makeLine(1, null, 10, 1, 100_000), makeLine(2, null, 20, 2, 50_000), $sale];
    $all = new Eligibility([1, 2, 3]);

    expect(app(InProductsRule::class)->evaluate(makeContext($lines), ['product_ids' => [20, 30]], $all)->keys)->toBe([2, 3])
        ->and(app(ExcludeOnSaleRule::class)->evaluate(makeContext($lines), [], $all)->keys)->toBe([1, 2]);
});

it('InCategoriesRule: dòng thuộc danh mục chỉ định hoặc danh mục con', function () {
    [$dresses, $party, $bags] = T::seed(function () {
        $dresses = Category::factory()->create(['slug' => 'dam']);

        return [$dresses, Category::factory()->create(['slug' => 'dam-tiec', 'parent_id' => $dresses->id]), Category::factory()->create(['slug' => 'tui'])];
    });
    $dress = T::product(null, ['product_code' => 'DAM01', 'category_ids' => [$party->id], 'primary_category_id' => $party->id]);
    $bag = T::product(null, ['product_code' => 'TUI01', 'category_ids' => [$bags->id], 'primary_category_id' => $bags->id]);
    $lines = [makeLine(1, null, $dress->id, 1, 100_000), makeLine(2, null, $bag->id, 1, 100_000)];

    expect(app(InCategoriesRule::class)->evaluate(makeContext($lines), ['category_ids' => [$dresses->id]], new Eligibility([1, 2]))->keys)->toBe([1]);
});

it('MinOrderSubtotalRule / MinQuantityRule giải thích phần còn thiếu trên các dòng đang xét', function () {
    installPromotionRules();
    $lines = [makeLine(1, null, 10, 1, 300_000), makeLine(2, null, 20, 1, 100_000)];
    $subtotal = (new MinOrderSubtotalRule)->explain(makeContext($lines), ['min_subtotal' => 500_000], new Eligibility([1]));

    expect($subtotal?->shortfall?->amount)->toBe(200_000)
        ->and($subtotal?->message)->toContain('200.000')
        ->and((new MinOrderSubtotalRule)->explain(makeContext($lines), ['min_subtotal' => 300_000], new Eligibility([1])))->toBeNull()
        ->and((new MinQuantityRule)->explain(makeContext($lines), ['min_quantity' => 3], new Eligibility([1, 2]))?->message)->toBe('Mua thêm 1 sản phẩm để dùng ưu đãi.');
});

it('tích hợp: plugin đăng ký rule vào PromotionRegistry chỉ khi được bật', function () {
    $types = function (): array {
        app(PluginActivation::class)->flush();

        return array_map(fn (PromotionRule $r) => $r->type(), array_values(app(PromotionRegistry::class)->rules()));
    };

    installPromotionRules(enable: false);
    expect($types())->not->toContain('min_order_subtotal', 'min_quantity', 'in_collections', 'first_order_only', 'in_brands')
        ->and(array_keys(app(PromotionRegistry::class)->actions()))->not->toContain('buy_x_get_y', 'free_shipping');

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PluginManager::class)->enable('vani.promotion-rules'));
    expect($types())->toContain('min_order_subtotal', 'min_quantity', 'in_collections', 'first_order_only', 'in_brands', 'in_products', 'in_categories', 'exclude_on_sale')
        ->and(array_keys(app(PromotionRegistry::class)->actions()))->toContain('buy_x_get_y', 'free_shipping');
});

it('Admin lưu cấu hình action plugin dạng JSON và kiểm tra cấu hình sai', function () {
    installPromotionRules();
    $this->actingAs(T::staff(['admin.access', 'promotion.view', 'promotion.manage']), 'staff');
    $buy = [
        'buy_product_ids' => [12], 'buy_quantity' => 2,
        'get_product_ids' => [15], 'get_quantity' => 1, 'basis_points' => 5000,
    ];
    $payload = [
        'name' => 'Ưu đãi', 'status' => 'active', 'priority' => 0, 'stacking' => 'combinable', 'requires_voucher' => false,
        'action_type' => 'buy_x_get_y', 'action_config' => $buy,
    ];
    $base = '/admin/promotion/promotions';
    $this->postJson($base, $payload)->assertRedirect();
    $this->postJson($base, array_replace($payload, ['action_config' => array_replace($buy, ['get_quantity' => 0])]))
        ->assertUnprocessable()->assertJsonValidationErrors('action_config');
    $this->postJson($base, array_replace($payload, ['action_type' => 'free_shipping', 'action_config' => (object) []]))->assertRedirect();

    expect(DB::table('promotions')->pluck('action_config', 'action_type')->map(fn (string $config): array => json_decode($config, true))->all())
        ->toEqual(['buy_x_get_y' => $buy, 'free_shipping' => []]);
});

it('giảm theo sản phẩm hoặc collection qua rule plugin, còn giảm cấp đơn phân bổ trên toàn bộ đơn', function (string $type, string $rule, array $config, array $expected) {
    installPromotionRules();
    app()->instance(CollectionDirectory::class, new class implements CollectionDirectory
    {
        public function slugsForProducts(array $productIds): array
        {
            return [];
        }

        public function idsForProducts(array $productIds): array
        {
            return [10 => [1], 11 => [2]];
        }
    });
    $promotion = C::promotion(['action_type' => $type, 'action_config' => $config]);
    T::seed(fn () => $promotion->rules()->create([
        'rule_type' => $rule,
        'config' => $rule === 'in_products' ? ['product_ids' => [10]] : ['collection_ids' => [1]],
    ]));
    $result = app(PromotionEngine::class)->evaluate(makeContext([
        makeLine(1, null, 10, 2, 100_000),
        makeLine(2, null, 11, 1, 300_000),
    ], null));

    expect($result->discountByLine())->toBe($expected);
})->with([
    'fixed amount on selected products' => ['amount_off_product', 'in_products', ['amount' => 20_000], [1 => 40_000]],
    'percentage on selected collections' => ['percent_off_product', 'in_collections', ['basis_points' => 2000], [1 => 40_000]],
    'order discount with product eligibility' => ['amount_off_order', 'in_products', ['amount' => 50_000], [1 => 20_000, 2 => 30_000]],
]);

it('khuyến mãi theo khách: khách vãng lai đặt được đúng tổng đã báo giá và không được giảm; khách đăng nhập được giảm ở cả hai bước', function (string $rule, array $config) {
    installPromotionRules();
    ['s' => $variant] = C::store();
    $customer = CustomerTestHelpers::account();
    $group = T::seed(fn () => CustomerGroup::query()->create(['code' => 'vip', 'name' => 'VIP']));
    app(CustomerSegmentService::class)->assign($customer, $group->id, ['kol']);
    $promotion = C::promotion();
    T::seed(fn () => $promotion->rules()->create(['rule_type' => $rule, 'config' => $config]));

    // Cùng SĐT 0912345678: khách vãng lai có hồ sơ đủ điều kiện nhưng chưa đăng nhập.
    foreach (['guest' => [330_000, 0], 'member' => [300_000, 30_000]] as $who => [$total, $discount]) {
        $auth = $who === 'member' ? CustomerTestHelpers::auth(CustomerTestHelpers::login($this)) : [];
        $created = $this->postJson('/api/storefront/v1/carts', [], $auth)->assertCreated();
        $headers = [...$auth, 'X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()->assertJsonPath('data.total.amount', $total);
        $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => $total]), [...$headers, 'Idempotency-Key' => "customer-rule-{$cart}"])->assertCreated();

        $order = Order::query()->latest('id')->firstOrFail();
        expect([$order->customer_id, $order->total_amount, $order->discount_amount])->toBe([$customer->id, $total, $discount]);
        $order->update(['order_status' => 'cancelled']); // đơn huỷ không tính là đơn đầu tiên
    }
})->with([
    'đơn đầu tiên' => ['first_order_only', []],
    'nhóm khách' => ['in_customer_groups', ['groups' => ['vip']]],
    'tag khách' => ['customer_has_tags', ['tags' => ['kol'], 'match' => 'any']],
]);

it('Buy X Get Y dùng đơn vị riêng cho X và Y, chọn Y rẻ nhất và tính lại khi khách bớt X', function () {
    installPromotionRules();
    $promotion = C::promotion(['action_type' => 'buy_x_get_y', 'action_config' => [
        'buy_product_ids' => [10, 11], 'buy_quantity' => 2,
        'get_product_ids' => [11, 12], 'get_quantity' => 1,
        'basis_points' => 10_000, 'max_applications' => 1,
    ]]);
    $x = makeLine(1, null, 10, 2, 100_000);
    $overlap = makeLine(2, null, 11, 1, 60_000);
    $y = makeLine(3, null, 12, 2, 80_000);
    $engine = app(PromotionEngine::class);

    $result = $engine->evaluate(makeContext([$x, $overlap, $y], null));
    expect($result->discountByLine())->toBe([2 => 30_000]); // Giá sàn 50% của cửa hàng.

    DB::transaction(fn () => $engine->recordUsage(1001, null, 'VND', $result));
    $promotion->update(['action_config' => ['buy_quantity' => 999]]);
    $rechecked = $engine->recheck(makeContext([makeLine(1, null, 10, 1, 100_000), $overlap, $y], null), [$promotion->id], 1001);
    expect(array_keys($rechecked[$promotion->id]))->toBe([3])
        ->and($rechecked[$promotion->id][3]->amount)->toBe(80_000)
        ->and($engine->recheck(makeContext([$overlap, $y], null), [$promotion->id], 1001))->toBe([$promotion->id => []]);
});

it('voucher miễn phí giao giảm phí ở báo giá và đặt đơn, hoàn lượt và ngân sách khi huỷ', function () {
    installPromotionRules();
    ['s' => $variant] = C::store();
    config(['vani.shipping-flat-rate.fee' => 30_000]);
    $promotion = C::promotion(['action_type' => 'free_shipping', 'action_config' => [
        'shipping_methods' => ['standard'], 'max_shipping_fee' => 20_000,
    ], 'budget_amount' => 30_000], ['FREESHIP' => 1]);
    C::promotion(['action_type' => 'percent_off_order', 'action_config' => ['basis_points' => 1000]]);
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    $base = "/api/storefront/v1/checkout/{$cart}";
    $this->putJson("/api/storefront/v1/carts/{$cart}/vouchers", ['voucher_codes' => ['FREESHIP']], $headers)->assertOk();
    $request = C::orderPayload();

    $this->postJson("{$base}/quote", $request, $headers)->assertOk()
        ->assertJsonPath('data.shipping_fee.amount', 30_000)
        ->assertJsonPath('data.rejected_vouchers.0.code', 'FREESHIP');
    $promotion->update(['action_config' => ['shipping_methods' => ['standard'], 'max_shipping_fee' => 30_000]]);

    $this->postJson("{$base}/quote", $request, $headers)->assertOk()
        ->assertJsonPath('data.shipping_fee.amount', 0)
        ->assertJsonPath('data.shipping_options.0.fee.amount', 0)
        ->assertJsonPath('data.discount.amount', 30_000)
        ->assertJsonPath('data.total.amount', 270_000)
        ->assertJsonPath('data.rejected_vouchers', []);
    expect($promotion->fresh()->budget_used_amount)->toBe(0);

    $this->postJson("{$base}/orders", $request + ['expected_total' => 270_000], [...$headers, 'Idempotency-Key' => "free-shipping-{$cart}"])->assertCreated();
    $order = Order::query()->sole();
    $adjustment = DB::table('order_adjustments')->where('order_id', $order->id)->where('code', 'FREESHIP')->sole();
    expect($order->shipping_amount)->toBe(0)
        ->and($order->discount_amount)->toBe(30_000)
        ->and($order->total_amount)->toBe(270_000)
        ->and((int) $adjustment->amount)->toBe(-30_000)
        ->and(json_decode($adjustment->meta, true)['target'])->toBe('shipping')
        ->and($promotion->fresh()->budget_used_amount)->toBe(30_000)
        ->and($promotion->vouchers()->sole()->used_count)->toBe(1);

    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel']), 'staff');
    $this->post("/admin/orders/orders/{$order->id}/cancel", ['reason' => 'Khách đổi ý'])->assertSessionHasNoErrors();
    expect($promotion->fresh()->budget_used_amount)->toBe(0)
        ->and($promotion->vouchers()->sole()->used_count)->toBe(0);
});

it('voucher miễn phí giao cần cước dương, đúng phương thức và không vượt phí tối đa', function (?int $fee, string $method) {
    installPromotionRules();
    C::promotion(['action_type' => 'free_shipping', 'action_config' => [
        'shipping_methods' => ['standard'], 'max_shipping_fee' => 30_000,
    ]], ['FREESHIP' => 1]);
    $result = app(PromotionEngine::class)->evaluate(new PromotionContext(
        null, 'VND', [makeLine(1, null, 12, 1, 100_000)], ['FREESHIP'], now()->getTimestamp(),
        shipping: $fee === null ? null : new PromotionShipping($method, Money::vnd($fee)),
    ));

    expect($result->applied)->toBe([])
        ->and($result->rejectedVouchers[0]->reason)->toBe('not_applicable');
})->with([
    'no selected rate' => [null, 'standard'],
    'already free' => [0, 'standard'],
    'unsupported method' => [30_000, 'express'],
    'above maximum fee' => [40_000, 'standard'],
]);

/*
| Thanh tiến độ miễn phí giao (0.5.5, Core 0.5.193): chuyển từ vani.shipping-flat-rate. Ngưỡng là khuyến mãi tự động
| free_shipping + min_order_subtotal; thanh đọc `promotion_hints` + `shipping_discount` của giỏ/báo giá.
| Đặc tả: docs/05-plugin/specs/free-shipping-progress.md.
*/

function freeShippingOver(int $minimum): void
{
    config(['vani.shipping-flat-rate.fee' => 30_000]);
    $promotion = C::promotion(['name' => 'Freeship từ 500k', 'action_type' => 'free_shipping', 'action_config' => []]);
    T::seed(fn () => $promotion->rules()->create(['rule_type' => 'min_order_subtotal', 'config' => ['min_subtotal' => $minimum]]));
}

it('tiến độ freeship: giỏ và báo giá có gợi ý suýt đạt; trang giỏ và thanh toán hiện thanh; đạt thì phí giao 0', function () {
    ['s' => $variant] = C::store(); // 300.000 ₫
    installPromotionRules();
    freeShippingOver(500_000);

    $this->post('/gio-hang', ['variant_id' => $variant->id]);
    $this->get('/gio-hang')->assertOk()->assertSee('Hãy thêm 200.000 ₫ để được miễn phí vận chuyển')->assertSee('aria-valuenow="60"', false);
    $checkout = $this->get('/thanh-toan')->assertOk()->assertSee('Hãy thêm 200.000 ₫ để được miễn phí vận chuyển')->getContent();
    expect(strpos($checkout, 'data-vani-free-shipping'))->toBeLessThan(strpos($checkout, __('theme::checkout.contact')));

    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    $this->getJson("/api/storefront/v1/carts/{$cart}", $headers)->assertOk()
        ->assertJsonPath('data.promotion_hints.0.name', 'Freeship từ 500k')
        ->assertJsonPath('data.promotion_hints.0.target', 'shipping')
        ->assertJsonPath('data.promotion_hints.0.shortfall.amount', 200_000)
        ->assertJsonPath('data.shipping_discount.amount', 0);

    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    $this->getJson("/api/storefront/v1/carts/{$cart}", $headers)->assertJsonPath('data.promotion_hints', [])->assertJsonPath('data.shipping_discount.amount', 30_000);
    $this->postJson("/api/storefront/v1/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()
        ->assertJsonPath('data.shipping_fee.amount', 0)
        ->assertJsonPath('data.shipping_discount.amount', 30_000)
        ->assertJsonPath('data.promotion_hints', []);

    $this->post('/gio-hang', ['variant_id' => $variant->id]);
    $this->get('/gio-hang')->assertSee('Tuyệt vời! Đơn hàng của bạn đã được miễn phí vận chuyển')->assertSee('aria-valuenow="100"', false);
});

it('tiến độ freeship: giảm giá làm tiền hàng tụt dưới ngưỡng → thanh và phí giao cùng đổi', function () {
    ['s' => $variant] = C::store();
    installPromotionRules();
    freeShippingOver(500_000);
    C::promotion(['name' => 'Giảm 20%', 'action_config' => ['basis_points' => 2000]], ['GIAM20' => null]);
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 2], $headers)->assertOk();
    $this->putJson("/api/storefront/v1/carts/{$cart}/vouchers", ['voucher_codes' => ['GIAM20']], $headers)->assertOk();

    // 600.000 − 20% = 480.000 < 500.000 (mặc định tính sau giảm) → còn thiếu 20.000, phí giao 30.000.
    $this->postJson("/api/storefront/v1/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()
        ->assertJsonPath('data.shipping_fee.amount', 30_000)
        ->assertJsonPath('data.promotion_hints.0.shortfall.amount', 20_000)
        ->assertJsonPath('data.shipping_discount.amount', 0);
});

it('tiến độ freeship: tắt, không có khuyến mãi freeship, hoặc tắt theo trang → không có thanh', function () {
    ['s' => $variant] = C::store();
    installPromotionRules();
    $this->post('/gio-hang', ['variant_id' => $variant->id]);
    $this->get('/gio-hang')->assertOk()->assertDontSee('data-vani-free-shipping', false);

    freeShippingOver(500_000);
    $this->get('/gio-hang')->assertSee('data-vani-free-shipping', false);
    T::seed(fn () => app(Settings::class)->set('vani.promotion-rules', 'progress_on_cart', false));
    $this->get('/gio-hang')->assertDontSee('data-vani-free-shipping', false);
    $this->get('/thanh-toan')->assertSee('data-vani-free-shipping', false);
    T::seed(fn () => app(Settings::class)->set('vani.promotion-rules', 'progress_enabled', false));
    $this->get('/thanh-toan')->assertDontSee('data-vani-free-shipping', false);
});

it('tiến độ freeship: cấu hình — thông báo phải có {amount}, màu đúng #rrggbb', function () {
    ['s' => $variant] = C::store();
    installPromotionRules();
    freeShippingOver(500_000);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.manage'])->create(), 'staff');

    $this->put('/admin/settings', ['namespace' => 'vani.promotion-rules', 'values' => ['progress_message_pending.vi' => 'Mua thêm nhé']])->assertSessionHasErrors('values.progress_message_pending.vi');
    $this->put('/admin/settings', ['namespace' => 'vani.promotion-rules', 'values' => ['progress_color' => 'xanh']])->assertSessionHasErrors('values.progress_color');
    $this->put('/admin/settings', ['namespace' => 'vani.promotion-rules', 'values' => ['progress_message_pending.vi' => 'Còn {amount} là freeship', 'progress_color' => '#fd560f']])->assertSessionHasNoErrors();

    $this->post('/gio-hang', ['variant_id' => $variant->id]);
    $this->get('/gio-hang')->assertSee('Còn 200.000 ₫ là freeship')->assertSee('background-color: #fd560f', false);
});

it('free_shipping giảm tối đa max_discount (0.5.6); max_discount sai bị từ chối', function () {
    installPromotionRules();
    $action = app(PromotionRegistry::class)->actions()['free_shipping'];
    $context = new PromotionContext(null, 'VND', [makeLine(1, null, 12, 1, 100_000)], [], now()->getTimestamp(), shipping: new PromotionShipping('standard', Money::vnd(30_000)));

    expect($action->applyToShipping($context, Money::vnd(30_000), ['max_discount' => 20_000])->amount)->toBe(20_000)
        ->and($action->applyToShipping($context, Money::vnd(30_000), ['max_discount' => 50_000])->amount)->toBe(30_000)
        ->and($action->applyToShipping($context, Money::vnd(30_000), [])->amount)->toBe(30_000)
        ->and($action->validateConfig(['max_discount' => 0]))->not->toBe([])
        ->and($action->validateConfig(['max_discount' => 15_000]))->toBe([]);
});

it('tiến độ freeship trên API (G52): giỏ và báo giá cùng dữ liệu với Blade, theo công tắc và câu chữ Admin', function () {
    ['s' => $variant] = C::store();
    installPromotionRules();
    freeShippingOver(500_000);
    $set = fn (string $key, mixed $value) => T::seed(fn () => app(Settings::class)->set('vani.promotion-rules', $key, $value));
    $set('progress_message_pending.vi', 'Còn {amount} là freeship');
    $set('progress_color', '#fd560f');
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $url = '/api/storefront/v1/carts/'.$created->json('data.id');
    $this->postJson("{$url}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    $cart = fn () => $this->getJson($url, $headers)->assertOk()->json('data')['extensions']['vani.promotion-rules']['free_shipping_progress'] ?? null;
    $quote = fn () => $this->postJson(str_replace('carts', 'checkout', $url).'/quote', C::orderPayload(), $headers)->assertOk()->assertJsonMissingPath('data.id')->json('data')['extensions']['vani.promotion-rules']['free_shipping_progress'] ?? null;

    expect($cart())->toMatchArray(['percent' => 60, 'achieved' => false, 'message' => 'Còn 200.000 ₫ là freeship', 'color' => '#fd560f'])
        ->and($cart()['remaining']['amount'])->toBe(200_000)
        ->and($quote())->toBe($cart());

    $set('progress_on_cart', false);
    expect($cart())->toBeNull()->and($quote())->not->toBeNull();
    $set('progress_enabled', false);
    expect($quote())->toBeNull();
});
