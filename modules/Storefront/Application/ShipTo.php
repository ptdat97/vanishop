<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Http\Request;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Http\RequestMarket;
use Modules\Shared\Support\Countries;

/**
 * "Giao đến" (ADR-061): các nước đang giao và nước đang chọn của khách.
 */
final class ShipTo
{
    public function __construct(
        private readonly StoreProfile $store,
        private readonly CurrentContext $context,
    ) {}

    /**
     * Ô chọn ở layout; null khi chỉ có một thị trường. HTML dùng chung cho cả thị trường nên chỉ đánh dấu nước đầu tiên của thị
     * trường đang xem, JS chọn đúng nước của khách.
     *
     * @return array{cookie: string, options: list<array{country: string, label: string, currency: string, selected: bool}>}|null
     */
    public function selector(string $locale): ?array
    {
        $options = $this->store->shipTo($locale);
        if (count(array_unique(array_column($options, 'market'))) < 2) {
            return null;
        }
        $selected = array_search($this->context->market()?->code, array_column($options, 'market'), true);

        return ['cookie' => RequestMarket::COOKIE, 'options' => array_map(fn (int $index, array $option): array => [
            'country' => $option['country'], 'label' => $option['label'], 'currency' => $option['currency'], 'selected' => $index === $selected,
        ], array_keys($options), $options)];
    }

    /**
     * Nước giao của trang riêng của khách (checkout, sổ địa chỉ), luôn thuộc thị trường đang xem: nước khách chọn, rồi
     * `$fallback` (vd. nước của địa chỉ mặc định), rồi nước của cửa hàng, rồi nước đầu tiên của thị trường.
     */
    public function country(Request $request, ?string $fallback = null): string
    {
        $countries = $this->context->market()->countries ?? [];
        foreach ([$request->cookies->get(RequestMarket::COOKIE), $fallback, Countries::store()] as $country) {
            if (is_string($country) && in_array(strtoupper($country), $countries, true)) {
                return strtoupper($country);
            }
        }

        return $countries[0] ?? Countries::store();
    }
}
