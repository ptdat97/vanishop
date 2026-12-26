<?php

declare(strict_types=1);

namespace Modules\Checkout\Application\Validators;

use Modules\Checkout\Application\PaymentMethods;
use Modules\Checkout\Contracts\CheckoutValidator;
use Modules\Checkout\Contracts\Data\CheckoutIssue;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Support\Phones;

/**
 * Kiểm tra bắt buộc của Core: giỏ bán được, liên hệ, địa chỉ, giao hàng, thanh toán.
 */
final class CoreCheckoutValidator implements CheckoutValidator
{
    public function __construct(
        private readonly PaymentMethods $payments,
        private readonly ShippingAddresses $addresses,
        private readonly Markets $markets,
    ) {}

    public function code(): string
    {
        return 'core';
    }

    public function validate(CheckoutRequest $request, Totals $totals, bool $cartReady): array
    {
        $issues = [];

        if ($totals->lines === [] || ! $cartReady) {
            $issues[] = new CheckoutIssue('cart_not_ready', __('checkout::messages.cart_not_ready'));
        }

        $contact = $request->contact ?? [];
        $country = $this->addresses->country($request->shippingAddress ?? []);
        if (trim((string) ($contact['full_name'] ?? '')) === '') {
            $issues[] = new CheckoutIssue('required', __('checkout::messages.name_required'), 'contact.full_name');
        }
        $phone = trim((string) ($contact['phone'] ?? ''));
        if (Phones::parse($phone, $country) === null) {
            $issues[] = new CheckoutIssue('phone_invalid', __('checkout::messages.'.($phone === '' ? 'phone_required' : 'phone_invalid')), 'contact.phone');
        }

        $address = array_map('strval', (array) $request->shippingAddress);
        $market = $this->markets->forCountry($country);
        if ($market === null) {
            $issues[] = new CheckoutIssue('country_unavailable', __('checkout::messages.country_unavailable'), 'shipping_address.country_code');
        } elseif ($market->currencyCode !== $totals->currencyCode) {
            // Một đơn một tiền tệ (ADR-061 §4): giỏ ở tiền tệ khác thì không đặt được cho nước này.
            $issues[] = new CheckoutIssue('country_currency_mismatch', __('checkout::messages.country_currency_mismatch', ['currency' => $totals->currencyCode]), 'shipping_address.country_code');
        }
        $missing = $this->addresses->missing($address);
        $labels = array_map(mb_strtolower(...), $this->addresses->directory($country)?->labels() ?? []);
        foreach ($missing as $field) {
            $issues[] = new CheckoutIssue('required', __("checkout::messages.address_missing.{$field}", $labels), "shipping_address.{$field}");
        }
        // Danh mục địa giới: mã vùng, thành phố phải hợp lệ, khớp nhau (tên lấy theo danh mục).
        if ($market !== null && $missing === [] && $this->addresses->normalize($address) === null) {
            $issues[] = new CheckoutIssue('address_invalid', __('checkout::messages.address_invalid', $labels), 'shipping_address.city_code');
        }

        if ($totals->shipping === null) {
            $issues[] = new CheckoutIssue('shipping_unavailable', __('checkout::messages.shipping_unavailable'), 'shipping_method');
        }

        $methods = array_column($this->payments->available($totals, $request), 'code');
        if ($methods === []) {
            // Không cổng nào khả dụng (plugin thanh toán tắt hết / cấu hình sai): báo rõ thay vì lỗi 500 (ADR-029).
            $issues[] = new CheckoutIssue('no_payment_method', __('checkout::messages.no_payment_method'), 'payment_method');
        } elseif ($request->paymentMethod === null || ! in_array($request->paymentMethod, $methods, true)) {
            $issues[] = new CheckoutIssue('payment_unavailable', __('checkout::messages.payment_unavailable'), 'payment_method');
        }

        return $issues;
    }
}
