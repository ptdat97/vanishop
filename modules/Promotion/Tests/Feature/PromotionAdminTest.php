<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Promotion\Application\PromotionRegistry;
use Modules\Promotion\Contracts\Data\Eligibility;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\PromotionRule;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Promotion\Persistence\Models\Voucher;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Catalog/Tests/Feature/CatalogTestHelpers.php';

/**
 * Rule giả cho test Admin: minh hoạ một rule do plugin cung cấp (đăng ký qua Extensions::tag).
 */
final class MinQuantityTestRule implements PromotionRule
{
    public function type(): string
    {
        return 'test.min_quantity';
    }

    public function label(): string
    {
        return 'Số lượng tối thiểu';
    }

    public function validateConfig(array $config): array
    {
        $quantity = $config['quantity'] ?? null;

        return is_int($quantity) && $quantity > 0 ? [] : ['Số lượng phải là số nguyên dương.'];
    }

    public function evaluate(PromotionContext $context, array $config, Eligibility $candidates): Eligibility
    {
        $quantity = array_sum(array_map(fn (int $key): int => $context->line($key)?->quantity ?? 0, $candidates->keys));

        return $quantity >= (int) ($config['quantity'] ?? 0) ? $candidates : Eligibility::none();
    }
}

beforeEach(function () {
    $this->brand = Brand::factory()->create(['slug' => 'lumiere']);
    $this->other = Brand::factory()->create(['slug' => 'urbanx']);
    $this->actingAs(T::staff(['admin.access', 'promotion.view', 'promotion.manage']), 'staff');
    $this->base = '/admin/promotion/promotions';
});

function promotionPayload(array $overrides = []): array
{
    return array_replace(['name' => 'Giảm 15%', 'status' => 'active', 'priority' => 0, 'stacking' => 'combinable', 'requires_voucher' => true,
        'action_type' => 'percent_off_product', 'action_config' => ['basis_points' => 1500], 'usage_limit' => null, 'budget_amount' => null], $overrides);
}

it('tạo, sửa khuyến mãi với optimistic lock và audit', function () {
    $this->post($this->base, promotionPayload())->assertSessionHasNoErrors();
    $promotion = T::seed(fn () => Promotion::query()->sole());

    $this->get("{$this->base}/{$promotion->id}/edit")->assertInertia(fn (Assert $page) => $page->component('Promotion::Promotions/Form')
        ->where('promotion.action_config.basis_points', 1500)
        ->where('actions', fn (mixed $actions): bool => $actions->pluck('type')->all() === [
            'percent_off_order', 'amount_off_order', 'percent_off_product', 'amount_off_product', 'amount_off',
        ]));

    $this->put("{$this->base}/{$promotion->id}", promotionPayload(['action_type' => 'amount_off', 'action_config' => ['amount' => 50_000], 'lock_version' => 0]))->assertSessionHasNoErrors();
    $this->put("{$this->base}/{$promotion->id}", promotionPayload(['lock_version' => 0]))->assertSessionHasErrors('lock_version');

    expect($promotion->fresh()->action_config)->toBe(['amount' => 50_000])
        ->and(AuditLog::query()->where('action', 'like', 'promotion.%')->count())->toBe(2);
});

it('form nhận trần giảm của cửa hàng để cảnh báo mức giảm vượt trần', function (?int $setting, int $cap) {
    if ($setting !== null) {
        app(Settings::class)->set('core', DiscountCap::SETTING, $setting);
    }

    $this->get("{$this->base}/create")->assertInertia(fn (Assert $page) => $page->where('discountCapPercent', $cap)->where('actions.0.shipping', false));
})->with(['mặc định' => [null, 50], 'Admin đặt 70%' => [70, 70]]);

it('từ chối cấu hình giảm giá sai và loại chưa đăng ký', function () {
    $this->post($this->base, promotionPayload(['action_config' => ['basis_points' => 0]]))->assertSessionHasErrors('action_config');
    $this->post($this->base, promotionPayload(['action_type' => 'khong_co']))->assertSessionHasErrors('action_config');
});

it('lưu lượt dùng mỗi khách và mức giảm tối đa của giảm %; từ chối mức giảm tối đa không dương', function () {
    $this->post($this->base, promotionPayload(['usage_limit_per_customer' => 1, 'action_config' => ['basis_points' => 1000, 'max_amount' => 50_000]]))->assertSessionHasNoErrors();
    $this->post($this->base, promotionPayload(['action_config' => ['basis_points' => 1000, 'max_amount' => 0]]))->assertSessionHasErrors('action_config');

    $promotion = T::seed(fn () => Promotion::query()->sole());
    expect($promotion->usage_limit_per_customer)->toBe(1)
        ->and($promotion->action_config)->toEqual(['basis_points' => 1000, 'max_amount' => 50_000]);
});

it('tạo voucher cụ thể và sinh hàng loạt, mã duy nhất', function () {
    $this->post($this->base, promotionPayload());
    $promotion = T::seed(fn () => Promotion::query()->sole());

    $this->post("{$this->base}/{$promotion->id}/vouchers", ['code' => 'sale10', 'usage_limit' => 100])->assertSessionHasNoErrors();
    $this->post("{$this->base}/{$promotion->id}/vouchers", ['prefix' => 'LM', 'count' => 25, 'usage_limit' => 1])->assertSessionHasNoErrors();
    $this->post("{$this->base}/{$promotion->id}/vouchers", ['code' => 'SALE10'])->assertSessionHasErrors('code');

    $codes = Voucher::query()->pluck('code');
    expect($codes)->toHaveCount(26)->and($codes)->toContain('SALE10')
        ->and($codes->filter(fn (mixed $code) => str_starts_with($code, 'LM') && strlen($code) === 10))->toHaveCount(25);
});

