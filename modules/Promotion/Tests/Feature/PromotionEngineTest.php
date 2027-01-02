<?php

use Illuminate\Support\Facades\DB;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Pricing\Application\PriceListWorkspace;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Promotion\Application\PromotionRegistry;
use Modules\Promotion\Contracts\Data\Eligibility;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\Data\PromotionHint;
use Modules\Promotion\Contracts\Data\PromotionLine;
use Modules\Promotion\Contracts\PromotionEngine;
use Modules\Promotion\Contracts\PromotionRule;
use Modules\Promotion\Contracts\PromotionUnavailable;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Promotion\Persistence\Models\PromotionRuleRecord;
use Modules\Promotion\Tests\Fixtures\MinSubtotalFixtureRule;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Context\ReadOnlyRequest;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    ['brand' => $this->brand, 's' => $this->s, 'm' => $this->m] = C::store();
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    $this->engine = app(PromotionEngine::class);
    $this->context = fn (array $codes = []) => new PromotionContext(null, 'VND', [
        new PromotionLine($this->s->id, $this->brand->id, $this->s->product_id, 1, Money::vnd(300_000), Money::vnd(300_000)),
        new PromotionLine($this->m->id, $this->brand->id, $this->m->product_id, 2, Money::vnd(200_000), Money::vnd(400_000)),
    ], $codes, now()->getTimestamp());
});

it('áp khuyến mãi tự động và voucher, cộng dồn theo priority trên số tiền còn lại', function () {
    C::promotion(['name' => 'Tự động 10%', 'requires_voucher' => false, 'priority' => 10]);
    C::promotion(['name' => 'Voucher 50k', 'action_type' => 'amount_off', 'action_config' => ['amount' => 70_000]], ['GIAM50' => 5]);

    $result = $this->engine->evaluate(($this->context)(['giam50 ']));

    expect(collect($result->applied)->pluck('name')->all())->toBe(['Tự động 10%', 'Voucher 50k'])
        ->and($result->applied[0]->total->amount)->toBe(70_000)
        ->and($result->applied[1]->voucherCode)->toBe('GIAM50')
        ->and($result->applied[1]->total->amount)->toBe(70_000)
        ->and($result->discountByLine())->toBe([$this->s->id => 30_000 + 30_000, $this->m->id => 40_000 + 40_000])
        ->and($result->rejectedVouchers)->toBe([]);
});

it('độc quyền: priority cao nhất thắng và dừng; bị bỏ qua nếu đã có khuyến mãi khác', function () {
    C::promotion(['name' => 'Độc quyền 30%', 'stacking' => 'exclusive', 'priority' => 20, 'requires_voucher' => false, 'action_config' => ['basis_points' => 3000]]);
    C::promotion(['name' => 'Cộng dồn 10%', 'priority' => 10, 'requires_voucher' => false]);

    expect(collect($this->engine->evaluate(($this->context)())->applied)->pluck('name')->all())->toBe(['Độc quyền 30%']);

    DB::table('promotions')->where('name', 'Độc quyền 30%')->update(['priority' => 5]);
    expect(collect($this->engine->evaluate(($this->context)())->applied)->pluck('name')->all())->toBe(['Cộng dồn 10%']);
});

