<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Payment\Contracts\Data\GatewayPaymentStatus;
use Modules\Payment\Contracts\Data\PaymentContext;
use Modules\Payment\Contracts\Data\PaymentData;
use Modules\Payment\Contracts\Data\PaymentInitiation;
use Modules\Payment\Contracts\InvalidCallback;
use Modules\Payment\Contracts\QueriesStatus;
use Modules\Payment\Contracts\RefundsPayments;
use Modules\Payment\Testing\PaymentGatewayContract;
use Modules\Shared\Domain\Money\Money;
use Modules\Tenancy\Contracts\Settings;
use Plugin\VietQr\Infrastructure\VietQrGateway;
use Plugin\VietQr\VietQrServiceProvider;

$gateway = fn () => new VietQrGateway(
    account: [
        'bank_id' => '970436',
        'account_no' => '0123456789',
        'account_name' => 'CONG TY VANI',
    ],
    secret: 'test-secret',
);

$makeCallback = function (PaymentData $payment, string $status, ?int $amount = null, bool $tamper = false) use ($gateway): Request {
    $gw = $gateway();
    $amt = (string) ($amount ?? $payment->amount->amount);
    $fields = [
        'payment_id' => $payment->publicId,
        'transaction_id' => 'TXN-'.uniqid(),
        'status' => $status,
        'amount' => $amt,
    ];

    $sig = $gw->computeSignature($fields);
    if ($tamper) {
        $sig .= '-tampered';
    }

    return Request::create('/api/payments/vietqr/callback', 'POST', [...$fields, 'signature' => $sig]);
};

PaymentGatewayContract::define(
    'vani.vietqr',
    $gateway,
    validCallback: fn (PaymentData $p) => $makeCallback($p, 'paid'),
    tamperedCallback: fn (PaymentData $p) => $makeCallback($p, 'paid', tamper: true),
);

it('khoá ký callback trống: không khả dụng ở checkout và từ chối mọi callback (kể cả ký bằng khoá rỗng)', function () {
    $unsigned = new VietQrGateway(account: ['bank_id' => '970436', 'account_no' => '0123456789'], secret: '');
    $fields = ['payment_id' => '01JVIETQR0000000000000001', 'transaction_id' => 'TXN-1', 'status' => 'paid', 'amount' => '330000'];

    expect($unsigned->isAvailable(new PaymentContext(Money::vnd(330_000))))->toBeFalse()
        ->and(fn () => $unsigned->verifyCallback(Request::create('/api/payments/vietqr/callback', 'POST', [...$fields, 'signature' => $unsigned->computeSignature($fields)])))
        ->toThrow(InvalidCallback::class);
});

it('chuyển khoản không hoàn được qua cổng: không cài RefundsPayments/QueriesStatus (khoản hoàn chờ hoàn tay)', function () use ($gateway) {
    expect($gateway())->not->toBeInstanceOf(RefundsPayments::class)->not->toBeInstanceOf(QueriesStatus::class);
});

it('đọc tài khoản và khoá callback từ cấu hình Admin', function () {
    config(['vani.vietqr.account.account_no' => '', 'vani.vietqr.secret' => '']);
    app()->register(VietQrServiceProvider::class);
    T::seed(function () {
        app(Settings::class)->set(VietQrServiceProvider::ID, 'account_no', '99887766');
        app(Settings::class)->set(VietQrServiceProvider::ID, 'secret', 'admin-callback-secret');
    });

    $gateway = app(VietQrGateway::class);
    $fields = ['payment_id' => '01JVIETQR0000000000000001', 'transaction_id' => 'TXN-ADMIN', 'status' => 'paid', 'amount' => '330000'];
    $request = Request::create('/api/payments/vietqr/callback', 'POST', [...$fields, 'signature' => $gateway->computeSignature($fields)]);

    expect($gateway->isAvailable(new PaymentContext(Money::vnd(330_000))))->toBeTrue()
        ->and($gateway->verifyCallback($request)->status)->toBe(GatewayPaymentStatus::Paid)
        ->and((bool) DB::table('settings')->where('namespace', VietQrServiceProvider::ID)->where('key', 'secret')->value('encrypted'))->toBeTrue();
});

it('hướng dẫn chuyển khoản chỉ dùng khoá chuẩn của Core (có nhãn dịch sẵn)', function () use ($gateway) {
    $initiation = $gateway()->initiate(new PaymentData('01JVIETQR0000000000000001', 'vietqr', 'VS-1', Money::vnd(330_000), 'pending', null, null));

    expect(array_diff(array_keys($initiation->instructions), PaymentInitiation::INSTRUCTION_KEYS))->toBe([])
        ->and($initiation->instructions['transfer_content'])->toBe('VS-1');
});
