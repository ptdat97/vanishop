<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Checkout\Events\OrderPlacing;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as Checkout;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as Customers;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Application\OrderAdditions;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Application\OrderReplacements;
use Modules\Ordering\Contracts\Data\LineCancellationCause;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Tests\Feature\OrderEditHelpers;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Contracts\ReturnStatistics;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\Loyalty\Application\Ledger;
use Plugin\Loyalty\Console\ReplayMissedEventsCommand;
use Plugin\Loyalty\Console\VerifyLedgerCommand;
use Plugin\Loyalty\LoyaltyServiceProvider;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry as Entry;

require_once dirname(__DIR__, 5).'/modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once dirname(__DIR__, 5).'/modules/Ordering/Tests/Feature/OrderEditHelpers.php';
require_once dirname(__DIR__, 5).'/modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| vani:loyalty:replay (roadmap P1-1, §6b L123): listener chạy sau commit nên có thể mất. "Mất" ở đây = plugin tắt trong lúc
| đơn đổi trạng thái qua luồng thật, nên không listener nào chạy.
*/
beforeEach(function () {
    $this->active = function (bool $active): void {
        Catalog::seed(function () use ($active): void {
            $plugins = app(PluginManager::class);
            $active ? $plugins->enable(LoyaltyServiceProvider::ID) : $plugins->disable(LoyaltyServiceProvider::ID);
        });
        app(PluginActivation::class)->flush();
    };
    Catalog::seed(fn () => app(PluginManager::class)->install(LoyaltyServiceProvider::ID));
    ($this->active)(true);
    app()->register(LoyaltyServiceProvider::class);
    foreach ([ReplayMissedEventsCommand::class, VerifyLedgerCommand::class] as $command) {
        app(Kernel::class)->registerCommand(app($command));
    }
    Checkout::autoConfirmCod();
    ['s' => $this->s, 'm' => $this->m, 'brand' => $this->brand, 'location' => $this->location] = Checkout::store(); // S 300.000đ, M 200.000đ
    $this->customer = Customers::account();
    $this->token = Customers::login($this);
    app(Ledger::class)->adjust($this->customer->id, 1_000, 'Tặng', 'staff:1');

    // Đơn S + M dùng 500 điểm: 450.000 → 45 điểm chờ, còn 500 khả dụng.
    $this->place = function (): OrderData {
        $api = '/api/storefront/v1';
        $auth = Customers::auth($this->token);
        $created = $this->postJson("{$api}/carts", [], $auth)->assertCreated();
        $cart = $created->json('data.id');
        $headers = [...$auth, 'X-Vani-Cart-Token' => $created->json('meta.token')];
        foreach ([$this->s, $this->m] as $variant) {
            $this->postJson("{$api}/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
        }
        $payload = Checkout::orderPayload(['extra' => [LoyaltyServiceProvider::ID => ['points' => 500]]]);
        $total = $this->postJson("{$api}/checkout/{$cart}/quote", $payload, $headers)->assertOk()->json('data.total.amount');
        $placed = $this->postJson("{$api}/checkout/{$cart}/orders", [...$payload, 'expected_total' => $total], [...$headers, 'Idempotency-Key' => "replay-{$cart}"])->assertCreated();

        return app(OrderReader::class)->findByNumber((string) $placed->json('data.number'));
    };
    $this->system = fn (Closure $callback): mixed => app(CurrentContext::class)->runAs(ContextScope::system('test'), $callback);
    $this->lost = function (Closure $callback): void {
        ($this->active)(false);
        ($this->system)($callback);
        ($this->active)(true);
        $this->travel(11)->minutes();
    };
    $this->deliver = function (OrderData $order): void {
        $service = app(FulfillmentService::class);
        $shipment = Shipment::query()->where('order_id', $order->id)->where('status', '!=', 'cancelled')->sole();
        $service->book($shipment->id, "T{$shipment->id}");
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
            $service->updateStatus($shipment->id, $status, "test:{$shipment->id}:{$status->value}", 'staff');
        }
    };
    $this->cancelM = function (OrderData $order): void {
        $line = collect(app(OrderReader::class)->lines($order->id))->firstWhere('variantId', $this->m->id);
        app(OrderCommands::class)->cancelLines($order->id, [$line->id => 1], 'Hết hàng', (int) Order::query()->whereKey($order->id)->value('lock_version'), LineCancellationCause::Shop);
    };
    $this->returnM = function (OrderData $order): ReturnRequest {
        $line = collect(app(OrderReader::class)->lines($order->id))->firstWhere('variantId', $this->m->id);
        $view = app(Returns::class)->request($order->id, [$line->id => 1], 'wrong_size', null, 'staff');
        $this->actingAs(Catalog::staff(['admin.access', 'returns.view', 'returns.manage', 'returns.refund']), 'staff');
        $url = "/admin/returns/returns/{$view->id}";
        $this->post("{$url}/transition", ['to' => 'approved', 'lock_version' => $view->lockVersion])->assertSessionHasNoErrors();
        $this->post("{$url}/receive", ['conditions' => []])->assertSessionHasNoErrors();
        $this->post("{$url}/resolve", ['amount' => 180_000])->assertSessionHasNoErrors();

        return ReturnRequest::query()->findOrFail($view->id);
    };
    $this->balance = fn (): array => LoyaltyAccount::query()->findOrFail($this->customer->id)->only(['available', 'pending', 'spend_12m']);
    // Bù đúng một lần: lượt hai không đổi sổ.
    $this->replayTwice = function (int $orders): void {
        $this->artisan('vani:loyalty:replay')->expectsOutputToContain("Đã bù điểm cho {$orders} đơn")->assertSuccessful();
        $entries = Entry::query()->count();
        $this->artisan('vani:loyalty:replay')->expectsOutputToContain('Đã bù điểm cho 0 đơn')->assertSuccessful();
        expect(Entry::query()->count())->toBe($entries);
        $this->artisan('vani:loyalty:verify')->assertSuccessful();
    };
});

