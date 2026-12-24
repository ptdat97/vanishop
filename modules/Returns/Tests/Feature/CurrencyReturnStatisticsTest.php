<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Promotion\Application\CampaignService;
use Modules\Promotion\Persistence\Models\Campaign;
use Modules\Returns\Contracts\ReturnStatistics;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| ADR-061 đợt 1: tiền hoàn, phí ship trả hàng và tiền giảm của chiến dịch không cộng lẫn đơn khác tiền tệ cửa hàng.
*/
beforeEach(function () {
    ['s' => $this->s] = C::store();
    $this->orders = [];
    foreach (['VND' => 330_000, 'USD' => 2_500] as $currency => $total) {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertSuccessful();
        $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => "currency-return-{$currency}"])->assertCreated();
        $order = Order::query()->latest('id')->firstOrFail();
        DB::table('orders')->where('id', $order->id)->update(['currency_code' => $currency, 'total_amount' => $total]);
        $this->orders[$currency] = $order;
    }
});

it('thống kê đổi trả: số lượng đếm đủ, tiền hoàn và phí ship chỉ cộng yêu cầu VND', function () {
    foreach ($this->orders as $currency => $order) {
        $returnId = DB::table('return_requests')->insertGetId([
            'public_id' => (string) Str::ulid(), 'number' => "RT-{$currency}", 'order_id' => $order->id, 'status' => 'resolved', 'reason_code' => 'defective', 'resolution' => 'refund',
            'source' => 'admin', 'refund_amount' => 2_000, 'refunded_amount' => 2_000, 'return_shipping_fee' => 700, 'return_shipping_payer' => 'store', 'currency_code' => $currency,
            'created_at' => now()->subDay(), 'updated_at' => now(),
        ]);
        DB::table('return_lines')->insert(['return_request_id' => $returnId, 'order_line_id' => $order->lines()->value('id'), 'variant_id' => $this->s->id, 'quantity' => 1, 'refund_amount' => 2_000]);
    }
    $stats = app(ReturnStatistics::class);
    $range = [now()->subDays(3)->toDateTimeImmutable(), now()->toDateTimeImmutable()];

    expect($stats->byVariant(...$range))->toBe([['variant_id' => $this->s->id, 'quantity' => 2, 'refund_amount' => 2_000]])
        ->and($stats->byReason(...$range)[0])->toMatchArray(['requests' => 2, 'quantity' => 2, 'store_shipping_fee' => 700])
        ->and($stats->byOrders([$this->orders['USD']->id])[$this->orders['USD']->id])->toMatchArray(['store_shipping_fee' => 0]);
});

it('chiến dịch: tổng tiền giảm chỉ cộng lượt dùng bằng VND, số lượt đếm đủ', function () {
    $campaign = Campaign::query()->create(['code' => 'xmas', 'name' => 'Noel', 'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    $promotion = C::promotion();
    DB::table('promotions')->where('id', $promotion->id)->update(['campaign_id' => $campaign->id]);
    foreach ($this->orders as $currency => $order) {
        DB::table('promotion_usages')->insert(['promotion_id' => $promotion->id, 'order_id' => $order->id, 'discount_amount' => 1_000, 'currency_code' => $currency, 'status' => 'applied', 'created_at' => now(), 'updated_at' => now()]);
    }

    $usage = app(CampaignService::class)->usage($campaign->id);

    expect([$usage->usages, $usage->promotionDiscount])->toBe([2, 1_000]);
});
