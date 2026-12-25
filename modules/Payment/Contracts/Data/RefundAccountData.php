<?php

declare(strict_types=1);

namespace Modules\Payment\Contracts\Data;

/**
 * Tài khoản ngân hàng khách nhận tiền hoàn (L152). Luật nhập dùng chung cho form khách, Storefront API và Admin.
 */
final readonly class RefundAccountData
{
    public function __construct(
        public string $bankName,
        public string $accountNumber,
        public string $accountHolder,
    ) {}

    /**
     * Nhập thì phải đủ ba ô; không bắt buộc nhập thì để trống cả ba.
     *
     * @param  string  $prefix  khoá cha của ba ô, kèm dấu chấm (vd. `refund_account.`); rỗng = ở gốc
     * @return array<string, list<string>>
     */
    public static function rules(string $prefix = '', bool $required = false): array
    {
        $presence = fn (string ...$others): array => $required
            ? ['required']
            : ['nullable', 'required_with:'.implode(',', array_map(fn (string $other): string => $prefix.$other, $others))];

        return [
            "{$prefix}bank_name" => [...$presence('account_number', 'account_holder'), 'string', 'max:100'],
            "{$prefix}account_number" => [...$presence('bank_name', 'account_holder'), 'string', 'max:40', 'regex:/^[0-9A-Za-z](?:[ .-]?[0-9A-Za-z]){3,33}$/'],
            "{$prefix}account_holder" => [...$presence('bank_name', 'account_number'), 'string', 'max:100'],
        ];
    }

    /**
     * Tên ô trong thông báo lỗi.
     *
     * @return array<string, string>
     */
    public static function attributes(string $prefix = ''): array
    {
        return [
            "{$prefix}bank_name" => __('payment::texts.refund_account.bank_name'),
            "{$prefix}account_number" => __('payment::texts.refund_account.account_number'),
            "{$prefix}account_holder" => __('payment::texts.refund_account.account_holder'),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $input  ba ô đã qua {@see self::rules()}; để trống → null
     */
    public static function fromInput(?array $input): ?self
    {
        $number = (string) preg_replace('/[ .-]/', '', (string) ($input['account_number'] ?? ''));

        return $number === '' ? null : new self(trim((string) $input['bank_name']), $number, trim((string) $input['account_holder']));
    }

    public function maskedNumber(): string
    {
        return '****'.(mb_strlen($this->accountNumber) > 4 ? mb_substr($this->accountNumber, -4) : '');
    }

    /**
     * Từng phần cho màn hình nhân viên, cùng luật che với {@see self::text()}.
     *
     * @return array{bank: string, number: string, holder: string|null}
     */
    public function toView(bool $full): array
    {
        return ['bank' => $this->bankName, 'number' => $full ? $this->accountNumber : $this->maskedNumber(), 'holder' => $full ? $this->accountHolder : null];
    }

    /** Một dòng cho nhân viên; không đủ quyền hoàn tiền thì che số và bỏ tên chủ tài khoản. */
    public function text(bool $full): string
    {
        return implode(' · ', array_filter($this->toView($full), fn (?string $part): bool => $part !== null));
    }
}
