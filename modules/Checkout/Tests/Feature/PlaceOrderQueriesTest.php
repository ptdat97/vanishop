<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Tests\Support\QueryLog;

require_once __DIR__.'/CheckoutTestHelpers.php';

/*
| Đặt hàng (khách vãng lai mới, có email): hồ sơ khách theo SĐT tra một lần; giỏ đọc hai lần (khoá kèm xác thực, rồi khi
| đóng giỏ) — không đọc lại giỏ hay khách đã có trong tay. Số truy vấn đọc không tăng theo số dòng (chỉ phần ghi tăng).
*/

beforeEach(function () {
    Queue::fake();
    ['s' => $this->s, 'm' => $this->m] = C::store();
});

/**
 * Truy vấn của lần đặt hàng (khách vãng lai mới theo `$phone`) cho giỏ chứa các SKU đã cho.
 *
 * @param  list<Variant>  $variants
 * @return list<string>
 */
function placeOrderQueries(object $test, array $variants, string $phone): array
{
    $created = $test->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    foreach ($variants as $variant) {
        $test->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    }
    $payload = C::orderPayload(['contact' => ['phone' => $phone, 'email' => "khach{$phone}@example.com"]]);
    $total = $test->postJson("/api/storefront/v1/checkout/{$cart}/quote", $payload, $headers)->assertOk()->json('data.total.amount');
    app()->forgetScopedInstances();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $test->postJson("/api/storefront/v1/checkout/{$cart}/orders", [...$payload, 'expected_total' => $total], [...$headers, 'Idempotency-Key' => "place-order-{$phone}"])->assertCreated();
    DB::disableQueryLog();

    return QueryLog::queries();
}

it('đặt hàng tra hồ sơ khách theo SĐT một lần, đọc giỏ hai lần (khoá kèm xác thực, đóng giỏ)', function () {
    $queries = placeOrderQueries($this, [$this->s, $this->m], '0912345678');
    $count = fn (string $pattern): int => count(array_filter($queries, fn (string $sql): bool => (bool) preg_match($pattern, $sql)));

    expect($count('/^select .* from "customers" where "phone_active"/'))->toBe(1)
        ->and($count('/^select .* from "carts"/'))->toBe(2);
});

it('số truy vấn đọc khi đặt hàng không tăng theo số dòng', function () {
    $reads = fn (array $queries): int => count(array_filter($queries, fn (string $sql): bool => str_starts_with($sql, 'select')));

    // Đơn đầu kỳ tạo dòng dãy số đơn (number_sequences) — đặt một đơn trước để hai lần đo cùng điều kiện.
    placeOrderQueries($this, [$this->s], '0911111111');

    expect($reads(placeOrderQueries($this, [$this->s, $this->m], '0912345678')))
        ->toBe($reads(placeOrderQueries($this, [$this->s], '0987654321')));
});
