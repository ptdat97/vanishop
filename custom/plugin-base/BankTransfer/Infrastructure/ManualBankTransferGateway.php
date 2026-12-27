<?php

declare(strict_types=1);

namespace Plugin\BankTransfer\Infrastructure;

use Modules\Payment\Contracts\Data\GatewayCapabilities;
use Modules\Payment\Contracts\Data\PaymentContext;
use Modules\Payment\Contracts\Data\PaymentData;
use Modules\Payment\Contracts\Data\PaymentInitiation;
use Modules\Payment\Contracts\PaymentGateway;
use Modules\Shared\Contracts\Settings;
use Plugin\BankTransfer\BankTransferServiceProvider;
use Plugin\BankTransfer\Domain\Banks;
use Plugin\BankTransfer\Domain\VietQrPayload;

/**
 * Chuyển khoản thủ công: hiển thị tài khoản của cửa hàng + nội dung = số đơn; nhân viên xác nhận đã nhận tiền
 * (Core: `manualConfirmation`). Đã chọn ngân hàng trong Admin thì kèm mã VietQR có sẵn số tiền và nội dung (L154). Đối chiếu hàng loạt bằng tệp sao kê: plugin `vani.bank-statement`.
 * Mã `manual_bank_transfer` giữ nguyên từ khi còn nằm trong Core — đơn cũ không đổi.
 */
final class ManualBankTransferGateway implements PaymentGateway
{
    private const array FIELDS = ['bank', 'account_number', 'account_name'];

    public function __construct(private readonly Settings $settings) {}

    public function code(): string
    {
        return 'manual_bank_transfer';
    }

    public function label(): string
    {
        return __('vani-bank-transfer::messages.label');
    }

    public function capabilities(): GatewayCapabilities
    {
        return new GatewayCapabilities(
            manualConfirmation: true,
            paymentTtlSeconds: (int) $this->settings->get(
                BankTransferServiceProvider::ID,
                'ttl',
                config('vani.bank-transfer.ttl', 86_400),
            ),
            currencies: ['VND'],
        );
    }

    public function isAvailable(PaymentContext $context): bool
    {
        return $this->account() !== null;
    }

    public function initiate(PaymentData $payment): PaymentInitiation
    {
        $account = $this->account() ?? array_fill_keys(self::FIELDS, '');

        $code = $this->bankCode();
        $bin = Banks::bin($code);

        return new PaymentInitiation(PaymentInitiation::INSTRUCTIONS, qrPayload: $bin === null ? null : VietQrPayload::build(
            $bin, $account['account_number'], $payment->amount->amount, $payment->orderNumber,
        ), instructions: [
            ...$account,
            'amount' => (string) $payment->amount->amount,
            'transfer_content' => $payment->orderNumber,
        ]);
    }

    /**
     * Tài khoản nhận tiền: cấu hình trong Admin, thiếu thì dùng mặc định trống.
     *
     * @return array{bank: string, account_number: string, account_name: string}|null
     */
    private function account(): ?array
    {
        $defaults = (array) config('vani.bank-transfer.account', []);
        $account = [];
        foreach (self::FIELDS as $field) {
            $account[$field] = (string) ($this->settings->get(BankTransferServiceProvider::ID, $field) ?? ($defaults[$field] ?? ''));
        }

        // Tên khách thấy phải là ngân hàng nằm trong mã QR, không phải tên gõ tay còn sót lại.
        $account['bank'] = Banks::name($this->bankCode()) ?? $account['bank'];

        return $account['account_number'] === '' ? null : $account;
    }

    private function bankCode(): string
    {
        return (string) ($this->settings->get(BankTransferServiceProvider::ID, 'bank_code') ?? config('vani.bank-transfer.bank_code', ''));
    }
}
