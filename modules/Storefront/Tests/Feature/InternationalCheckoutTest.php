<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\CustomerAddress;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Form địa chỉ theo nước giao (ADR-061 đợt 3c): checkout và sổ địa chỉ.
*/

beforeEach(function () {
    ['s' => $this->s] = C::store();
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    P::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$this->s->id => [1_999]]);
    $this->market = fn (array $countries = ['US', 'AU', 'HK']) => app(MarketSetup::class)->save('intl', $countries, true);
    $this->shipTo = fn (?string $country) => $this->withUnencryptedCookies($country === null ? [] : ['vani_ship_to' => $country]);
});

it('checkout giao tới Mỹ: ô thành phố, bang, mã bưu chính; tổng bằng USD; đúng nước được chọn', function () {
    ($this->market)();
    ($this->shipTo)('US')->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    $html = $this->get('/thanh-toan')->assertOk()->getContent();

    expect($html)->toContain('name="shipping_address[city]"')->toContain('name="shipping_address[region]"')->toContain('name="shipping_address[postal_code]"')
        ->not->toContain('name="shipping_address[province_code]"')->not->toContain('name="shipping_address[province_name]"')
        ->toMatch('/<option value="US" selected[^>]*>/')->toContain('19,99 $');
});

it('đổi nước ở checkout: giữ thông tin liên hệ, bỏ địa chỉ của nước cũ, giỏ tính lại', function () {
    ($this->market)();
    ($this->shipTo)('VN')->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);
    expect($this->get('/thanh-toan')->assertOk()->getContent())->toContain('300.000 ₫');

    // Trình duyệt ghi cookie nước mới rồi gửi form với action=quote.
    ($this->shipTo)('US')->post('/thanh-toan', ['action' => 'quote', 'contact' => ['full_name' => 'Lan Trần', 'phone' => '0901234567'],
        'shipping_address' => ['country_code' => 'VN', 'province_name' => 'Hà Nội', 'ward_name' => 'Ba Đình', 'street_line' => '1 Điện Biên Phủ']])->assertRedirect('/thanh-toan');
    $html = $this->get('/thanh-toan')->assertOk()->getContent();

    expect($html)->toContain('value="Lan Trần"')->not->toContain('1 Điện Biên Phủ')->toContain('19,99 $')->toContain('name="shipping_address[city]"');
});

it('thiếu bang và mã bưu chính ở nước cần: lỗi gắn đúng ô', function () {
    ($this->market)();
    ($this->shipTo)('US')->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    $this->post('/thanh-toan', ['idempotency_key' => 'khoa-1234567', 'expected_total' => 1_999, 'payment_method' => 'cod', 'contact' => ['full_name' => 'Lan', 'phone' => '+14155550100'],
        'shipping_address' => ['country_code' => 'US', 'street_line' => '1 Main St', 'city' => 'Springfield']])
        ->assertSessionHasErrors(['shipping_address.region', 'shipping_address.postal_code'])
        ->assertSessionDoesntHaveErrors(['shipping_address.city', 'contact.phone']);
});

it('sổ địa chỉ: lưu địa chỉ ở Mỹ; checkout chỉ điền và gợi ý địa chỉ của nước đang giao', function () {
    ($this->market)();
    H::fakeOtp();
    $this->post('/tai-khoan/dang-nhap', ['email' => H::account('0912345678')->email, 'password' => H::PASSWORD]);
    $us = ['full_name' => 'Lan', 'phone' => '+14155550100', 'country_code' => 'US', 'city' => 'Austin', 'region' => 'TX', 'postal_code' => '78701', 'street_line' => '1 Congress Ave'];

    $this->post('/tai-khoan/dia-chi', [...$us, 'postal_code' => ''])->assertSessionHasErrors('business');
    $this->post('/tai-khoan/dia-chi', $us)->assertRedirect('/tai-khoan/dia-chi');
    $address = CustomerAddress::query()->sole();
    expect($address)->country_code->toBe('US')->region->toBe('TX')->postal_code->toBe('78701');
    $this->get("/tai-khoan/dia-chi/{$address->id}/sua")->assertOk()->assertSee('value="Austin"', false)->assertSee('data-address-country', false);

    ($this->shipTo)('US')->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);
    $this->get('/thanh-toan')->assertOk()->assertSee('value="78701"', false);
    ($this->shipTo)('VN')->get('/thanh-toan')->assertOk()->assertDontSee('1 Congress Ave')->assertSee('data-province-select', false);
});

it('chỉ bán trong nước: checkout và sổ địa chỉ không hiện ô quốc gia', function () {
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    expect($this->get('/thanh-toan')->assertOk()->getContent())->not->toContain('shipping_address[country_code]')->not->toContain('shipping_address[city]');
});
