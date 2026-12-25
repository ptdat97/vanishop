<?php

declare(strict_types=1);

namespace Modules\Payment\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Việc khách cần làm tiếp: none (COD), redirect (trang cổng), qr (mã QR), instructions (chuyển khoản thủ công).
 * Hằng `NONE`/`REDIRECT`/`QR`/`INSTRUCTIONS` là viết tắt của các case `InitiationType`.
 */
#[PluginApi]
final readonly class PaymentInitiation
{
    public const InitiationType NONE = InitiationType::None;

    public const InitiationType REDIRECT = InitiationType::Redirect;

    public const InitiationType QR = InitiationType::Qr;

    public const InitiationType INSTRUCTIONS = InitiationType::Instructions;

    /**
     * Khoá chuẩn của `$instructions`: storefront (Blade và API `action.instruction_labels`) có nhãn dịch sẵn cho các khoá
     * này. Khoá khác vẫn được hiển thị, nhãn là chính khoá.
     *
     * @var list<string>
     */
    public const array INSTRUCTION_KEYS = ['bank', 'bank_code', 'account_number', 'account_name', 'amount', 'transfer_content'];

    /**
     * @param  string|null  $qrPayload  nội dung mã QR (storefront tự vẽ ảnh) hoặc link ảnh `https://`; đi kèm được với `INSTRUCTIONS`
     * @param  array<string, string>  $instructions  khoá → giá trị hiển thị; nên dùng khoá trong {@see self::INSTRUCTION_KEYS}
     */
    public function __construct(
        public InitiationType $type,
        public ?string $url = null,
        public ?string $qrPayload = null,
        public array $instructions = [],
        public ?string $gatewayReference = null,
    ) {}

    public static function none(): self
    {
        return new self(InitiationType::None);
    }
}
