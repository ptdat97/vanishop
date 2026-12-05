<?php

use Modules\Payment\Contracts\Data\InitiationType;
use Modules\Payment\Contracts\Data\PaymentInitiation;
use Modules\Payment\Contracts\Data\PaymentView;
use Modules\Storefront\Application\PaymentPresenter;

$view = fn (?PaymentInitiation $action): PaymentView => new PaymentView('01JPAYMENT0000000000000000', 'manual_bank_transfer', 'pending', 330000, 'VND', '01JORDER000000000000000000', 'VS-1', null, $action);

it('G24: nhãn hướng dẫn theo ngôn ngữ của request; khoá ngoài bộ chuẩn giữ nguyên khoá', function () use ($view) {
    $action = new PaymentInitiation(InitiationType::Instructions, instructions: ['bank' => 'VCB', 'transfer_content' => 'VS-1', 'memo' => 'x']);

    app()->setLocale('en');
    expect(app(PaymentPresenter::class)->present($view($action))['action']['instruction_labels'])
        ->toBe(['bank' => 'Bank', 'transfer_content' => 'Transfer reference', 'memo' => 'memo']);

    app()->setLocale('vi');
    expect(app(PaymentPresenter::class)->present($view($action))['action']['instruction_labels']['bank'])->toBe('Ngân hàng');
});

it('G24: không có hướng dẫn thì không có nhãn', function () use ($view) {
    expect(app(PaymentPresenter::class)->present($view(PaymentInitiation::none()))['action']['instruction_labels'])->toBeNull();
});
