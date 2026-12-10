<?php

use Modules\Checkout\Contracts\Data\Fee;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\FeeProvider;
use Modules\Checkout\Testing\FeeProviderContract;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/CheckoutTestHelpers.php';

/*
| N7 (0.5.185): FeeProvider cộng phí vào tổng đơn — phí theo dòng (khắc tên × số lượng) và phí cả đơn (gói quà).
| Phí sai hoặc provider lỗi bị bỏ; khuyến mãi không giảm vào phí; thuế đã gồm trong phí.
*/

/** Phí khắc 20.000/sp cho dòng đầu, gói quà 15.000 cho cả đơn; kèm các phí sai phải bị bỏ. */
final class TestEngravingFees implements FeeProvider
{
    public static bool $invalid = false;

    public function fees(TotalsContext $context): array
    {
        $line = $context->lines[0];
        $fees = [
            new Fee('engraving', 'Khắc tên', $context->money(20_000 * $line->quantity), lineKey: $line->key, refundable: true),
            new Fee('gift_wrap', 'Gói quà', $context->money(15_000)),
        ];
        if (self::$invalid) {
            $fees[] = new Fee('negative', 'Âm', $context->money(-1));
            $fees[] = new Fee('ghost', 'Dòng không có', $context->money(1_000), lineKey: 999);
            $fees[] = new Fee('usd', 'Khác tiền tệ', Money::of(100, 'USD'));
            $fees[] = new Fee('engraving', 'Trùng mã', $context->money(5_000), lineKey: $line->key);
            // Plugin trả phần tử không phải Fee (vi phạm PHPDoc nhưng PHP không chặn): bị bỏ, không làm hỏng checkout.
            $fees[] = 'not-a-fee';
        }

        return $fees;
    }
}

FeeProviderContract::define('mẫu khắc tên + gói quà', fn () => new TestEngravingFees);

final class TestBrokenFees implements FeeProvider
{
    public function fees(TotalsContext $context): array
    {
        throw new RuntimeException('plugin phí hỏng');
    }
}

