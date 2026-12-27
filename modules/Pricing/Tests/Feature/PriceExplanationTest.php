<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Customer\Persistence\Models\CustomerGroup;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/PricingTestHelpers.php';

/*
| Giải thích giá trong Admin: vì sao SKU đang có giá này, cùng PriceResolver với giỏ/checkout.
*/

beforeEach(function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'pricing.view']), 'staff');
    $this->dress = T::product(null, ['product_code' => 'DAM01', 'name' => 'Đầm lụa']);
    [$this->s, $this->m] = P::variants($this->dress, ['S', 'M']);
    P::priceList(['code' => 'base', 'name' => 'Giá niêm yết'], [$this->s->id => [300_000]]);
    P::priceList(['code' => 'sale-he', 'type' => 'sale', 'priority' => 10, 'name' => 'Sale hè'], [$this->s->id => [240_000, 300_000]]);
});

it('nêu bảng giá thắng, lý do, các bảng đã xét; SKU chưa có giá thì nói rõ', function () {
    $this->get('/admin/pricing/explain?q=DAM01')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Pricing::Explain/Index')
        ->where('pagination.total', 2)
        ->where('rows.0.sku', $this->s->sku)
        ->where('rows.0.price', '240.000 ₫')
        ->where('rows.0.compare_at', '300.000 ₫')
        ->where('rows.0.reason', __('pricing::texts.explain.reason.lowest_price', ['list' => 'Sale hè']))
        ->where('rows.0.candidates.0.name', 'Sale hè')
        ->where('rows.0.candidates.0.selected', true)
        ->where('rows.0.candidates.1.name', 'Giá niêm yết')
        ->where('rows.0.candidates.1.selected', false)
        ->where('rows.1.price', null)
        ->where('rows.1.reason', __('pricing::labels.explain.no_price')));
});

it('chọn nhóm khách thì xét thêm giá riêng của nhóm', function () {
    $group = CustomerGroup::query()->create(['code' => 'vip', 'name' => 'VIP']);
    P::priceList(['code' => 'gia-vip', 'type' => 'member', 'name' => 'Giá VIP'], [$this->s->id => [200_000]])->forceFill(['customer_group_id' => $group->id])->save();

    $this->get("/admin/pricing/explain?q={$this->s->sku}")->assertInertia(fn (Assert $page) => $page->where('rows.0.price', '240.000 ₫')->where('groups.0.label', 'VIP'));
    $this->get("/admin/pricing/explain?q={$this->s->sku}&group={$group->id}")->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.price', '200.000 ₫')->where('rows.0.candidates.0.name', 'Giá VIP'));
});

it('trang sản phẩm có link giải thích giá khi xem được giá; không có quyền thì không thấy link và không mở được', function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'pricing.view']), 'staff');
    $this->get("/admin/catalog/products/{$this->dress->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('priceExplainUrl', route('admin.pricing.explain', ['q' => 'DAM01'])));

    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage']), 'staff');
    $this->get("/admin/catalog/products/{$this->dress->id}/edit")->assertInertia(fn (Assert $page) => $page->where('priceExplainUrl', null));
    $this->get('/admin/pricing/explain')->assertForbidden();
});