it('mất sự kiện huỷ đơn: bỏ điểm chờ, trả lại điểm đã dùng đúng một lần', function () {
    $order = ($this->place)();
    ($this->lost)(fn () => app(OrderCommands::class)->cancel($order->id, 'Khách đổi ý', 'staff'));
    expect(($this->balance)())->toBe(['available' => 500, 'pending' => 45, 'spend_12m' => 0]);

    ($this->replayTwice)(1);
    expect(($this->balance)())->toBe(['available' => 1_000, 'pending' => 0, 'spend_12m' => 0]);
});

it('mất sự kiện huỷ một phần rồi hoàn tất: kết quả bằng khi listener chạy đủ', function (bool $lost) {
    $order = ($this->place)();
    $steps = function () use ($order): void {
        ($this->cancelM)($order);
        ($this->deliver)($order);
        app(OrderTransitions::class)->transition($order->id, OrderStatus::Completed, 'test', 'system');
    };
    if ($lost) {
        ($this->lost)($steps);
        ($this->replayTwice)(1);
    } else {
        ($this->system)($steps);
        $this->travel(11)->minutes();
        ($this->replayTwice)(0);
    }

    // Huỷ M (180.000 / 450.000): thu 18 điểm tích, trả 200 điểm đã dùng; còn 27 điểm thành khả dụng.
    expect(($this->balance)())->toBe(['available' => 727, 'pending' => 0, 'spend_12m' => 270_000]);
})->with(['mất sự kiện' => true, 'listener chạy đủ' => false]);

it('thêm hàng vào đơn rồi bớt chính hàng đó: tích thêm đúng phần mua thêm, không trả lại điểm đã dùng', function (bool $lost) {
    $order = ($this->place)();
    $lockVersion = fn (): int => (int) Order::query()->whereKey($order->id)->value('lock_version');
    $steps = function () use ($order, $lockVersion): void {
        app(OrderAdditions::class)->add($order->id, [$this->m->id => 2], 'Khách mua thêm', $lockVersion(), $order->totalAmount + 400_000, true);
        $added = collect(app(OrderReader::class)->lines($order->id))->where('variantId', $this->m->id)->last();
        app(OrderCommands::class)->cancelLines($order->id, [$added->id => 1], 'Khách bớt', $lockVersion(), LineCancellationCause::Customer);
        ($this->deliver)($order);
        app(OrderTransitions::class)->transition($order->id, OrderStatus::Completed, 'test', 'system');
    };
    if ($lost) {
        ($this->lost)($steps);
        ($this->replayTwice)(1);
    } else {
        ($this->system)($steps);
        $this->travel(11)->minutes();
        ($this->replayTwice)(0);
    }

    // 450.000 lúc đặt + 400.000 mua thêm − 200.000 bớt = 650.000 → 65 điểm; 500 điểm đã dùng nằm ở hàng cũ nên giữ nguyên.
    expect(($this->balance)())->toBe(['available' => 565, 'pending' => 0, 'spend_12m' => 650_000]);
})->with(['mất sự kiện' => true, 'listener chạy đủ' => false]);

