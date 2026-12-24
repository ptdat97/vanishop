<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts\Data;

use Modules\Cart\Contracts\Data\CartKey;
use Modules\Shared\Contracts\PluginApi;

/**
 * Dữ liệu khách nhập ở checkout. Checkout không lưu phiên: mỗi lần quote/đặt hàng gửi đủ dữ liệu.
 */
#[PluginApi]
final readonly class CheckoutRequest
{
    /**
     * @param  array{full_name: string, phone: string, email: ?string}|null  $contact
     * @param  array{province_code: string, province_name: string, ward_code: string, ward_name: string, street_line: string, country_code?: string, city?: string, region?: string, postal_code?: string}|null  $shippingAddress
     * @param  list<string>|null  $voucherCodes  null = dùng mã giảm giá đang lưu trên giỏ (0.4.8, ADR-044 — kênh storefront luôn
     *                                           truyền null); danh sách = tính thử với đúng các mã này (xem trước mã trước khi lưu)
     */
    public function __construct(
        public CartKey $cart,
        public ?array $contact,
        public ?array $shippingAddress,
        public ?string $shippingMethod,
        public ?string $paymentMethod,
        public ?array $voucherCodes,
        public ?string $note,
        public ?int $expectedTotal,
        /**
         * Trường bổ sung do plugin thu ở checkout, theo plugin id: ["vani.einvoice" => ["tax_code" => "…"]].
         * Core chỉ chuyển tiếp; plugin kiểm tra (vani.checkout.before_validate) và lưu (vani.order.before_create).
         *
         * @var array<string, array<string, scalar|null>>
         */
        public array $extra = [],
        /** Nguồn đơn: web | app | zalo | admin (báo cáo). */
        public string $source = 'web',
        /** IP của khách gửi yêu cầu (cổng thanh toán cần cho chống gian lận); null với đơn tạo trong Admin. */
        public ?string $clientIp = null,
        /** Khách tích "Nhận ưu đãi qua email" khi đặt hàng: ghi đồng ý marketing kênh email sau khi đặt thành công. */
        public bool $marketingEmail = false,
    ) {}

    /**
     * Băm nội dung để phát hiện cùng Idempotency-Key nhưng khác yêu cầu.
     */
    public function fingerprint(): string
    {
        return hash('sha256', (string) json_encode([
            $this->cart->publicId, $this->contact, $this->shippingAddress, $this->shippingMethod, $this->paymentMethod,
            $this->voucherCodes, $this->note, $this->expectedTotal, $this->extra, $this->marketingEmail,
        ], JSON_UNESCAPED_UNICODE));
    }
}
