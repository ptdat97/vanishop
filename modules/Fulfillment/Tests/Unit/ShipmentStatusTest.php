<?php

use Modules\Fulfillment\Domain\FulfillmentProgress;
use Modules\Fulfillment\Domain\ShipmentStatus as S;

it('trạng thái vận đơn chỉ đi tiến; lặp giao lại được; không huỷ sau khi rời kho', function () {
    expect(S::Created->canMoveTo(S::PickedUp))->toBeTrue()
        ->and(S::InTransit->canMoveTo(S::PickedUp))->toBeFalse()
        ->and(S::OutForDelivery->canMoveTo(S::FailedAttempt))->toBeTrue()
        ->and(S::FailedAttempt->canMoveTo(S::OutForDelivery))->toBeTrue()
        ->and(S::Delivered->canMoveTo(S::InTransit))->toBeFalse()
        ->and(S::Created->canMoveTo(S::Cancelled))->toBeTrue()
        ->and(S::PickedUp->canMoveTo(S::Cancelled))->toBeFalse()
        ->and(S::Created->canMoveTo(S::Returned))->toBeFalse()
        ->and(S::Returning->canMoveTo(S::Returned))->toBeTrue()
        ->and(S::Returning->canMoveTo(S::Delivered))->toBeFalse()
        ->and(S::PendingBooking->canMoveTo(S::BookingFailed))->toBeTrue()
        ->and(S::BookingFailed->canMoveTo(S::Created))->toBeTrue();
});

it('tổng hợp fulfillment_status của đơn từ các vận đơn', function (array $statuses, string $expected, bool $covered = true) {
    expect(FulfillmentProgress::orderStatus($statuses, $covered))->toBe($expected);
})->with([
    'chưa có' => [[], 'unfulfilled'],
    'đã huỷ hết' => [[S::Cancelled], 'unfulfilled'],
    'chờ đặt' => [[S::PendingBooking], 'allocated'],
    'một phần' => [[S::PickedUp, S::Created], 'partially_shipped'],
    'đã xuất hết' => [[S::InTransit, S::Delivered, S::Cancelled], 'shipped'],
    'giao hết' => [[S::Delivered, S::Delivered], 'delivered'],
    'hoàn hết' => [[S::Returned], 'returned_to_sender'],
    'giao một kiện, kiện kia huỷ' => [[S::Delivered, S::Cancelled], 'partially_shipped', false],
    'xuất một kiện, kiện kia huỷ' => [[S::InTransit, S::Cancelled], 'partially_shipped', false],
    'chờ đặt, kiện kia huỷ' => [[S::PendingBooking, S::Cancelled], 'allocated', false],
    'giao một kiện, kiện kia hoàn về, chưa chốt' => [[S::Delivered, S::Returned], 'partially_shipped', false],
    'giao một kiện, phần hoàn về đã bỏ khỏi đơn' => [[S::Delivered, S::Returned], 'delivered'],
    'hoàn về, kiện kia huỷ: vẫn huỷ được đơn' => [[S::Returned, S::Cancelled], 'returned_to_sender', false],
]);

it('hàng còn thiếu vận đơn tính theo số lượng từng dòng', function () {
    expect(FulfillmentProgress::missing([1 => 2, 2 => 1, 3 => 0], [1 => 1, 2 => 1]))->toBe([1 => 1])
        ->and(FulfillmentProgress::missing([1 => 1], [1 => 3]))->toBe([]);
});