it('khuyến mãi của mã và khuyến mãi tự động xét chung một thứ tự: priority cao trước, bằng nhau thì tạo trước đi trước', function () {
    C::promotion(['name' => 'Mã, tạo trước', 'priority' => 5], ['TRUOC' => null]);
    C::promotion(['name' => 'Tự động, cùng priority', 'requires_voucher' => false, 'priority' => 5]);
    C::promotion(['name' => 'Tự động, priority cao', 'requires_voucher' => false, 'priority' => 20]);
    // Không bắt buộc mã nhưng có mã: vừa là khuyến mãi tự động vừa là khuyến mãi của mã — chỉ áp một lần.
    C::promotion(['name' => 'Vừa tự động vừa có mã', 'requires_voucher' => false, 'priority' => 30, 'action_type' => 'amount_off', 'action_config' => ['amount' => 7_000]], ['CAHAI' => null]);

    expect(collect($this->engine->evaluate(($this->context)(['TRUOC']))->applied)->pluck('name')->all())
        ->toBe(['Vừa tự động vừa có mã', 'Tự động, priority cao', 'Mã, tạo trước', 'Tự động, cùng priority'])
        ->and(collect($this->engine->evaluate(($this->context)(['CAHAI']))->applied)->pluck('voucherCode', 'name')->all())
        ->toBe(['Vừa tự động vừa có mã' => 'CAHAI', 'Tự động, priority cao' => null, 'Tự động, cùng priority' => null]);
});

it('chỉ nạp khuyến mãi đang trong thời gian chạy; biên: đúng giờ bắt đầu thì chạy, đúng giờ kết thúc thì dừng', function () {
    $this->freezeSecond();
    C::promotion(['name' => 'Vừa bắt đầu', 'requires_voucher' => false, 'starts_at' => now()]);
    C::promotion(['name' => 'Vừa kết thúc', 'requires_voucher' => false, 'ends_at' => now()]);
    C::promotion(['name' => 'Đã kết thúc', 'requires_voucher' => false, 'ends_at' => now()->subMonth()]);
    C::promotion(['name' => 'Sắp chạy', 'requires_voucher' => false, 'starts_at' => now()->addDay()]);
    C::promotion(['name' => 'Cần mã, khách chưa nhập'], ['CHUANHAP' => null]);
    $loaded = [];
    Promotion::retrieved(function (Promotion $promotion) use (&$loaded): void {
        $loaded[] = $promotion->name;
    });

    $applied = collect($this->engine->evaluate(($this->context)())->applied)->pluck('name')->all();
    $inReadOnlyRequest = app(ReadOnlyRequest::class)->run(fn (): array => collect($this->engine->evaluate(($this->context)())->applied)->pluck('name')->all());

    expect($applied)->toBe(['Vừa bắt đầu'])
        ->and($inReadOnlyRequest)->toBe(['Vừa bắt đầu'])
        ->and($loaded)->toBe(['Vừa bắt đầu', 'Vừa bắt đầu']);
});

it('ví mã trong request chỉ đọc: tính thử thêm mã không thêm truy vấn', function () {
    $this->freezeSecond();
    $codes = ['VI1', 'VI2', 'VI3'];
    foreach ($codes as $code) {
        $promotion = C::promotion(['name' => $code], [$code => null]);
        $promotion->rules()->create(['rule_type' => 'fixture_min_subtotal', 'config' => ['min' => 1]]);
    }
    app(Extensions::class)->tag([MinSubtotalFixtureRule::class], PromotionRegistry::RULES_TAG);
    $try = fn (string $code): array => collect($this->engine->evaluate(new PromotionContext(null, 'VND', ($this->context)()->lines, [$code], now()->getTimestamp(),
        [PromotionContext::VOUCHER_LOOKAHEAD => $codes]))->applied)->pluck('name')->all();

    app(ReadOnlyRequest::class)->run(function () use ($try): void {
        expect($try('VI1'))->toBe(['VI1']);
        DB::enableQueryLog();
        expect($try('VI2'))->toBe(['VI2'])->and($try('VI3'))->toBe(['VI3'])->and(DB::getQueryLog())->toBe([]);
    });
});

