<?php

declare(strict_types=1);

namespace Modules\Ordering\Tests\Feature;

use Closure;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/** Đơn đặt thật và các phép kiểm dùng chung cho test sửa hàng trên đơn trước khi giao (L117). */
final class OrderEditHelpers
{
    /** Gắn vào test: `place`, `paid`, `add`, `cancelLine`, `deliver`, `payments`, `reserved`, `clean`… và đăng nhập nhân viên. */
    public static function prepare(object $test): void
    {
        C::autoConfirmCod();
        app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
        ['s' => $test->s, 'm' => $test->m, 'brand' => $test->brand, 'location' => $test->location] = C::store();
        $test->place = function (array $payload = [], int $quantity = 1) use ($test): Order {
            $created = $test->postJson('/api/storefront/v1/carts')->assertCreated();
            $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
            $cart = $created->json('data.id');
            $test->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $test->s->id, 'quantity' => $quantity], $headers)->assertOk();
            $payload = C::orderPayload($payload);
            $total = $test->postJson("/api/storefront/v1/checkout/{$cart}/quote", $payload, $headers)->assertOk()->json('data.total.amount');
            $test->postJson("/api/storefront/v1/checkout/{$cart}/orders", [...$payload, 'expected_total' => $total], [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();

            return Order::query()->latest('id')->firstOrFail();
        };
        $test->paid = function () use ($test): Order {
            $order = ($test->place)(['payment_method' => 'fake_online']);
            $payment = Payment::query()->where('order_id', $order->id)->sole();
            $test->postJson('/api/payments/fake_online/callback', FakeOnlineGateway::callbackPayload($payment->public_id, "TXN-{$order->id}", 'paid', 330_000))->assertOk();

            return $order->fresh();
        };
        $test->lines = fn (array $quantities): array => array_map(fn (int $id, int $quantity): array => ['variant_id' => $id, 'quantity' => $quantity], array_keys($quantities), $quantities);
        $test->add = fn (Order $order, array $quantities, int $expectedTotal, array $with = []) => $test->post("/admin/orders/orders/{$order->id}/lines", [
            'lines' => ($test->lines)($quantities), 'reason' => 'khách mua thêm', 'expected_total' => $expectedTotal, 'customer_agreed' => true, 'lock_version' => $order->fresh()->lock_version, ...$with,
        ]);
        $test->system = fn (Closure $call) => app(CurrentContext::class)->runAs(ContextScope::system('test'), $call);
        $test->shipment = fn (Order $order): Shipment => Shipment::query()->where('order_id', $order->id)->where('status', '!=', 'cancelled')->sole();
        $test->shipped = fn (Order $order): array => ($test->shipment)($order)->lines()->orderBy('order_line_id')->pluck('quantity', 'order_line_id')->all();
        $test->deliver = fn (Order $order) => ($test->system)(function () use ($test, $order) {
            $shipment = ($test->shipment)($order);
            app(FulfillmentService::class)->book($shipment->id, "T-{$order->id}");
            foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
                app(FulfillmentService::class)->updateStatus($shipment->id, $status, "{$status->value}-{$order->id}", 'staff');
            }
        });
        $test->payments = fn (Order $order): array => Payment::query()->where('order_id', $order->id)->orderBy('id')->get()
            ->map(fn (Payment $payment): array => [$payment->amount, $payment->refunded_amount, $payment->status->value])->all();
        $test->reserved = fn (int $variantId): int => (int) DB::table('stock_levels')->where('variant_id', $variantId)->value('reserved');
        $test->clean = function (Order $order) use ($test): void {
            $test->artisan('vani:fulfillment:verify-shipments', ['--grace' => 0])->assertSuccessful();
            $test->artisan('vani:payment:verify')->assertSuccessful();
            // Tầng giá (I7) và tổng dòng khớp tổng đơn.
            $order = $order->fresh();
            $pricing = app(OrderReader::class)->priceBreakdown($order->id);
            expect($pricing->subtotal - $pricing->promotionDiscount - $pricing->voucherDiscount - $pricing->otherDiscount + $pricing->shipping + $pricing->fees)->toBe($pricing->total)
                ->and((int) $order->lines()->sum('total_amount') + $order->shipping_amount)->toBe($order->total_amount)
                ->and((int) $order->lines()->sum('subtotal_amount'))->toBe($order->subtotal_amount)
                ->and((int) $order->lines()->sum('tax_amount') + Money::of($order->shipping_amount, $order->currency_code)->includedTax($order->shipping_tax_rate_bp)->amount)->toBe($order->tax_amount);
        };
        $test->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel', 'returns.view', 'returns.manage', 'returns.refund']), 'staff');
        $test->cancelLine = fn (Order $order, int $lineId, int $quantity) => $test->post("/admin/orders/orders/{$order->id}/cancel-lines", [
            'lines' => [$lineId => $quantity], 'reason' => 'khách bớt', 'cause' => 'customer', 'lock_version' => $order->fresh()->lock_version,
        ])->assertSessionHasNoErrors();
    }

    /** Mẫu khác, một SKU, có hàng. */
    public static function product(object $test, string $name, int $price, int $stock = 10): Variant
    {
        [$variant] = P::variants(T::product($test->brand->id, ['name' => $name]), ['F']);
        T::seed(fn () => Price::query()->create(['price_list_id' => PriceList::query()->where('code', 'base')->sole()->id, 'variant_id' => $variant->id, 'amount' => $price]));
        I::stock($test->location, $variant->id, $stock);

        return $variant;
    }
}