it('đổi sang mẫu khác: điểm tích theo tiền hàng mới, trả lại điểm đã dùng cho món đổi đi', function (int $price, int $earned, bool $lost) {
    $other = OrderEditHelpers::product($this, 'Mẫu khác', $price);
    $order = ($this->place)();
    $steps = function () use ($order, $other, $price): void {
        $line = collect(app(OrderReader::class)->lines($order->id))->firstWhere('variantId', $this->m->id); // 200.000 − 20.000 bằng điểm
        app(OrderReplacements::class)->replace($order->id, $line->id, $other->id, 1, 'Khách đổi ý',
            (int) Order::query()->whereKey($order->id)->value('lock_version'), $order->totalAmount - 180_000 + $price, true);
        ($this->deliver)($order);
        app(OrderTransitions::class)->transition($order->id, OrderStatus::Completed, 'test', 'system');
    };
    if ($lost) {
        ($this->lost)($steps);
        ($this->replayTwice)(1);
    } else {
        ($this->system)($steps);
        $this->travel(11)->minutes();
        ($this->replayTwice)(0);
    }

    // Còn S 270.000 + mẫu mới; 500 điểm đã dùng trả lại 200 (180/450). Số dư trước khi hoàn tất là 500.
    expect(($this->balance)())->toBe(['available' => 700 + $earned, 'pending' => 0, 'spend_12m' => 270_000 + $price]);
})->with([
    'mẫu rẻ hơn' => [100_000, 37],
    'mẫu đắt hơn' => [400_000, 67],
])->with(['mất sự kiện' => true, 'listener chạy đủ' => false]);

it('mất sự kiện trả hàng: thu điểm tích và trả điểm đã dùng của phần trả, kể cả khi đơn không đổi gần đây', function () {
    $order = ($this->place)();
    ($this->system)(fn () => ($this->deliver)($order));
    $return = null;
    ($this->lost)(function () use ($order, &$return): void {
        $return = ($this->returnM)($order);
    });
    // Lần trả thứ hai của một đơn có thể không đổi `orders.updated_at`: trả hàng được tìm từ sổ điểm.
    DB::table('orders')->where('id', $order->id)->update(['updated_at' => now()->subDays(30)]);

    $resolved = app(ReturnStatistics::class)->resolvedByOrders([$order->id]);
    expect($resolved)->toHaveKeys([$order->id])
        ->and($resolved[$order->id])->toHaveCount(1)
        ->and($resolved[$order->id][0])->toMatchArray(['return_id' => $return->id, 'refunded_amount' => 180_000, 'replacement_order_id' => null]);

    ($this->replayTwice)(1);
    expect(($this->balance)())->toBe(['available' => 700, 'pending' => 27, 'spend_12m' => 0])
        ->and(Entry::query()->where('type', Entry::REVERT)->sole()->reference)->toBe("return:{$return->id}");
});

it('không tặng điểm cho đơn đặt khi plugin tắt; việc vừa xong thì chờ lượt sau', function () {
    $order = ($this->place)();
    DB::table('plg_loyalty_ledger')->where('order_id', $order->id)->delete(); // như đơn đặt khi plugin tắt
    ($this->lost)(fn () => app(OrderCommands::class)->cancel($order->id, 'Khách đổi ý', 'staff'));
    $this->artisan('vani:loyalty:replay')->expectsOutputToContain('Đã bù điểm cho 0 đơn')->assertSuccessful();

    $recent = ($this->place)();
    ($this->active)(false);
    ($this->system)(fn () => app(OrderCommands::class)->cancel($recent->id, 'Khách đổi ý', 'staff'));
    ($this->active)(true);
    $this->artisan('vani:loyalty:replay')->expectsOutputToContain('Đã bù điểm cho 0 đơn');
    $this->travel(11)->minutes();
    $this->artisan('vani:loyalty:replay')->expectsOutputToContain('Đã bù điểm cho 1 đơn');
});

it('mất mọi sự kiện sau commit của đơn vừa đặt: điểm chờ đã ghi cùng đơn, hoàn tất vẫn nhận đủ điểm', function () {
    Event::fake([OrderPlaced::class]); // tiến trình chết ngay sau commit: đơn cũng không tự xác nhận
    $order = ($this->place)();
    expect(($this->balance)())->toBe(['available' => 500, 'pending' => 45, 'spend_12m' => 0]);

    ($this->system)(function () use ($order): void {
        app(OrderCommands::class)->confirm($order->id, 'staff');
        ($this->deliver)($order);
        app(OrderTransitions::class)->transition($order->id, OrderStatus::Completed, 'test', 'system');
    });
    expect(($this->balance)())->toBe(['available' => 545, 'pending' => 0, 'spend_12m' => 450_000]);
});

it('đặt hàng lỗi sau khi đã ghi điểm: đơn và điểm cùng rollback', function () {
    $entries = Entry::query()->count();
    Event::listen(OrderPlacing::class, fn () => throw new RuntimeException('hỏng sau khi ghi điểm'));
    $this->withoutExceptionHandling();

    expect(fn () => ($this->place)())->toThrow(RuntimeException::class, 'hỏng sau khi ghi điểm');
    expect(Order::query()->count())->toBe(0)
        ->and(Entry::query()->count())->toBe($entries)
        ->and(($this->balance)())->toBe(['available' => 1_000, 'pending' => 0, 'spend_12m' => 0]);
});