beforeEach(function () {
    C::freeShipping();
    ['s' => $this->s] = C::store();
    TestEngravingFees::$invalid = false;
    app(Extensions::class)->contribute(FeeProvider::TAG, TestEngravingFees::class, 'vani.cod');
    $this->api = '/api/storefront/v1';
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $this->headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->cart = $created->json('data.id');
    $this->postJson("{$this->api}/carts/{$this->cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 2], $this->headers)->assertOk();
});

it('cộng phí theo dòng và phí cả đơn vào tổng, lưu phí cùng thuế vào đơn', function () {
    // 2 × 300.000 = 600.000 (đủ miễn phí giao) + khắc 40.000 + gói quà 15.000.
    $this->postJson("{$this->api}/checkout/{$this->cart}/orders", C::orderPayload(['expected_total' => 655_000]), [...$this->headers, 'Idempotency-Key' => "k-{$this->cart}"])->assertCreated();

    $order = Order::query()->withoutGlobalScopes()->with(['fees', 'lines'])->latest('id')->firstOrFail();
    $line = $order->lines->sole();
    $engraving = $order->fees->firstWhere('code', 'engraving');
    $wrap = $order->fees->firstWhere('code', 'gift_wrap');

    expect($order->total_amount)->toBe(655_000)
        ->and($order->fee_amount)->toBe(55_000)
        ->and($order->fees)->toHaveCount(2)
        ->and($engraving->only(['order_line_id', 'source', 'amount', 'refundable']))->toBe(['order_line_id' => $line->id, 'source' => 'vani.cod', 'amount' => 40_000, 'refundable' => true])
        ->and($line->tax_rate_bp)->toBeGreaterThan(0)
        ->and($engraving->tax_rate_bp)->toBe($line->tax_rate_bp)
        ->and($wrap->tax_rate_bp)->toBe($line->tax_rate_bp) // VAT một mức: phí cả đơn theo thuế suất chung
        ->and($engraving->tax_amount)->toBe(Money::vnd(40_000)->includedTax($line->tax_rate_bp)->amount)
        ->and($wrap->order_line_id)->toBeNull()
        ->and($wrap->refundable)->toBeFalse()
        ->and($wrap->tax_amount)->toBe(Money::vnd(15_000)->includedTax($wrap->tax_rate_bp)->amount)
        ->and($order->tax_amount)->toBe($line->tax_amount + $engraving->tax_amount + $wrap->tax_amount);
});

it('bỏ phí sai và phí của provider lỗi; checkout vẫn chạy', function () {
    TestEngravingFees::$invalid = true;
    app()->instance(TestBrokenFees::class, new TestBrokenFees);
    app(Extensions::class)->contribute(FeeProvider::TAG, TestBrokenFees::class, 'vani.bank-transfer');

    $this->postJson("{$this->api}/checkout/{$this->cart}/orders", C::orderPayload(['expected_total' => 655_000]), [...$this->headers, 'Idempotency-Key' => "k-{$this->cart}"])->assertCreated();

    expect(Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail()->fees()->pluck('code')->all())->toBe(['engraving', 'gift_wrap']);
});

it('khuyến mãi không giảm vào phí', function () {
    C::promotion(); // giảm 10% tiền hàng

    // 600.000 − 60.000 + 55.000 phí (giao miễn phí theo tiền hàng sau giảm 540.000).
    $this->postJson("{$this->api}/checkout/{$this->cart}/orders", C::orderPayload(['expected_total' => 595_000]), [...$this->headers, 'Idempotency-Key' => "k-{$this->cart}"])->assertCreated();

    $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    expect($order->discount_amount)->toBe(60_000)->and($order->fee_amount)->toBe(55_000);
});

it('huỷ một phần: phí gắn dòng giảm theo số lượng huỷ, phí cả đơn giữ nguyên, tổng đơn cân', function () {
    C::autoConfirmCod();
    $this->postJson("{$this->api}/checkout/{$this->cart}/orders", C::orderPayload(['expected_total' => 655_000]), [...$this->headers, 'Idempotency-Key' => "k-{$this->cart}"])->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    $engravingTax = $order->fees()->where('code', 'engraving')->value('tax_amount');

    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($order) {
        app(OrderCommands::class)->cancelLines($order->id, [$order->lines()->sole()->id => 1], 'khách bớt', $order->fresh()->lock_version);
    });
    $order->refresh();
    $engraving = $order->fees()->where('code', 'engraving')->sole();

    expect($engraving->only(['amount', 'cancelled_amount']))->toBe(['amount' => 20_000, 'cancelled_amount' => 20_000])
        ->and($engraving->tax_amount)->toBe($engravingTax - intdiv($engravingTax, 2))
        ->and($order->fees()->where('code', 'gift_wrap')->value('amount'))->toBe(15_000)
        ->and($order->fee_amount)->toBe(35_000)
        ->and($order->total_amount)->toBe(335_000)
        ->and($order->total_amount)->toBe((int) $order->lines()->sum('total_amount') + $order->shipping_amount + $order->fee_amount)
        ->and($order->adjustments()->where('type', 'cancellation')->value('amount'))->toBe(-320_000);
});

it('trả hàng: hoàn phí `refundable` của dòng theo số lượng trả, không hoàn phí cả đơn', function () {
    C::autoConfirmCod();
    $placed = $this->postJson("{$this->api}/checkout/{$this->cart}/orders", C::orderPayload(['expected_total' => 655_000]), [...$this->headers, 'Idempotency-Key' => "k-{$this->cart}"])->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        $shipment = Shipment::query()->latest('id')->firstOrFail();
        $service = app(FulfillmentService::class);
        $service->book($shipment->id, 'T'.$shipment->id);
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
            $service->updateStatus($shipment->id, $status, "test:{$shipment->id}:{$status->value}", 'staff');
        }
    });

    $this->postJson("{$this->api}/orders/{$order->public_id}/returns", [
        'lines' => [['order_line_id' => $order->lines()->value('id'), 'quantity' => 1]], 'reason_code' => 'wrong_size',
    ], ['X-Vani-Order-Token' => $placed->json('data.access_token'), 'Idempotency-Key' => 'fee-return-0001'])->assertCreated();

    // (600.000 hàng + 40.000 khắc) / 2 — gói quà không hoàn.
    expect(ReturnRequest::query()->latest('id')->value('refund_amount'))->toBe(320_000);
});
