<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Promotion\Application\PromotionUsageLedger;
use Modules\Promotion\Contracts\Data\AppliedPromotion;
use Modules\Promotion\Contracts\Data\ManagedPromotion;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\Data\PromotionLine;
use Modules\Promotion\Contracts\Data\PromotionResult;
use Modules\Promotion\Contracts\ManagedPromotions;
use Modules\Promotion\Contracts\PromotionEngine;
use Modules\Promotion\Contracts\PromotionUnavailable;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Khuyến mãi theo tiền tệ (ADR-061 đợt 3b): số tiền chỉ có nghĩa trong một tiền tệ, phần trăm dùng được mọi nơi.
*/

function promotionIn(?string $currency, array $attributes = [], array $vouchers = []): Promotion
{
    $promotion = C::promotion($attributes, $vouchers);
    T::seed(fn () => $promotion->update(['currency_code' => $currency]));

    return $promotion;
}

function evaluateIn(string $currency, array $codes = []): PromotionResult
{
    return app(PromotionEngine::class)->evaluate(new PromotionContext(null, $currency, [
        new PromotionLine(1, 1, 1, 1, Money::of(200_000, $currency), Money::of(200_000, $currency)),
    ], $codes, now()->getTimestamp()));
}

function promotionForm(array $overrides = []): array
{
    return array_replace(['name' => 'Giảm', 'status' => 'active', 'priority' => 0, 'stacking' => 'combinable', 'requires_voucher' => false,
        'action_type' => 'percent_off_order', 'action_config' => ['basis_points' => 1000]], $overrides);
}

it('khuyến mãi chỉ áp cho đơn bằng tiền tệ của nó; không ghi tiền tệ thì áp mọi nơi', function () {
    promotionIn('VND', ['name' => 'Bớt 50k', 'requires_voucher' => false, 'action_type' => 'amount_off', 'action_config' => ['amount' => 50_000]]);
    promotionIn('USD', ['name' => 'Bớt $5', 'requires_voucher' => false, 'action_type' => 'amount_off', 'action_config' => ['amount' => 500]]);
    promotionIn(null, ['name' => 'Mọi nơi 10%', 'requires_voucher' => false]);

    expect(collect(evaluateIn('VND')->applied)->pluck('name')->all())->toBe(['Bớt 50k', 'Mọi nơi 10%'])
        ->and(collect(evaluateIn('USD')->applied)->pluck('name')->all())->toBe(['Bớt $5', 'Mọi nơi 10%']);
});

it('mã sai tiền tệ bị từ chối kèm lý do và không giữ chỗ loại mã', function () {
    promotionIn('VND', ['action_type' => 'amount_off', 'action_config' => ['amount' => 50_000]], ['BOT50K' => null]);
    promotionIn('USD', ['action_type' => 'amount_off', 'action_config' => ['amount' => 500]], ['OFF5' => null]);

    $result = evaluateIn('USD', ['BOT50K', 'OFF5']);

    expect(collect($result->applied)->pluck('voucherCode')->all())->toBe(['OFF5'])
        ->and(collect($result->rejectedVouchers)->pluck('reason', 'code')->all())->toBe(['BOT50K' => 'currency_mismatch']);
});

it('ngân sách chỉ tính đơn cùng tiền tệ; đổi tiền tệ thì tính lại; trả lại đúng phần đã tính', function () {
    $promotion = promotionIn(null, ['requires_voucher' => false]);
    $ledger = app(PromotionUsageLedger::class);
    $used = fn (): array => array_values($promotion->fresh()->only(['usage_count', 'budget_used_amount']));
    $record = fn (int $orderId, int $amount, string $currency) => $ledger->record($orderId, null, $currency,
        new PromotionResult([new AppliedPromotion($promotion->id, null, null, 'Giảm', [1 => Money::of($amount, $currency)], Money::of($amount, $currency))], []));

    $record(1, 30_000, 'VND');
    $record(2, 700, 'USD');
    expect($used())->toBe([2, 30_000]);

    DB::table('promotions')->where('id', $promotion->id)->update(['currency_code' => 'USD']);
    $ledger->recountBudget($promotion->id);
    expect($used())->toBe([2, 700])
        ->and(fn () => $record(3, 30_000, 'VND'))->toThrow(PromotionUnavailable::class);

    $ledger->revert(1);
    expect($used())->toBe([1, 700]);
    $ledger->adjust(2, [$promotion->id => 200]);
    expect($used())->toBe([1, 200]);
    $ledger->revert(2);
    expect($used())->toBe([0, 0]);
});

it('Admin: có số tiền mà không chọn tiền tệ thì gắn tiền tệ cửa hàng; chỉ phần trăm thì để mọi tiền tệ', function (array $form, ?string $expected) {
    $this->actingAs(T::staff(['admin.access', 'promotion.view', 'promotion.manage']), 'staff');

    $this->post('/admin/promotion/promotions', promotionForm($form))->assertSessionHasNoErrors();

    expect(T::seed(fn () => Promotion::query()->sole())->currency_code)->toBe($expected);
})->with([
    'phần trăm' => [[], null],
    'phần trăm có mức tối đa' => [['action_config' => ['basis_points' => 1000, 'max_amount' => 50_000]], 'VND'],
    'phần trăm có ngân sách' => [['budget_amount' => 1_000_000], 'VND'],
    'số tiền' => [['action_type' => 'amount_off_order', 'action_config' => ['amount' => 50_000]], 'VND'],
]);

it('Admin: chọn được tiền tệ của thị trường đã cấu hình, từ chối tiền tệ khác', function () {
    $this->actingAs(T::staff(['admin.access', 'promotion.view', 'promotion.manage']), 'staff');
    $market = DB::table('markets')->where('is_default', false)->first();
    DB::table('markets')->where('id', $market->id)->update(['currency_code' => 'USD']);
    DB::table('market_countries')->insertOrIgnore(['market_id' => $market->id, 'country_code' => 'US']);
    cache()->flush();
    app()->forgetInstance(Markets::class);
    $amount = ['action_type' => 'amount_off_order', 'action_config' => ['amount' => 500]];

    $this->post('/admin/promotion/promotions', promotionForm([...$amount, 'currency_code' => 'EUR']))->assertSessionHasErrors('currency_code');
    $this->post('/admin/promotion/promotions', promotionForm([...$amount, 'currency_code' => 'USD']))->assertSessionHasNoErrors();

    $promotion = T::seed(fn () => Promotion::query()->sole());
    expect($promotion->currency_code)->toBe('USD');
    $this->get("/admin/promotion/promotions/{$promotion->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('currencies.0.code', 'VND')->where('currencies.1.code', 'USD')->where('currencies.1.money.exponent', 2));
});

it('khuyến mãi của plugin nhận tiền tệ do plugin nêu', function () {
    $id = app(ManagedPromotions::class)->sync('vani.test', 'a', new ManagedPromotion('A', true, 'amount_off', ['amount' => 500], currencyCode: 'USD'));

    expect(Promotion::query()->findOrFail($id)->currency_code)->toBe('USD');
});
