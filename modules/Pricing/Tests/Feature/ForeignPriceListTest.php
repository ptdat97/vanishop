<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Application\ForeignPriceRounding;
use Modules\Pricing\Application\PriceListFile;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\Currency;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

/*
| ADR-061 §3: mỗi tiền tệ một bảng giá niêm yết; giá ngoại tệ do nhân viên duyệt, gợi ý từ giá VND và tỷ giá.
*/

beforeEach(function () {
    app(MarketSetup::class)->save('intl', ['US'], false);
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    $this->actingAs(T::staff(['admin.access', 'pricing.view', 'pricing.manage']), 'staff');
    $this->base = '/admin/pricing/price-lists';
    [$this->s, $this->m] = P::variants(T::product(), ['S', 'M']);
    P::priceList(['code' => 'base'], [$this->s->id => [490_000], $this->m->id => [500_000]]);
    $this->create = fn (array $extra = []) => $this->post($this->base, ['name' => 'Giá USD', 'type' => 'base', 'currency_code' => 'USD', 'status' => 'active', ...$extra]);
    $this->amounts = fn (): array => Price::query()->join('price_lists', 'price_lists.id', '=', 'prices.price_list_id')->where('price_lists.code', 'base-usd')->orderBy('variant_id')->pluck('amount', 'variant_id')->all();
});

it('tạo một bảng niêm yết cho mỗi tiền tệ; bảng thứ hai và tiền tệ chưa mở bị từ chối', function () {
    ($this->create)()->assertSessionHasNoErrors();
    expect(PriceList::query()->where('code', 'base-usd')->sole()->only(['currency_code', 'priority']))->toBe(['currency_code' => 'USD', 'priority' => 0]);

    ($this->create)()->assertSessionHasErrors('type');
    ($this->create)(['currency_code' => null])->assertSessionHasErrors('type');
    app(MarketSetup::class)->save('intl', [], false);
    ($this->create)(['type' => 'sale'])->assertSessionHasErrors('currency_code');
});

it('gợi ý giá USD cho SKU chưa có: xem trước không ghi, áp thì ghi đúng cách làm tròn', function () {
    ($this->create)();
    $list = PriceList::query()->where('code', 'base-usd')->sole();
    $rule = ['scope' => 'missing', 'mode' => 'convert', 'value' => 10, 'round_to' => 1000, 'rounding' => 'charm'];

    $this->get("{$this->base}/{$list->id}/prices")->assertInertia(fn (Assert $page) => $page->where('missing', 2)->where('readOnly', false)
        ->where('money.currency', 'USD')->where('coreModes', ['fixed'])->where('bulkOptions.modes.0.code', 'convert'));

    // 490.000 ₫ × 1,1 ÷ 25.000 = 21,56 → 21,99; 500.000 ₫ → 22,00 → 21,99.
    $this->postJson("{$this->base}/{$list->id}/bulk/preview", $rule)->assertOk()
        ->assertJsonPath('data.rows.0.source', '490.000 ₫')->assertJsonPath('data.rows.0.new_amount', 2_199)->assertJsonPath('data.rows.0.list_amount', null);
    expect(($this->amounts)())->toBe([]);

    $this->post("{$this->base}/{$list->id}/bulk", [...$rule, 'value' => 0, 'rounding' => 'whole'])->assertSessionHasNoErrors();
    expect(($this->amounts)())->toBe([$this->s->id => 2_000, $this->m->id => 2_000]);
    $this->get("{$this->base}/{$list->id}/prices")->assertInertia(fn (Assert $page) => $page->where('missing', 0));
});

it('sửa giá trong ô được ở bảng USD, bảng niêm yết VND vẫn chỉ sửa ở sản phẩm', function () {
    ($this->create)();
    $usd = PriceList::query()->where('code', 'base-usd')->sole();
    $row = ['prices' => [['variant_id' => $this->s->id, 'amount' => 1_999, 'compare_at_amount' => 2_999]]];

    $this->put("{$this->base}/{$usd->id}/prices", $row)->assertSessionHasNoErrors();
    $this->put("{$this->base}/".PriceList::query()->where('code', 'base')->value('id').'/prices', $row)->assertSessionHasErrors('business');
    expect(($this->amounts)())->toBe([$this->s->id => 1_999]);
});

it('chưa có tỷ giá thì không gợi ý được; sale USD giảm theo giá niêm yết USD, không làm tròn 1.000', function () {
    ($this->create)();
    $usd = PriceList::query()->where('code', 'base-usd')->sole();
    DB::table('prices')->insert(['price_list_id' => $usd->id, 'variant_id' => $this->s->id, 'min_qty' => 1, 'amount' => 2_000, 'created_at' => now(), 'updated_at' => now()]);
    ($this->create)(['name' => 'Sale USD', 'type' => 'sale'])->assertSessionHasNoErrors();
    $sale = PriceList::query()->where('type', 'sale')->sole();

    $this->postJson("{$this->base}/{$sale->id}/bulk/preview", ['scope' => 'variants', 'variant_ids' => [$this->s->id], 'mode' => 'percent', 'value' => 15, 'round_to' => 1000])
        ->assertOk()->assertJsonPath('data.rows.0.list_amount', 2_000)->assertJsonPath('data.rows.0.new_amount', 1_700)->assertJsonPath('data.rows.0.percent', 15);

    DB::table('exchange_rates')->delete();
    $this->postJson("{$this->base}/{$usd->id}/bulk/preview", ['scope' => 'missing', 'mode' => 'convert', 'value' => 0, 'round_to' => 0])->assertJsonValidationErrorFor('mode');
});

it('nhập và xuất file bảng USD giữ phần lẻ', function () {
    ($this->create)();
    $usd = PriceList::query()->where('code', 'base-usd')->sole();
    $csv = "SKU,Giá,Giá gạch\n{$this->s->sku},19.99,\"1,234.50\"\n{$this->m->sku},\"24,5\",\n";
    $preview = $this->post("{$this->base}/{$usd->id}/import", ['file' => UploadedFile::fake()->createWithContent('gia.csv', $csv)])->assertSessionHasNoErrors();
    $this->post($preview->viewData('page')['props']['urls']['apply'])->assertSessionHasNoErrors();

    expect(($this->amounts)())->toBe([$this->s->id => 1_999, $this->m->id => 2_450])
        ->and(Price::query()->where('variant_id', $this->s->id)->where('price_list_id', $usd->id)->value('compare_at_amount'))->toBe(123_450);
    $rows = app(PriceListFile::class)->export($usd);
    expect(array_slice($rows[1], 3))->toBe(['19.99', '19.99', '1234.50']);

    $this->post("{$this->base}/{$usd->id}/import", ['text' => "SKU\tGiá\n{$this->s->sku}\t19.999.5\n"])->assertInertia(fn (Assert $page) => $page->where('preview.lines.0.status', 'invalid')->where('priceList.currency', 'USD')->where('urls.apply', null));
});

it('làm tròn giá theo số chữ số lẻ của tiền tệ; yên và won theo hàng trăm', function (string $currency, string $code, int $amount, int $expected) {
    expect((new ForeignPriceRounding($code, Currency::of($currency)))->round($amount))->toBe($expected);
})->with([['USD', 'charm', 1_934, 1_999], ['USD', 'whole', 1_934, 1_900], ['JPY', 'charm', 1_934, 1_999], ['JPY', 'whole', 1_987, 2_000], ['KRW', 'whole', 20, 100]]);
