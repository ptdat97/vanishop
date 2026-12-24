<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Shared\Contracts\Data\Market;
use Modules\Shared\Contracts\Markets;

/**
 * Nước giao của giỏ — Storefront API `PUT /carts/{id}/market`. Trang Blade không cần: đổi "Giao đến" ghi cookie, giỏ tự
 * chuyển ở lần đọc kế tiếp (ADR-061 §4).
 */
final class CartMarketRequest extends FormRequest
{
    private ?Market $market = null;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(Markets $markets): array
    {
        return ['country' => ['required', 'string', 'size:2', function (string $attribute, mixed $value, Closure $fail) use ($markets): void {
            $this->market = $markets->forCountry(strtoupper((string) $value));
            if ($this->market === null) {
                $fail(__('checkout::messages.country_unavailable'));
            }
        }]];
    }

    public function market(): Market
    {
        return $this->market ?? throw new \LogicException('Request chưa được kiểm tra.');
    }
}
