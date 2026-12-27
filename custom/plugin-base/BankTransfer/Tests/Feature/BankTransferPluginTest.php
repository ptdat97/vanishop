<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Payment\Contracts\Data\InitiationType;
use Modules\Payment\Contracts\Data\PaymentContext;
use Modules\Payment\Contracts\Data\PaymentData;
use Modules\Payment\Testing\PaymentGatewayContract;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;
use Plugin\BankTransfer\Infrastructure\ManualBankTransferGateway;

PaymentGatewayContract::define('vani.bank-transfer', function () {
    config(['vani.bank-transfer.account' => ['bank' => 'Vietcombank', 'account_number' => '0123456789', 'account_name' => 'CONG TY VANI']]);

    return app(ManualBankTransferGateway::class);
});

it('thiếu số tài khoản → ẩn; tài khoản đặt trong Admin ghi đè giá trị mặc định', function () {
    config(['vani.bank-transfer.account' => ['bank' => '', 'account_number' => '', 'account_name' => '']]);
    $gateway = app(ManualBankTransferGateway::class);
    $context = new PaymentContext(Money::vnd(330_000));

    expect($gateway->isAvailable($context))->toBeFalse();

    T::seed(function () {
        app(Settings::class)->set('vani.bank-transfer', 'bank', 'ACB');
        app(Settings::class)->set('vani.bank-transfer', 'account_number', '999888');
        app(Settings::class)->set('vani.bank-transfer', 'account_name', 'VANI');
    });

    expect($gateway->isAvailable($context))->toBeTrue()
        ->and($gateway->capabilities()->manualConfirmation)->toBeTrue();
});

it('đọc thời hạn thanh toán từ Admin', function () {
    T::seed(fn () => app(Settings::class)->set('vani.bank-transfer', 'ttl', 7_200));

    expect(app(ManualBankTransferGateway::class)->capabilities()->paymentTtlSeconds)->toBe(7_200);
});

it('chọn ngân hàng trong Admin → hướng dẫn kèm mã VietQR, tên ngân hàng lấy theo mã; chưa chọn → chỉ có chữ', function () {
    config(['vani.bank-transfer.account' => ['bank' => 'Tên gõ tay', 'account_number' => '0123456789', 'account_name' => 'CONG TY VANI']]);
    $payment = new PaymentData('01JPAYMENT0000000000000000', 'manual_bank_transfer', 'VN2612-000053', Money::vnd(330_000), 'pending', null, null);
    $initiate = fn () => app(ManualBankTransferGateway::class)->initiate($payment);

    expect($initiate()->qrPayload)->toBeNull()
        ->and($initiate()->instructions['bank'])->toBe('Tên gõ tay');

    T::seed(fn () => app(Settings::class)->set('vani.bank-transfer', 'bank_code', 'VCB'));

    expect($initiate()->type)->toBe(InitiationType::Instructions)
        ->and($initiate()->qrPayload)->toContain('0006970436')->toContain('5406330000')->toContain('VN2612-000053')
        ->and($initiate()->instructions)->toMatchArray(['bank' => 'Vietcombank', 'amount' => '330000', 'transfer_content' => 'VN2612-000053']);
});
