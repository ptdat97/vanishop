<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Customer\Domain\CustomerStatus;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Customer\Persistence\Models\Customer;

/*
| vani:customers:replay (R40, §6b L125): event gộp và ẩn danh phát sau commit nên có thể mất. "Mất" ở đây = hồ sơ đã ở trạng
| thái gộp/ẩn danh mà listener chưa chạy.
*/

beforeEach(function () {
    $this->customer = function (CustomerStatus $status = CustomerStatus::Active, ?int $into = null, int $minutesAgo = 60): int {
        $customer = Customer::query()->create(['public_id' => (string) str()->ulid(), 'status' => $status, 'merged_into_id' => $into]);
        DB::table('customers')->where('id', $customer->id)->update(['updated_at' => now()->subMinutes($minutesAgo)]);

        return $customer->id;
    };
});

it('phát lại gộp hồ sơ tới khách cuối cùng được giữ, rồi tới ẩn danh; bỏ qua hồ sơ vừa đổi và quá hạn', function () {
    $c = ($this->customer)(CustomerStatus::Anonymized);
    $b = ($this->customer)(CustomerStatus::Merged, $c);
    $a = ($this->customer)(CustomerStatus::Merged, $b);
    ($this->customer)(CustomerStatus::Merged, $c, minutesAgo: 5);
    ($this->customer)(CustomerStatus::Anonymized, minutesAgo: 60 * 24 * 8);
    ($this->customer)();
    $events = [];
    Event::listen(CustomerMerged::class, function (CustomerMerged $event) use (&$events): void {
        $events[] = "{$event->sourceId}→{$event->targetId}";
    });
    Event::listen(CustomerAnonymized::class, function (CustomerAnonymized $event) use (&$events): void {
        $events[] = "ẩn danh {$event->customerId}";
    });

    $this->artisan('vani:customers:replay')->assertSuccessful();

    expect($events)->toBe(["{$b}→{$c}", "{$a}→{$c}", "ẩn danh {$c}"]);
});

it('một listener lỗi: các hồ sơ khác vẫn được phát lại, lệnh báo lỗi', function () {
    $broken = ($this->customer)(CustomerStatus::Anonymized);
    $next = ($this->customer)(CustomerStatus::Anonymized);
    $seen = [];
    Event::listen(CustomerAnonymized::class, function (CustomerAnonymized $event) use ($broken, &$seen): void {
        $seen[] = $event->customerId;
        throw_if($event->customerId === $broken, new RuntimeException('lỗi listener'));
    });

    $this->artisan('vani:customers:replay')->expectsOutputToContain("Lỗi ở hồ sơ khách: {$broken}")->assertFailed();

    expect($seen)->toBe([$broken, $next]);
});