it('mã không dùng chung khách nhập: giảm nhiều hơn khuyến mãi đang áp thì thay thế, ít hơn thì từ chối not_combinable', function () {
    C::promotion(['name' => 'Tự động 10%', 'requires_voucher' => false, 'priority' => 10]);
    C::promotion(['name' => 'Mã 25%', 'stacking' => 'exclusive', 'priority' => 0, 'action_config' => ['basis_points' => 2500]], ['VIP25' => null]);
    C::promotion(['name' => 'Mã 5%', 'stacking' => 'exclusive', 'priority' => 0, 'action_config' => ['basis_points' => 500]], ['NHO5' => null]);

    $better = $this->engine->evaluate(($this->context)(['VIP25']));
    expect(collect($better->applied)->pluck('name')->all())->toBe(['Mã 25%'])
        ->and($better->applied[0]->total->amount)->toBe(175_000)
        ->and($better->rejectedVouchers)->toBe([]);

    $worse = $this->engine->evaluate(($this->context)(['NHO5']));
    expect(collect($worse->applied)->pluck('name')->all())->toBe(['Tự động 10%'])
        ->and(collect($worse->rejectedVouchers)->pluck('reason', 'code')->all())->toBe(['NHO5' => 'not_combinable']);

    // Mã cộng dồn nhập sau khuyến mãi độc quyền đang áp: không áp, lý do not_combinable.
    C::promotion(['name' => 'Độc quyền 30%', 'stacking' => 'exclusive', 'priority' => 20, 'requires_voucher' => false, 'action_config' => ['basis_points' => 3000]]);
    C::promotion(['name' => 'Mã cộng dồn', 'priority' => 5, 'action_config' => ['basis_points' => 500]], ['CONG5' => null]);
    expect(collect($this->engine->evaluate(($this->context)(['CONG5']))->rejectedVouchers)->pluck('reason', 'code')->all())->toBe(['CONG5' => 'not_combinable']);
});

it('không giảm quá giá sàn 50% mỗi dòng', function () {
    C::promotion(['name' => '40%', 'requires_voucher' => false, 'priority' => 2, 'action_config' => ['basis_points' => 4000]]);
    C::promotion(['name' => '30%', 'requires_voucher' => false, 'priority' => 1, 'action_config' => ['basis_points' => 3000]]);

    expect($this->engine->evaluate(($this->context)())->discountByLine())->toBe([$this->s->id => 150_000, $this->m->id => 200_000]);
});

it('mức giảm tối đa theo Admin → Cài đặt → Bán hàng & thuế (%, đọc lúc dùng)', function () {
    C::promotion(['name' => '40%', 'requires_voucher' => false, 'priority' => 2, 'action_config' => ['basis_points' => 4000]]);
    C::promotion(['name' => '30%', 'requires_voucher' => false, 'priority' => 1, 'action_config' => ['basis_points' => 3000]]);
    app(Settings::class)->set('core', 'pricing.max_discount_percent', 30);

    expect(app(PromotionEngine::class)->evaluate(($this->context)())->discountByLine())->toBe([$this->s->id => 90_000, $this->m->id => 120_000])
        ->and(app(PriceListWorkspace::class)->capBasisPoints())->toBe(3000);
});

it('gợi ý suýt đạt (0.5.193): khuyến mãi tự động thiếu tiền có hint; cần mã, đã áp hoặc không thiếu tiền thì không', function () {
    app(Extensions::class)->tag([MinSubtotalFixtureRule::class], PromotionRule::TAG);
    $rule = fn (Promotion $promotion, int $min) => PromotionRuleRecord::query()->create(['promotion_id' => $promotion->id, 'rule_type' => 'fixture_min_subtotal', 'config' => ['min' => $min]]);
    $rule(C::promotion(['name' => 'Từ 1 triệu', 'requires_voucher' => false]), 1_000_000);
    $rule(C::promotion(['name' => 'Từ 900k', 'requires_voucher' => false]), 900_000);
    $rule(C::promotion(['name' => 'Đã đạt', 'requires_voucher' => false]), 700_000);
    $rule(C::promotion(['name' => 'Cần mã'], ['TU2TR' => null]), 2_000_000);

    $result = app(PromotionEngine::class)->evaluate(($this->context)()); // tạm tính 700.000

    expect(collect($result->hints)->map(fn (PromotionHint $hint) => [$hint->name, $hint->target, $hint->shortfall->amount])->all())
        ->toBe([['Từ 1 triệu', 'merchandise', 300_000], ['Từ 900k', 'merchandise', 200_000]])
        ->and($result->hints[0]->message)->toBe('Mua thêm 300000đ để dùng mã')
        ->and($result->nearestHint(PromotionHint::TARGET_MERCHANDISE)?->name)->toBe('Từ 900k')
        ->and($result->nearestHint(PromotionHint::TARGET_SHIPPING))->toBeNull()
        ->and(collect($result->applied)->pluck('name')->all())->toBe(['Đã đạt']);
});

