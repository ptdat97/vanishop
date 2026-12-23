<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/CatalogTestHelpers.php';
require_once __DIR__.'/../../../Pricing/Tests/Feature/PricingTestHelpers.php';

/*
| Xoá sản phẩm (một / hàng loạt), mọi trạng thái: chỉ khi chưa SKU nào phát sinh lịch sử (VariantUsage — đơn hàng, đổi trả,
| giỏ, tồn/giữ hàng, bảng giá ngoài niêm yết). Đã có đơn hàng → từ chối, giữ nguyên sản phẩm và lịch sử; dùng "Ngừng bán".
*/

beforeEach(function () {
    $this->actingAs(T::staff(), 'staff');
    $this->base = '/admin/catalog/products';

    /* Sản phẩm đang bán, 2 SKU, có giá niêm yết. */
    $this->product = function (string $code, string $status = 'active'): array {
        $product = T::product(null, ['product_code' => $code, 'status' => $status]);
        $variants = P::variants($product, ['S', 'M']);
        T::seed(function () use ($variants): void {
            $listId = DB::table('price_lists')->where('code', 'base')->value('id') ?? P::priceList(['code' => 'base'], [])->id;
            foreach ($variants as $variant) {
                DB::table('prices')->insert(['price_list_id' => $listId, 'variant_id' => $variant->id, 'amount' => 300_000, 'min_qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return [$product, $variants];
    };
    $this->order = fn (Variant $variant) => T::seed(function () use ($variant): void {
        $orderId = DB::table('orders')->insertGetId([
            'public_id' => strtoupper((string) Str::ulid()), 'number' => 'DEL'.Str::random(6), 'source' => 'web', 'currency_code' => 'VND',
            'order_status' => 'completed', 'payment_status' => 'paid', 'fulfillment_status' => 'delivered', 'payment_method' => 'cod',
            'subtotal_amount' => 300_000, 'discount_amount' => 0, 'shipping_amount' => 0, 'tax_amount' => 0, 'total_amount' => 300_000,
            'customer_snapshot' => '{}', 'shipping_address' => '{}', 'shipping_method' => '{}', 'reservation_key' => (string) Str::ulid(),
            'placed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_lines')->insert([
            'order_id' => $orderId, 'variant_id' => $variant->id, 'product_id' => $variant->product_id, 'sku' => $variant->sku, 'product_name' => 'Áo',
            'quantity' => 1, 'cancelled_quantity' => 0, 'unit_amount' => 300_000, 'subtotal_amount' => 300_000, 'discount_amount' => 0,
            'total_amount' => 300_000, 'tax_rate_bp' => 0, 'tax_amount' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    });
    $this->exists = fn (Product $product): bool => T::seed(fn (): bool => Product::query()->whereKey($product->id)->exists());
});

it('xoá sản phẩm đang bán chưa có đơn hàng: xoá SKU, giá niêm yết, ghi nhật ký', function () {
    [$product, $variants] = ($this->product)('AO-XOA');

    $this->delete("{$this->base}/{$product->id}")->assertSessionHasNoErrors()->assertRedirect("{$this->base}");

    $variantIds = array_map(fn (Variant $variant): int => $variant->id, $variants);
    expect(($this->exists)($product))->toBeFalse()
        ->and(Variant::query()->whereKey($variantIds)->exists())->toBeFalse()
        ->and(DB::table('prices')->whereIn('variant_id', $variantIds)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'catalog.product.deleted')->where('subject_id', $product->id)->exists())->toBeTrue();
});

it('sản phẩm đã có đơn hàng (kể cả đã ngừng bán) không xoá được: báo SKU, giữ nguyên sản phẩm và đơn', function (string $status) {
    [$product, [$small, $medium]] = ($this->product)('AO-DON', $status);
    ($this->order)($medium);

    $this->delete("{$this->base}/{$product->id}")
        ->assertSessionHasErrors(['business' => __('catalog::messages.product_has_history', ['skus' => $medium->sku, 'reasons' => 'đơn hàng'])]);

    expect(($this->exists)($product))->toBeTrue()
        ->and(Variant::query()->whereKey([$small->id, $medium->id])->count())->toBe(2)
        ->and(DB::table('prices')->whereIn('variant_id', [$small->id, $medium->id])->count())->toBe(2)
        ->and(DB::table('order_lines')->where('variant_id', $medium->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'catalog.product.deleted')->exists())->toBeFalse();
})->with(['active', 'archived', 'draft']);

it('xoá hàng loạt: xoá sản phẩm chưa có đơn (mọi trạng thái), bỏ qua sản phẩm đã có đơn; bấm lại không lỗi', function () {
    [$sold, [$soldVariant]] = ($this->product)('AO-BAN');
    [$active] = ($this->product)('AO-MOI');
    [$draft] = ($this->product)('AO-NHAP', 'draft');
    ($this->order)($soldVariant);
    $ids = [$sold->id, $active->id, $draft->id];

    $this->post("{$this->base}/bulk-delete", ['ids' => $ids])
        ->assertSessionHas('success', 'Đã xoá 2 sản phẩm; bỏ qua 1 sản phẩm đã có đơn hàng hoặc lịch sử khác (dùng "Ngừng bán" để ẩn).')
        ->assertSessionHas('bulk_result.skipped', [['label' => 'AO-BAN', 'reason' => 'Đã có đơn hàng.', 'url' => route('admin.catalog.products.edit', $sold)]]);
    expect(($this->exists)($sold))->toBeTrue()->and(($this->exists)($active))->toBeFalse()->and(($this->exists)($draft))->toBeFalse();

    $this->post("{$this->base}/bulk-delete", ['ids' => $ids])
        ->assertSessionHas('success', 'Đã xoá 0 sản phẩm; bỏ qua 1 sản phẩm đã có đơn hàng hoặc lịch sử khác (dùng "Ngừng bán" để ẩn).');
    expect(($this->exists)($sold))->toBeTrue();
});

it('chỉ xem catalog: xoá bị 403', function () {
    [$product] = ($this->product)('AO-QUYEN');
    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');

    $this->delete("{$this->base}/{$product->id}")->assertForbidden();
    expect(($this->exists)($product))->toBeTrue();
});
