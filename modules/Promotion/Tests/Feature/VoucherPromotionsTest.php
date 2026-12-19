<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Events\CustomerRegistered;
use Modules\Ordering\Events\OrderConfirmed;
use Modules\Payment\Events\PaymentCaptured;
use Modules\Promotion\Contracts\Data\ManagedPromotion;
use Modules\Promotion\Contracts\ManagedPromotions;
use Modules\Promotion\Contracts\VoucherPromotions;
use Modules\Returns\Events\ReturnRequested;
use Modules\Shared\Contracts\PluginApi;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
 * Contract chỉ đọc khuyến mãi cần mã (C2 của spec vani.workflow, 0.5.200) + bốn event mở cho plugin (C1).
 */
beforeEach(fn () => $this->freezeTime());

it('liệt kê khuyến mãi cần mã đang bật, chưa kết thúc (kể cả chưa bắt đầu), mới nhất trước; bỏ khuyến mãi tự động, đã tắt, đã hết hạn', function () {
    $running = C::promotion(['name' => 'Chào mừng'], ['CHAO' => null]);
    $upcoming = C::promotion(['name' => 'Sắp tới', 'starts_at' => now()->addDay()], ['SAPTOI' => null]);
    C::promotion(['name' => 'Tự động']); // không cần mã
    C::promotion(['name' => 'Hết hạn', 'ends_at' => now()->subMinute()], ['HETHAN' => null]);
    C::promotion(['name' => 'Đã tắt'], ['TAT' => null])->update(['status' => 'inactive']);

    $list = app(VoucherPromotions::class)->available(now()->getTimestamp());

    expect(array_map(fn (mixed $p) => $p->name, $list))->toBe(['Sắp tới', 'Chào mừng'])
        ->and($list[0]->id)->toBe($upcoming->id)
        ->and($list[0]->running)->toBeFalse()->and($list[0]->usable)->toBeTrue()
        ->and($list[0]->startsAt)->toBe(now()->addDay()->getTimestamp())
        ->and($list[1]->running)->toBeTrue()->and($list[1]->status)->toBe('active')->and($list[1]->managedBy)->toBeNull();
});

it('find: mọi trạng thái để plugin biết khuyến mãi đã chọn còn dùng được không; không cần mã hoặc không tồn tại → null', function () {
    $promotion = C::promotion(['name' => 'Chào mừng'], ['CHAO' => null]);
    $automatic = C::promotion(['name' => 'Tự động']);
    $directory = app(VoucherPromotions::class);

    expect($directory->find($promotion->id, now()->getTimestamp())?->usable)->toBeTrue();
    $promotion->update(['status' => 'inactive']);
    expect($directory->find($promotion->id, now()->getTimestamp()))
        ->status->toBe('inactive')->usable->toBeFalse()->running->toBeFalse()
        ->and($directory->find($automatic->id, now()->getTimestamp()))->toBeNull()
        ->and($directory->find(999_999, now()->getTimestamp()))->toBeNull();
});

it('gồm khuyến mãi do plugin quản lý, kèm chủ sở hữu', function () {
    app(ManagedPromotions::class)->sync('vani.loyalty', 'reward-50k', new ManagedPromotion(
        name: 'Đổi điểm 50k', active: true, actionType: 'amount_off', actionConfig: ['amount' => 50_000], requiresVoucher: true,
    ));

    expect(app(VoucherPromotions::class)->available(now()->getTimestamp()))
        ->toHaveCount(1)
        ->{0}->managedBy->toBe('vani.loyalty');
});

it('C1: bốn event nghiệp vụ mở cho plugin nghe (#[PluginApi])', function (string $event) {
    expect((new ReflectionClass($event))->getAttributes(PluginApi::class))->toHaveCount(1);
})->with([CustomerRegistered::class, OrderConfirmed::class, PaymentCaptured::class, ReturnRequested::class]);