it('báo lý do voucher không áp được', function () {
    C::promotion([], ['HETLUOT' => 1]);
    DB::table('vouchers')->where('code', 'HETLUOT')->update(['used_count' => 1]);
    C::promotion(['ends_at' => now()->subDay()], ['HETHAN' => null]);

    $reasons = collect($this->engine->evaluate(($this->context)(['KHONGCO', 'HETLUOT', 'HETHAN']))->rejectedVouchers)->pluck('reason', 'code')->all();

    expect($reasons)->toBe(['KHONGCO' => 'not_found', 'HETLUOT' => 'exhausted', 'HETHAN' => 'not_active']);
});

it('rule của plugin lọc dòng đủ điều kiện; rule chưa đăng ký thì bỏ qua khuyến mãi', function () {
    $promotion = C::promotion(['requires_voucher' => false]);
    PromotionRuleRecord::query()->create(['promotion_id' => $promotion->id, 'rule_type' => 'only_variant', 'config' => ['variant_id' => $this->m->id]]);

    expect($this->engine->evaluate(($this->context)())->applied)->toBe([]);

    app()->instance('test.only_variant', new class implements PromotionRule
    {
        public function type(): string
        {
            return 'only_variant';
        }

        public function label(): string
        {
            return 'Chỉ một variant';
        }

        public function validateConfig(array $config): array
        {
            return isset($config['variant_id']) ? [] : ['Thiếu variant_id.'];
        }

        public function evaluate(PromotionContext $context, array $config, Eligibility $candidates): Eligibility
        {
            return new Eligibility(array_values(array_filter($candidates->keys, fn (int $key) => $key === $config['variant_id'])));
        }
    });
    app(Extensions::class)->tag(['test.only_variant'], PromotionRegistry::RULES_TAG);

    expect(app(PromotionEngine::class)->evaluate(($this->context)())->discountByLine())->toBe([$this->m->id => 40_000]);
});

it('ghi nhận sử dụng có điều kiện: hết lượt thì ném lỗi; hoàn lượt idempotent', function () {
    $promotion = C::promotion(['usage_limit' => 5], ['MOTLAN' => 1]);
    $result = $this->engine->evaluate(($this->context)(['MOTLAN']));

    DB::transaction(fn () => $this->engine->recordUsage(1001, null, 'VND', $result));
    expect(fn () => DB::transaction(fn () => $this->engine->recordUsage(1002, null, 'VND', $result)))
        ->toThrow(PromotionUnavailable::class);

    expect(DB::table('vouchers')->where('code', 'MOTLAN')->value('used_count'))->toEqual(1)
        ->and($promotion->fresh()->usage_count)->toBe(1)
        ->and($promotion->fresh()->budget_used_amount)->toBe(70_000);

    $this->engine->revertUsage(1001);
    $this->engine->revertUsage(1001);

    expect(DB::table('vouchers')->where('code', 'MOTLAN')->value('used_count'))->toEqual(0)
        ->and($promotion->fresh()->usage_count)->toBe(0)
        ->and($promotion->fresh()->budget_used_amount)->toBe(0)
        ->and(DB::table('promotion_usages')->where('order_id', 1001)->value('status'))->toBe('reverted');
});