it('form khuyến mãi: voucher phân trang 50 mã/trang, tìm theo mã (không phân biệt hoa thường, ký tự % là chữ thường) — L32', function () {
    $this->post($this->base, promotionPayload());
    $promotion = T::seed(fn () => Promotion::query()->sole());
    $this->post("{$this->base}/{$promotion->id}/vouchers", ['prefix' => 'VIP', 'count' => 120, 'usage_limit' => 1])->assertSessionHasNoErrors();
    $this->post("{$this->base}/{$promotion->id}/vouchers", ['code' => 'TET2027', 'usage_limit' => 5])->assertSessionHasNoErrors();
    $edit = "{$this->base}/{$promotion->id}/edit";

    $this->get($edit)->assertInertia(fn (Assert $page) => $page
        ->where('vouchersTotal', 121)
        ->has('vouchers', 50)
        ->where('vouchers.0.code', 'TET2027')
        ->where('voucherPagination', ['page' => 1, 'last_page' => 3, 'from' => 1, 'to' => 50, 'total' => 121, 'per_page' => 50]));
    $this->get("{$edit}?voucher_page=3")->assertInertia(fn (Assert $page) => $page->has('vouchers', 21)->where('voucherPagination.page', 3));

    $this->get("{$edit}?voucher_q=tet20")->assertInertia(fn (Assert $page) => $page
        ->has('vouchers', 1)->where('vouchers.0.code', 'TET2027')->where('voucherFilters.q', 'tet20')->where('voucherPagination.total', 1));
    $this->get("{$edit}?voucher_q=%25")->assertInertia(fn (Assert $page) => $page->has('vouchers', 0));
});

it('lưu và xoá điều kiện của plugin, từ chối loại chưa đăng ký hoặc config sai', function () {
    app(Extensions::class)->tag([MinQuantityTestRule::class], PromotionRegistry::RULES_TAG);

    $this->post($this->base, promotionPayload(['rules' => [['type' => 'test.min_quantity', 'config' => ['quantity' => 3]]]]))->assertSessionHasNoErrors();

    $promotion = T::seed(fn () => Promotion::query()->sole());
    expect($promotion->rules()->pluck('rule_type')->all())->toBe(['test.min_quantity'])
        ->and($promotion->rules()->sole()->config)->toBe(['quantity' => 3]);

    $this->put("{$this->base}/{$promotion->id}", promotionPayload(['lock_version' => 0, 'rules' => []]))->assertSessionHasNoErrors();
    expect($promotion->rules()->count())->toBe(0);

    $this->post($this->base, promotionPayload(['rules' => [['type' => 'test.unknown', 'config' => []]]]))->assertSessionHasErrors('rules.0.type');
    $this->post($this->base, promotionPayload(['rules' => [['type' => 'test.min_quantity', 'config' => ['quantity' => 0]]]]))->assertSessionHasErrors('rules.0.config');
});

it('kiểm tra quyền', function () {

    $this->actingAs(T::staff(['admin.access', 'promotion.view']), 'staff');
    $this->get($this->base)->assertOk();
    $this->post($this->base, promotionPayload())->assertForbidden();
});

it('danh sách khuyến mãi phân trang 30/50/100 dòng và tìm theo tên hoặc đầu mã giảm giá, giữ điều kiện khi chuyển trang', function () {
    foreach (range(1, 31) as $i) {
        Promotion::query()->create([...promotionPayload(['name' => "Giảm đợt {$i}"])]);
    }
    $vip = Promotion::query()->create([...promotionPayload(['name' => 'Khách thân thiết 10%'])]);
    $vip->vouchers()->create(['code' => 'VIP2026', 'status' => 'active']);

    $this->get($this->base)->assertInertia(fn (Assert $page) => $page->has('promotions', 30)
        ->where('promotions.0.id', $vip->id)->where('pagination.total', 32)->where('pagination.last', 2));
    $this->get("{$this->base}?per_page=50")->assertInertia(fn (Assert $page) => $page->has('promotions', 32));
    $this->get("{$this->base}?per_page=7")->assertOk()->assertInertia(fn (Assert $page) => $page->where('pagination.per_page', 30));
    $this->get("{$this->base}?page=2&q=".rawurlencode('đợt'))->assertInertia(fn (Assert $page) => $page->has('promotions', 1)
        ->where('filters.q', 'đợt')->where('pagination.total', 31)->where('promotions.0.name', 'Giảm đợt 1'));
    $this->get("{$this->base}?q=vip20")->assertInertia(fn (Assert $page) => $page->has('promotions', 1)->where('promotions.0.id', $vip->id));
});

it('migration chuyển khuyến mãi percent_off đã lưu sang percent_off_product, giữ cấu hình và loại khác', function () {
    $old = Promotion::query()->create(promotionPayload(['action_type' => 'percent_off', 'action_config' => ['basis_points' => 1500, 'max_amount' => 50_000]]));
    $other = Promotion::query()->create(promotionPayload(['action_type' => 'amount_off', 'action_config' => ['amount' => 1_000]]));

    (require base_path('modules/Promotion/Persistence/Database/migrations/2026_12_12_000100_replace_percent_off_with_percent_off_product.php'))->up();

    expect($old->fresh()->only(['action_type', 'action_config']))->toEqual(['action_type' => 'percent_off_product', 'action_config' => ['basis_points' => 1500, 'max_amount' => 50_000]])
        ->and($other->fresh()->action_type)->toBe('amount_off');
});
