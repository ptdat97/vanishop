<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Checkout\Contracts\CheckoutFieldPolicy;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Shared\Http\Middleware\ResolveStorefrontContext;

/**
 * Hợp đồng đầu vào DUY NHẤT của checkout cho mọi kênh (ADR-044 §2): Storefront API (`quote`, `orders`) và form checkout
 * của Blade dùng cùng luật validate và cùng cách dựng `CheckoutRequest`. Chỉ validate hình thức (kiểu, độ dài); quy tắc
 * nghiệp vụ (SĐT hợp lệ, phương thức khả dụng, địa chỉ có trong danh mục…) do Checkout kiểm tra.
 *
 * Khác nhau giữa hai kênh chỉ ở phần vận chuyển, không ở luật: Blade gửi `idempotency_key` trong form (API: header),
 * `action=quote` cho nút "Áp dụng", và một ô `voucher_code` (ghi vào giỏ — mã giảm giá thuộc giỏ, không thuộc checkout).
 */
final class CheckoutRequestForm extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $placing = $this->placing();
        $rules = [
            'contact' => [$placing ? 'required' : 'nullable', 'array'],
            'contact.full_name' => ['nullable', 'string', 'max:120'],
            'contact.phone' => ['nullable', 'string', 'max:20'],
            'contact.email' => ['nullable', 'email', 'max:190'],
            'shipping_address' => [$placing ? 'required' : 'nullable', 'array'],
            'shipping_address.country_code' => ['nullable', 'string', 'size:2'],
            'shipping_address.region_code' => ['nullable', 'string', 'max:16'],
            'shipping_address.region' => ['nullable', 'string', 'max:120'],
            'shipping_address.city_code' => ['nullable', 'string', 'max:16'],
            'shipping_address.city' => ['nullable', 'string', 'max:120'],
            'shipping_address.postal_code' => ['nullable', 'string', 'max:16'],
            'shipping_address.street_line' => ['nullable', 'string', 'max:255'],
            'shipping_method' => ['nullable', 'string', 'max:64'],
            'payment_method' => [$placing ? 'required' : 'nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:500'],
            'marketing_email' => ['sometimes', 'boolean'],
            // Trường bổ sung của plugin: {"<tính năng>": {"<field>": scalar}} — giới hạn do CheckoutFieldPolicy sở hữu.
            'extra' => ['nullable', 'array', 'max:'.CheckoutFieldPolicy::MAX_PLUGINS],
            'extra.*' => ['array', 'max:'.CheckoutFieldPolicy::MAX_FIELDS_PER_PLUGIN],
            'extra.*.*' => ['nullable', 'max:500', fn (string $attribute, mixed $value, Closure $fail) => is_scalar($value) || $value === null ? null : $fail(__('storefront::texts.checkout_request_form.value_must_string_number_boolean'))],
            'expected_total' => [$placing ? 'required' : 'nullable', 'integer', 'min:0'],
            'cart_version' => ['nullable', 'integer', 'min:0'],
        ];

        if ($this->fromBlade()) {
            $rules += [
                'action' => ['nullable', 'in:quote'],
                'voucher_code' => ['nullable', 'string', 'max:64'],
                // Nút "Bỏ mã" của từng mã đang gắn (0.5.194) — tính lại, không đặt hàng.
                'voucher_remove' => ['nullable', 'string', 'max:64'],
                // Ví mã "Đổi sang mã này": mã đang gắn bị thay bằng `voucher_code` (0.5.194).
                'voucher_replace' => ['nullable', 'string', 'max:64'],
                'idempotency_key' => [$placing ? 'required' : 'nullable', 'string', 'regex:/^[A-Za-z0-9_-]{8,128}$/'],
            ];
        }

        return $rules;
    }

    /** Form checkout của Blade (`POST /thanh-toan`), không phải Storefront API. */
    public function fromBlade(): bool
    {
        return $this->routeIs('storefront.checkout.store', 'storefront.*.checkout.store');
    }

    /** Đặt hàng (không phải tính tổng): API `POST /checkout/{cart}/orders`, hoặc form Blade không bấm "Áp dụng". */
    public function placing(): bool
    {
        return $this->routeIs('*.checkout.orders.store') || ($this->fromBlade() && $this->input('action') !== 'quote' && ! $this->filled('voucher_remove'));
    }

    /** @param  ?int  $cartVersion  thay cho `cart_version` client gửi (form Blade vừa gắn mã giảm giá vào giỏ) */
    public function toCheckoutRequest(CartKey $cart, ?int $cartVersion = null): CheckoutRequest
    {
        return self::build($cartVersion === null ? $this->validated() : ['cart_version' => $cartVersion] + $this->validated(), $cart, (string) $this->attributes->get(ResolveStorefrontContext::SOURCE_ATTRIBUTE, 'web'), $this->ip());
    }

    /**
     * Dữ liệu checkout (đã validate, hoặc dữ liệu cũ của form Blade) → `CheckoutRequest`. Mã giảm giá lấy từ giỏ
     * (ADR-044).
     *
     * @param  array<string, mixed>  $data
     */
    public static function build(array $data, CartKey $cart, string $source = 'web', ?string $clientIp = null): CheckoutRequest
    {
        $contact = is_array($data['contact'] ?? null) ? $data['contact'] : null;
        $address = is_array($data['shipping_address'] ?? null) ? $data['shipping_address'] : null;
        $text = fn (array $values, string $key): string => trim((string) ($values[$key] ?? ''));

        return new CheckoutRequest(
            cart: $cart,
            contact: $contact === null ? null : [
                'full_name' => $text($contact, 'full_name'),
                'phone' => $text($contact, 'phone'),
                'email' => $text($contact, 'email') === '' ? null : $text($contact, 'email'),
            ],
            shippingAddress: $address === null ? null : [
                // Bỏ trống = nước của cửa hàng.
                'country_code' => strtoupper($text($address, 'country_code')),
                'region_code' => $text($address, 'region_code'), 'region' => $text($address, 'region'),
                'city_code' => $text($address, 'city_code'), 'city' => $text($address, 'city'),
                'postal_code' => $text($address, 'postal_code'), 'street_line' => $text($address, 'street_line'),
            ],
            shippingMethod: ($data['shipping_method'] ?? null) ?: null,
            paymentMethod: ($data['payment_method'] ?? null) ?: null,
            voucherCodes: null,
            note: ($data['note'] ?? null) ?: null,
            expectedTotal: isset($data['expected_total']) && $data['expected_total'] !== '' ? (int) $data['expected_total'] : null,
            extra: self::extraByPlugin((array) ($data['extra'] ?? [])),
            source: $source,
            clientIp: $clientIp,
            marketingEmail: filter_var($data['marketing_email'] ?? false, FILTER_VALIDATE_BOOLEAN),
            cartVersion: isset($data['cart_version']) && $data['cart_version'] !== '' ? (int) $data['cart_version'] : null,
        );
    }

    /**
     * Client gửi theo tên tính năng, Core và plugin đọc theo id plugin (ADR-065).
     *
     * @param  array<array-key, mixed>  $extra
     * @return array<string, array<array-key, mixed>>
     */
    private static function extraByPlugin(array $extra): array
    {
        return app(PluginDirectory::class)->byPlugin(array_filter($extra, fn (mixed $fields, int|string $feature): bool => is_string($feature) && is_array($fields), ARRAY_FILTER_USE_BOTH));
    }
}