it('đặt hàng và huỷ đơn khoá mã trước, khuyến mãi sau: cùng thứ tự nên không deadlock nhau', function () {
    C::promotion([], ['CHUNG' => 10]);
    $result = $this->engine->evaluate(($this->context)(['CHUNG']));
    $locked = function (Closure $operation): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        DB::transaction($operation);
        preg_match_all('/update ["`](vouchers|promotions)["`]/', implode("\n", array_column(DB::getQueryLog(), 'query')), $matches);
        DB::disableQueryLog();

        return $matches[1];
    };

    expect($locked(fn () => $this->engine->recordUsage(1001, null, 'VND', $result)))->toBe(['vouchers', 'promotions'])
        ->and($locked(fn () => $this->engine->revertUsage(1001)))->toBe(['vouchers', 'promotions']);
});

it('phân biệt giảm theo số lượng sản phẩm và giảm một lần trên cả đơn', function (string $type, array $config, array $expected) {
    C::promotion(['action_type' => $type, 'action_config' => $config]);
    $context = new PromotionContext(null, 'VND', [
        new PromotionLine(1, null, 10, 3, Money::vnd(1001), Money::vnd(3003)),
        new PromotionLine(2, null, 11, 1, Money::vnd(1001), Money::vnd(1001)),
    ], [], now()->getTimestamp());

    expect($this->engine->evaluate($context)->discountByLine())->toBe($expected);
})->with([
    'amount per unit' => ['amount_off_product', ['amount' => 100], [1 => 300, 2 => 100]],
    'amount per order' => ['amount_off_order', ['amount' => 100], [1 => 75, 2 => 25]],
    'percentage rounded per line' => ['percent_off_product', ['basis_points' => 1250], [1 => 375, 2 => 125]],
    'percentage rounded on the order' => ['percent_off_order', ['basis_points' => 1250], [1 => 376, 2 => 125]],
]);

it('chuyển phần giảm cấp đơn vượt giá sàn sang dòng còn dư địa', function () {
    C::promotion(['action_type' => 'amount_off_order', 'action_config' => ['amount' => 100_000]]);
    $context = new PromotionContext(null, 'VND', [
        new PromotionLine(1, null, 10, 1, Money::vnd(200_000), Money::vnd(200_000), compareAt: Money::vnd(400_000)),
        new PromotionLine(2, null, 11, 1, Money::vnd(300_000), Money::vnd(300_000)),
    ], [], now()->getTimestamp());

    expect($this->engine->evaluate($context)->discountByLine())->toBe([2 => 100_000]);
});

it('trần giảm chỉ lấy từ Admin → Cài đặt: đổi có hiệu lực ngay, để trống về mặc định của nước cửa hàng (VN 50%), giá trị ngoài 1–100 bị từ chối', function () {
    C::promotion(['requires_voucher' => false, 'action_config' => ['basis_points' => 8000]]); // 80% của 700.000đ
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.manage'])->create(), 'staff');
    $save = fn (mixed $percent) => $this->put('/admin/settings', ['namespace' => 'core', 'values' => [DiscountCap::SETTING => $percent]]);
    $discount = fn (): int => app(PromotionEngine::class)->evaluate(($this->context)())->applied[0]->total->amount;

    expect($discount())->toBe(350_000);
    $save(30)->assertSessionHasNoErrors();
    expect($discount())->toBe(210_000);
    $save(0)->assertSessionHasErrors();
    $save(101)->assertSessionHasErrors();
    expect($discount())->toBe(210_000);
    $save(null)->assertSessionHasNoErrors();
    expect($discount())->toBe(350_000);

    // Ghi thẳng giá trị hỏng (không qua form): về mặc định của Core (không giới hạn), không thành trần 1%.
    app(Settings::class)->set('core', DiscountCap::SETTING, 0);
    expect($discount())->toBe(560_000);
});
