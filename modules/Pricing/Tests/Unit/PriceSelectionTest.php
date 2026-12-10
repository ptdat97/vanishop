<?php

use Modules\Pricing\Contracts\Data\PriceDecision;
use Modules\Pricing\Domain\PriceCandidate;
use Modules\Pricing\Domain\PriceListType;
use Modules\Pricing\Domain\PriceSelection;
use Modules\Shared\Domain\Money\Money;

function candidate(int $id, PriceListType $type, int $priority, int $amount, ?int $compareAt = null): PriceCandidate
{
    return new PriceCandidate($id, "L{$id}", $type, $priority, Money::vnd($amount), $compareAt === null ? null : Money::vnd($compareAt));
}

it('không có ứng viên thì không có giá', function () {
    expect(PriceSelection::choose([]))->toBeNull();
});

it('bảng giá priority cao hơn thắng, giá base làm giá gốc', function () {
    $selected = PriceSelection::choose([
        candidate(1, PriceListType::Base, 0, 590_000),
        candidate(2, PriceListType::Sale, 10, 413_000),
    ]);

    expect($selected->amount->amount)->toBe(413_000)
        ->and($selected->compareAt->amount)->toBe(590_000)
        ->and($selected->priceListCode)->toBe('L2')
        ->and($selected->discountPercent())->toBe(30);
});

it('giá thấp nhất thắng bất kể priority: thành viên không trả cao hơn sale chung', function () {
    $selected = PriceSelection::choose([
        candidate(1, PriceListType::Base, 0, 500_000),
        candidate(2, PriceListType::Sale, 10, 300_000),
        candidate(3, PriceListType::Member, 20, 450_000),
    ]);

    expect($selected->amount->amount)->toBe(300_000)->and($selected->priceListId)->toBe(2)
        ->and($selected->compareAt->amount)->toBe(500_000);
});

it('cùng giá thì priority cao hơn thắng, vẫn trùng thì id nhỏ hơn', function () {
    $selected = PriceSelection::choose([
        candidate(4, PriceListType::Sale, 5, 420_000),
        candidate(2, PriceListType::Member, 20, 420_000),
        candidate(1, PriceListType::Sale, 20, 420_000),
        candidate(3, PriceListType::Base, 0, 590_000),
    ]);

    expect($selected->priceListId)->toBe(1);
});

it('dùng compare_at khai báo nếu lớn hơn giá bán', function () {
    $selected = PriceSelection::choose([candidate(1, PriceListType::Base, 0, 490_000, 690_000)]);

    expect($selected->compareAt->amount)->toBe(690_000)->and($selected->discountPercent())->toBe(28);
});

it('bảng giá cao hơn giá niêm yết không thắng (không dùng bảng giá để nâng giá)', function () {
    $selected = PriceSelection::choose([
        candidate(1, PriceListType::Base, 0, 400_000),
        candidate(2, PriceListType::Sale, 10, 450_000),
    ]);

    expect($selected->amount->amount)->toBe(400_000)->and($selected->priceListId)->toBe(1)
        ->and($selected->compareAt)->toBeNull()
        ->and($selected->discountPercent())->toBeNull();
});

it('không hiển thị giảm giá khi chỉ có một bảng sale cao hơn giá gạch khai báo', function () {
    $selected = PriceSelection::choose([candidate(2, PriceListType::Sale, 10, 450_000)]);

    expect($selected->amount->amount)->toBe(450_000)->and($selected->compareAt)->toBeNull();
});

it('bỏ qua compare_at không hợp lệ (nhỏ hơn hoặc bằng giá bán)', function () {
    expect(PriceSelection::choose([candidate(1, PriceListType::Base, 0, 500_000, 500_000)])->compareAt)->toBeNull();
});

it('decision trace: lý do thắng và kết quả từng mức theo hạng', function (array $candidates, string $reason, array $outcomes) {
    $selected = PriceSelection::choose($candidates);

    expect($selected->reason)->toBe($reason)
        ->and(array_column($selected->candidates, 'outcome', 'price_list_code'))->toBe($outcomes);
})->with([
    'một bảng' => [[candidate(1, PriceListType::Base, 0, 500_000)], PriceDecision::REASON_ONLY_PRICE, ['L1' => 'selected']],
    'giá thấp nhất' => [
        [candidate(1, PriceListType::Base, 0, 500_000), candidate(2, PriceListType::Sale, 10, 300_000), candidate(3, PriceListType::Member, 20, 450_000)],
        PriceDecision::REASON_LOWEST_PRICE, ['L2' => 'selected', 'L3' => 'higher_price', 'L1' => 'higher_price'],
    ],
    'cùng giá, ưu tiên' => [
        [candidate(2, PriceListType::Sale, 5, 420_000), candidate(3, PriceListType::Member, 20, 420_000), candidate(1, PriceListType::Base, 0, 590_000)],
        PriceDecision::REASON_PRIORITY_TIEBREAK, ['L3' => 'selected', 'L2' => 'lower_priority', 'L1' => 'higher_price'],
    ],
    'cùng giá, cùng ưu tiên' => [
        [candidate(4, PriceListType::Sale, 20, 420_000), candidate(2, PriceListType::Member, 20, 420_000)],
        PriceDecision::REASON_ORDER_TIEBREAK, ['L2' => 'selected', 'L4' => 'later_list'],
    ],
]);
